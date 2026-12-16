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

namespace local_contentapi\local\resolver;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../fixtures/resolver_testbase.php');

/**
 * Tests for the course resolver.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\local\resolver\course::class)]
final class course_test extends resolver_testbase {
    /**
     * Courserow.
     *
     * @return array
     */
    private function courserow(): array {
        return $this->rows('course', ['id' => $this->course->id]);
    }

    /**
     * Put.
     *
     * @param string $field Field name.
     * @param string $text Text.
     * @param ?int $draftid Value.
     */
    private function put(string $field, string $text, ?int $draftid = null) {
        return $this->door('core_course', 'course', (int) $this->course->id, $field, $text, $draftid);
    }

    public function test_read_returns_text_format_and_viewurl(): void {
        global $DB;
        $DB->update_record('course', (object) [
            'id' => $this->course->id,
            'summary' => '<p>Course summary</p>',
            'summaryformat' => FORMAT_HTML,
        ]);
        $resolver = registry::get('core_course', 'course');
        $this->assertSame(['fullname', 'shortname', 'summary'], array_keys($resolver->fields()));
        $item = $resolver->load((int) $this->course->id);
        $this->assertEquals($this->course->id, $item->courseid);
        $this->assertSame(\context_course::instance($this->course->id)->id, $item->context->id);
        $this->assertStringContainsString('/course/view.php?id=' . $this->course->id, $item->viewurl);
        $v = $resolver->read($item, 'fullname');
        $this->assertSame([$this->course->fullname, 0], [$v->text, $v->format]);
        $v = $resolver->read($item, 'shortname');
        $this->assertSame([$this->course->shortname, 0], [$v->text, $v->format]);
        $v = $resolver->read($item, 'summary');
        $this->assertSame(['<p>Course summary</p>', (int) FORMAT_HTML], [$v->text, $v->format]);
        $this->assertSame(['moodle/course:update', 'moodle/course:changefullname'], $resolver->native_capability('fullname'));
        $this->assertSame(['moodle/course:update', 'moodle/course:changeshortname'], $resolver->native_capability('shortname'));
        $this->assertSame(['moodle/course:update', 'moodle/course:changesummary'], $resolver->native_capability('summary'));
    }

    public function test_write_changes_only_declared_column(): void {
        $resolver = registry::get('core_course', 'course');
        foreach (['fullname', 'shortname', 'summary'] as $field) {
            $before = $this->courserow();
            $current = $resolver->read($resolver->load((int) $this->course->id), $field);
            $res = $this->put($field, $current->text);
            $this->assertSame('ok', $res->status, $field . ': ' . $res->message);
            // The cacherev counter is bumped by update_course() by design; timemodified is the only content-side change.
            $this->assert_rows_same($before, $this->courserow(), ['timemodified', 'cacherev']);
        }
    }

    public function test_write_new_text_bumps_timemodified(): void {
        global $DB;
        $DB->set_field('course', 'timemodified', 1, ['id' => $this->course->id]);
        $before = $this->courserow()[$this->course->id];
        $changes = ['fullname' => 'A new full name', 'shortname' => 'newshort', 'summary' => '<p>New summary</p>'];
        foreach ($changes as $field => $value) {
            $res = $this->put($field, $value);
            $this->assertSame('ok', $res->status, $field . ': ' . $res->message);
            $this->assertSame($value, $this->courserow()[$this->course->id][$field]);
        }
        $after = $this->courserow()[$this->course->id];
        $this->assertGreaterThan(1, (int) $after['timemodified']);
        foreach ($before as $col => $val) {
            if (!in_array($col, ['fullname', 'shortname', 'summary', 'timemodified', 'cacherev'], true)) {
                $this->assertEquals($val, $after[$col], $col);
            }
        }
    }

    public function test_duplicate_shortname_is_a_plain_refusal(): void {
        $other = $this->getDataGenerator()->create_course();
        $before = $this->courserow();
        $res = $this->put('shortname', $other->shortname);
        $this->assertSame('refused', $res->status);
        $this->assertSame('invalidvalue', $res->code);
        $this->assertSame($before, $this->courserow());
    }

    public function test_names_refuse_markup(): void {
        foreach (['fullname', 'shortname'] as $field) {
            $before = $this->courserow();
            $res = $this->put($field, 'Bold <b>name</b>');
            $this->assertSame('refused', $res->status, $field);
            $this->assertSame('invalidvalue', $res->code);
            $this->assertSame($before, $this->courserow());
        }
    }

    public function test_draft_files_saved_into_area(): void {
        [$draftid, $text] = $this->draft_with_file('course.txt');
        $res = $this->put('summary', $text, $draftid);
        $this->assertSame('ok', $res->status, $res->message);
        $stored = $this->courserow()[$this->course->id]['summary'];
        $this->assert_file_saved(\context_course::instance($this->course->id)->id, 'course', 'summary', 0, 'course.txt', $stored);
    }

    public function test_draft_write_returns_the_hash_of_what_moodle_stored_and_is_undoable(): void {
        [$draftid, $text] = $this->draft_with_file('hash.txt');
        $res = $this->put('summary', $text, $draftid);
        $this->assertSame('ok', $res->status, $res->message);
        $read = \local_contentapi\local\reader::field('core_course', 'course', (int) $this->course->id, 'summary');
        $this->assertSame($read['hash'], $res->newhash);
        $this->assertStringContainsString('@@PLUGINFILE@@/hash.txt', $res->newtext);
        $rev = \local_contentapi\local\revision::get($res->revisionid);
        $this->assertSame($read['hash'], $rev->newhash);
        $this->assertStringNotContainsString('draftfile.php', $rev->newtext);
        $undo = \local_contentapi\local\undo::revision($res->revisionid, 'back', false);
        $this->assertSame('ok', $undo->status, $undo->message);
    }

    public function test_draft_write_keeps_existing_files(): void {
        $ctxid = \context_course::instance($this->course->id)->id;
        $this->seed_file($ctxid, 'course', 'summary', 0, 'old.txt');
        [$draftid, $text] = $this->draft_with_file('new.txt');
        $res = $this->put('summary', $text, $draftid);
        $this->assertSame('ok', $res->status, $res->message);
        $this->assert_area_files(['new.txt', 'old.txt'], $ctxid, 'course', 'summary', 0);
    }

    public function test_after_commit_fires_event_and_purges_cache(): void {
        global $DB;
        $resolver = registry::get('core_course', 'course');
        $item = $resolver->load((int) $this->course->id);
        $sink = $this->redirectEvents();
        $resolver->after_commit($item, 'fullname');
        $this->assertCount(0, $sink->get_events());
        $res = $this->put('fullname', 'After commit name');
        $this->assertSame('ok', $res->status, $res->message);
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof \core\event\course_updated);
        $sink->close();
        $this->assertCount(1, $events);
        $this->assertSame('After commit name', $DB->get_field('course', 'fullname', ['id' => $this->course->id]));
    }

    public function test_student_cannot_write(): void {
        $this->login_student();
        $before = $this->courserow();
        $res = $this->put('fullname', 'No');
        $this->assertSame('refused', $res->status);
        $this->assertSame('nocapability', $res->code);
        $this->assertSame($before, $this->courserow());
    }

    public function test_teacher_without_changeshortname_cannot_change_shortname(): void {
        global $DB;
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $context = \context_course::instance($this->course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('local/contentapi:write', CAP_ALLOW, $roleid, $context->id, true);
        assign_capability('moodle/course:update', CAP_ALLOW, $roleid, $context->id, true);
        assign_capability('moodle/course:changefullname', CAP_ALLOW, $roleid, $context->id, true);
        assign_capability('moodle/course:changeshortname', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($teacher);
        $before = $this->courserow();
        $res = $this->put('shortname', 'teachershort');
        $this->assertSame('refused', $res->status);
        $this->assertSame('nocapability', $res->code);
        $this->assertSame($before, $this->courserow());
        $r = new \local_contentapi\local\write_request();
        $r->component = 'core_course';
        $r->itemtype = 'course';
        $r->itemid = (int) $this->course->id;
        $r->field = 'shortname';
        $r->text = 'teachershort';
        $r->reason = 'test';
        $r->expectedhash = (new fieldvalue($this->course->shortname, 0))->hash();
        $dry = (new \local_contentapi\local\writer(\local_contentapi\local\writer::new_batchid(), true))->write($r);
        $this->assertSame('refused', $dry->status);
        $this->assertSame('nocapability', $dry->code);
        $res = $this->put('fullname', 'Teacher full name');
        $this->assertSame('ok', $res->status, $res->message);
    }
}
