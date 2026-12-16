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

namespace local_contentapi\task;

use local_contentapi\local\revision;

/**
 * Tests for the retention task.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\task\prune_revisions::class)]
final class retention_test extends \advanced_testcase {
    /**
     * Record a revision at a given time.
     *
     * @param int $time Creation time.
     * @return int Revision id.
     */
    private function make(int $time): int {
        return revision::record((object) [
            'batchid' => 'b0000000-0000-4000-8000-000000000001',
            'component' => 'mod_page', 'itemtype' => 'content', 'itemid' => 1, 'courseid' => 2,
            'field' => 'content', 'mode' => 'replace', 'lang' => null,
            'oldtext' => 'o', 'oldformat' => FORMAT_HTML, 'newtext' => 'n', 'newformat' => FORMAT_HTML,
            'oldhash' => sha1('o'), 'newhash' => sha1('n'), 'redacted' => 0, 'pointers' => null,
            'userid' => 0, 'timecreated' => $time, 'reason' => 'r',
        ]);
    }

    /**
     * Retention of zero prunes nothing.
     */
    public function test_retentiondays_zero_prunes_nothing(): void {
        $this->resetAfterTest();
        set_config('retentiondays', 0, 'local_contentapi');
        $this->make(time() - 1000 * DAYSECS);
        $this->expectOutputString('');
        (new prune_revisions())->execute();
        $this->assertCount(1, revision::query([]));
    }

    /**
     * A positive retention prunes only older rows.
     */
    public function test_positive_retention_prunes_only_older(): void {
        $this->resetAfterTest();
        set_config('retentiondays', 30, 'local_contentapi');
        $this->make(time() - 40 * DAYSECS);
        $keep = $this->make(time() - 5 * DAYSECS);
        $this->expectOutputRegex('/pruned 1 revision/');
        (new prune_revisions())->execute();
        $left = revision::query([]);
        $this->assertSame([$keep], array_map('intval', array_keys($left)));
    }

    /**
     * The task is named from the language pack.
     */
    public function test_task_name(): void {
        $this->assertSame('Prune old Content API revisions', (new prune_revisions())->get_name());
    }
}
