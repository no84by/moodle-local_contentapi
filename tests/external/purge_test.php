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

namespace local_contentapi\external;

use local_contentapi\local\revision;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/writes_testbase.php');

/**
 * Tests for purge_revisions and purge_course_cache.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\external\purge_revisions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\external\purge_course_cache::class)]
final class purge_test extends writes_testbase {
    public function test_purge_revisions_requires_capability(): void {
        $this->item(1, 'one');
        $w = $this->update([$this->entry(1, 'one')]);
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'manager');
        $this->setUser($user);
        try {
            purge_revisions::execute(['batchid' => $w['batchid']]);
            $this->fail('Expected a capability exception.');
        } catch (\required_capability_exception $e) {
            $this->assertCount(1, revision::for_batch($w['batchid']));
        }
        $this->setAdminUser();
        $r = purge_revisions::execute(['batchid' => $w['batchid']]);
        $r = \core_external\external_api::clean_returnvalue(purge_revisions::execute_returns(), $r);
        $this->assertSame(1, $r['deleted']);
        $this->assertCount(0, revision::for_batch($w['batchid']));
    }

    public function test_purge_revisions_olderthan_and_empty_filter(): void {
        $this->item(1, 'one');
        $w = $this->update([$this->entry(1, 'one')]);
        $r = purge_revisions::execute(['olderthan' => 1]);
        $this->assertSame(0, $r['deleted']);
        $r = purge_revisions::execute(['olderthan' => time() + 10]);
        $this->assertSame(1, $r['deleted']);
        $this->expectException(\invalid_parameter_exception::class);
        purge_revisions::execute([]);
    }

    public function test_purge_course_cache_marks_rebuild(): void {
        global $DB;
        $DB->set_field('course', 'cacherev', 1, ['id' => $this->course->id]);
        $r = purge_course_cache::execute($this->course->id);
        $r = \core_external\external_api::clean_returnvalue(purge_course_cache::execute_returns(), $r);
        $this->assertSame('ok', $r['status']);
        $this->assertGreaterThan(1, (int) $DB->get_field('course', 'cacherev', ['id' => $this->course->id]));
    }
}
