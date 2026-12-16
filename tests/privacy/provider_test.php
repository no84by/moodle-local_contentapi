<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_contentapi\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\writer;
use local_contentapi\local\revision;

/**
 * Tests for the privacy provider.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\privacy\provider::class)]
final class provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Create a revision for a user in a course.
     *
     * @param int $userid User id.
     * @param int $courseid Course id.
     * @return int Revision id.
     */
    private function make(int $userid, int $courseid): int {
        return revision::record((object) [
            'batchid' => 'b0000000-0000-4000-8000-000000000001',
            'component' => 'mod_page', 'itemtype' => 'content', 'itemid' => 1, 'courseid' => $courseid,
            'field' => 'content', 'mode' => 'replace', 'lang' => null,
            'oldtext' => 'old text', 'oldformat' => FORMAT_HTML, 'newtext' => 'new text', 'newformat' => FORMAT_HTML,
            'oldhash' => sha1('old text'), 'newhash' => sha1('new text'), 'redacted' => 0, 'pointers' => null,
            'userid' => $userid, 'timecreated' => time(), 'reason' => 'because',
        ]);
    }

    /**
     * Metadata declares the text fields.
     */
    public function test_metadata_lists_text_fields(): void {
        $collection = provider::get_metadata(new collection('local_contentapi'));
        $items = $collection->get_collection();
        $this->assertCount(2, $items);
        $fields = array_keys($items[0]->get_privacy_fields());
        foreach (['userid', 'oldtext', 'newtext', 'reason', 'timecreated'] as $f) {
            $this->assertContains($f, $fields);
        }
    }

    /**
     * Export writes the user's revisions under the course context.
     */
    public function test_export_user_revisions(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $course = $gen->create_course();
        $this->make($user->id, $course->id);
        $ctx = \context_course::instance($course->id);

        $list = provider::get_contexts_for_userid($user->id);
        $this->assertEquals([$ctx->id], $list->get_contextids());

        $this->export_context_data_for_user($user->id, $ctx, 'local_contentapi');
        $data = writer::with_context($ctx)->get_data(['Content API revisions']);
        $this->assertNotEmpty($data);
        $this->assertStringContainsString('old text', json_encode($data));
    }

    /**
     * Deleting a user nulls the userid but keeps content.
     */
    public function test_delete_for_user_nulls_userid_keeps_content(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $other = $gen->create_user();
        $course = $gen->create_course();
        $mine = $this->make($user->id, $course->id);
        $theirs = $this->make($other->id, $course->id);
        $ctx = \context_course::instance($course->id);

        provider::delete_data_for_user(new approved_contextlist($user, 'local_contentapi', [$ctx->id]));

        $row = $DB->get_record('local_contentapi_revision', ['id' => $mine]);
        $this->assertEquals(0, $row->userid);
        $this->assertSame('old text', $row->oldtext);
        $this->assertEquals($other->id, $DB->get_field('local_contentapi_revision', 'userid', ['id' => $theirs]));
    }

    /**
     * Course A rows are anonymised, course B rows are kept.
     */
    public function test_delete_all_users_in_context(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $a = $gen->create_course();
        $b = $gen->create_course();
        $ra = $this->make($user->id, $a->id);
        $rb = $this->make($user->id, $b->id);
        provider::delete_data_for_all_users_in_context(\context_course::instance($a->id));
        $this->assertEquals(0, $DB->get_field('local_contentapi_revision', 'userid', ['id' => $ra]));
        $this->assertEquals($user->id, $DB->get_field('local_contentapi_revision', 'userid', ['id' => $rb]));
    }

    /**
     * Deleting for a user in one course leaves the same user's other course alone.
     */
    public function test_delete_for_user_isolated_across_courses(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $a = $gen->create_course();
        $b = $gen->create_course();
        $ra = $this->make($user->id, $a->id);
        $rb = $this->make($user->id, $b->id);
        provider::delete_data_for_user(
            new approved_contextlist($user, 'local_contentapi', [\context_course::instance($a->id)->id])
        );
        $this->assertEquals(0, $DB->get_field('local_contentapi_revision', 'userid', ['id' => $ra]));
        $this->assertEquals($user->id, $DB->get_field('local_contentapi_revision', 'userid', ['id' => $rb]));
    }

    /**
     * Site-level and orphaned-course rows are exported and anonymised through the system context.
     */
    public function test_system_context_paths(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $sys = \context_system::instance();
        $site = $this->make($user->id, 0);
        $orphan = $this->make($user->id, 987654);
        $course = $gen->create_course();
        $this->make($user->id, $course->id);

        $ids = provider::get_contexts_for_userid($user->id)->get_contextids();
        sort($ids);
        $expected = [$sys->id, \context_course::instance($course->id)->id];
        sort($expected);
        $this->assertEquals($expected, $ids);

        $this->export_context_data_for_user($user->id, $sys, 'local_contentapi');
        $data = writer::with_context($sys)->get_data([get_string('privacy:path:revisions', 'local_contentapi')]);
        $this->assertCount(2, $data->revisions);

        provider::delete_data_for_user(new approved_contextlist($user, 'local_contentapi', [$sys->id]));
        $this->assertEquals(0, $DB->get_field('local_contentapi_revision', 'userid', ['id' => $site]));
        $this->assertEquals(0, $DB->get_field('local_contentapi_revision', 'userid', ['id' => $orphan]));
        $this->assertEquals(1, $DB->count_records_select('local_contentapi_revision', 'userid = ?', [$user->id]));
    }

    /**
     * System context delete-all anonymises site-level rows only.
     */
    public function test_system_context_delete_all(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $course = $gen->create_course();
        $site = $this->make($user->id, 0);
        $inc = $this->make($user->id, $course->id);
        provider::delete_data_for_all_users_in_context(\context_system::instance());
        $this->assertEquals(0, $DB->get_field('local_contentapi_revision', 'userid', ['id' => $site]));
        $this->assertEquals($user->id, $DB->get_field('local_contentapi_revision', 'userid', ['id' => $inc]));
    }

    /**
     * Userlist lookup and bulk deletion for course and system contexts.
     */
    public function test_get_users_in_context_and_delete_for_users(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $u1 = $gen->create_user();
        $u2 = $gen->create_user();
        $u3 = $gen->create_user();
        $course = $gen->create_course();
        $ctx = \context_course::instance($course->id);
        $r1 = $this->make($u1->id, $course->id);
        $r2 = $this->make($u2->id, $course->id);
        $r3 = $this->make($u3->id, 0);

        $list = new \core_privacy\local\request\userlist($ctx, 'local_contentapi');
        provider::get_users_in_context($list);
        $got = $list->get_userids();
        sort($got);
        $this->assertEquals([$u1->id, $u2->id], $got);

        $syslist = new \core_privacy\local\request\userlist(\context_system::instance(), 'local_contentapi');
        provider::get_users_in_context($syslist);
        $this->assertEquals([$u3->id], $syslist->get_userids());

        provider::delete_data_for_users(new approved_userlist($ctx, 'local_contentapi', [$u1->id]));
        $this->assertEquals(0, $DB->get_field('local_contentapi_revision', 'userid', ['id' => $r1]));
        $this->assertEquals($u2->id, $DB->get_field('local_contentapi_revision', 'userid', ['id' => $r2]));

        provider::delete_data_for_users(new approved_userlist(\context_system::instance(), 'local_contentapi', [$u3->id]));
        $this->assertEquals(0, $DB->get_field('local_contentapi_revision', 'userid', ['id' => $r3]));
    }

    /**
     * The last-batch preference is declared and exported.
     */
    public function test_lastbatch_preference_is_declared_and_exported(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $names = array_map(fn($i) => $i->get_name(), provider::get_metadata(new collection('local_contentapi'))->get_collection());
        $this->assertContains('local_contentapi_lastbatch', $names);
        set_user_preference('local_contentapi_lastbatch', 'b0000000-0000-4000-8000-000000000001', $user);
        provider::export_user_preferences($user->id);
        $prefs = writer::with_context(\context_system::instance())->get_user_preferences('local_contentapi');
        $this->assertSame('b0000000-0000-4000-8000-000000000001', $prefs->local_contentapi_lastbatch->value);
    }
}
