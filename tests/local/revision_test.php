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

namespace local_contentapi\local;

/**
 * Tests for the revision store.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\local\revision::class)]
final class revision_test extends \advanced_testcase {
    /**
     * Build a revision row.
     *
     * @param array $overrides Field overrides.
     * @return \stdClass
     */
    private function row(array $overrides = []): \stdClass {
        return (object) array_merge([
            'batchid' => 'b0000000-0000-4000-8000-000000000001',
            'component' => 'mod_page',
            'itemtype' => 'content',
            'itemid' => 7,
            'courseid' => 2,
            'field' => 'content',
            'mode' => 'replace',
            'lang' => null,
            'oldtext' => 'old',
            'oldformat' => FORMAT_HTML,
            'newtext' => 'new',
            'newformat' => FORMAT_HTML,
            'oldhash' => sha1('old'),
            'newhash' => sha1('new'),
            'redacted' => 0,
            'pointers' => null,
            'userid' => 0,
            'timecreated' => time(),
            'reason' => 'test',
        ], $overrides);
    }

    /**
     * A recorded row can be read back.
     */
    public function test_record_and_get(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $id = revision::record($this->row(['userid' => $user->id]));
        $this->assertGreaterThan(0, $id);
        $got = revision::get($id);
        $this->assertSame('old', $got->oldtext);
        $this->assertSame('new', $got->newtext);
        $this->assertEquals($user->id, $got->userid);
        $this->assertNull($got->undoneby);
    }

    /**
     * A redacted row may not carry old text.
     */
    public function test_redacted_row_cannot_hold_oldtext(): void {
        $this->resetAfterTest();
        $this->expectException(\coding_exception::class);
        revision::record($this->row(['redacted' => 1, 'oldtext' => 'secret']));
    }

    /**
     * Querying by item and by batch.
     */
    public function test_query_by_item_and_batch(): void {
        $this->resetAfterTest();
        $a = revision::record($this->row());
        $b = revision::record($this->row(['itemid' => 8, 'batchid' => 'b0000000-0000-4000-8000-000000000002']));
        $byitem = revision::query(['component' => 'mod_page', 'itemtype' => 'content', 'itemid' => 7]);
        $this->assertCount(1, $byitem);
        $this->assertEquals($a, reset($byitem)->id);
        $this->assertCount(1, revision::for_batch('b0000000-0000-4000-8000-000000000002'));
        $batch = revision::for_batch('b0000000-0000-4000-8000-000000000002');
        $this->assertEquals($b, reset($batch)->id);
        $this->assertCount(2, revision::query([]));
        $this->assertCount(1, revision::query([], 1, 1));
    }

    /**
     * Stripping earlier revisions of a redacted field keeps hashes and leaves other fields alone.
     */
    public function test_redact_earlier_strips_text_of_that_field_only(): void {
        $this->resetAfterTest();
        $early = revision::record($this->row());
        $otherfield = revision::record($this->row(['field' => 'intro']));
        $otheritem = revision::record($this->row(['itemid' => 8]));
        $red = revision::record($this->row(['redacted' => 1, 'oldtext' => null, 'newtext' => null]));
        revision::redact_earlier($red);
        $row = revision::get($early);
        $this->assertNull($row->oldtext);
        $this->assertNull($row->newtext);
        $this->assertEquals(1, $row->redacted);
        $this->assertSame(sha1('new'), $row->newhash);
        $this->assertSame('old', revision::get($otherfield)->oldtext);
        $this->assertSame('old', revision::get($otheritem)->oldtext);
    }

    /**
     * Undo batches and fully undone batches are recognised.
     */
    public function test_undo_batch_and_fully_undone_detection(): void {
        $this->resetAfterTest();
        $orig = revision::record($this->row());
        $undo = revision::record($this->row(['batchid' => 'b0000000-0000-4000-8000-000000000002']));
        $this->assertFalse(revision::is_undo_batch('b0000000-0000-4000-8000-000000000001'));
        $this->assertFalse(revision::is_fully_undone('b0000000-0000-4000-8000-000000000001'));
        revision::mark_undone($orig, $undo);
        $this->assertTrue(revision::is_undo_batch('b0000000-0000-4000-8000-000000000002'));
        $this->assertFalse(revision::is_undo_batch('b0000000-0000-4000-8000-000000000001'));
        $this->assertTrue(revision::is_fully_undone('b0000000-0000-4000-8000-000000000001'));
        $this->assertFalse(revision::is_fully_undone('b0000000-0000-4000-8000-000000000009'));
    }

    /**
     * Pruning removes only old rows.
     */
    public function test_prune_older_than_keeps_recent(): void {
        $this->resetAfterTest();
        revision::record($this->row(['timecreated' => time() - 100 * DAYSECS]));
        $keep = revision::record($this->row(['timecreated' => time() - DAYSECS]));
        $this->assertSame(1, revision::prune_older_than(90));
        $this->assertCount(1, revision::query([]));
        $this->assertEquals($keep, revision::get($keep)->id);
    }

    /**
     * Purge honours the course filter.
     */
    public function test_purge_by_course_filter(): void {
        $this->resetAfterTest();
        revision::record($this->row(['courseid' => 2]));
        revision::record($this->row(['courseid' => 3]));
        $this->assertSame(1, revision::purge(['courseid' => 2]));
        $left = revision::query([]);
        $this->assertCount(1, $left);
        $this->assertEquals(3, reset($left)->courseid);
    }

    /**
     * Marking a revision undone records the undoing revision.
     */
    public function test_mark_undone(): void {
        $this->resetAfterTest();
        $a = revision::record($this->row());
        $b = revision::record($this->row());
        revision::mark_undone($a, $b);
        $this->assertEquals($b, revision::get($a)->undoneby);
    }

    /**
     * The newest batch of a user is found.
     */
    public function test_last_batch_for_user(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->assertNull(revision::last_batch_for_user($user->id));
        revision::record($this->row(['userid' => $user->id, 'timecreated' => time() - 50]));
        revision::record($this->row([
            'userid' => $user->id, 'timecreated' => time() - 10, 'batchid' => 'b0000000-0000-4000-8000-000000000009',
        ]));
        $this->assertSame('b0000000-0000-4000-8000-000000000009', revision::last_batch_for_user($user->id));
    }

    /**
     * Unknown keys and non-scalar values are rejected.
     */
    public function test_invalid_filters_throw(): void {
        $this->resetAfterTest();
        try {
            revision::query(['bogus' => 1]);
            $this->fail('Unknown key accepted');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('Unknown revision filter key: bogus', $e->getMessage());
        }
        $this->expectException(\coding_exception::class);
        revision::purge(['itemid' => null]);
    }

    /**
     * An array filter value is rejected.
     */
    public function test_array_filter_value_throws(): void {
        $this->resetAfterTest();
        $this->expectException(\coding_exception::class);
        revision::query(['component' => ['a', 'b']]);
    }

    /**
     * The olderthan filter works through query().
     */
    public function test_query_olderthan(): void {
        $this->resetAfterTest();
        $old = revision::record($this->row(['timecreated' => 1000]));
        revision::record($this->row(['timecreated' => 5000]));
        $res = revision::query(['olderthan' => 2000]);
        $this->assertSame([$old], array_map('intval', array_keys($res)));
    }

    /**
     * Pruning with zero or negative days deletes nothing.
     */
    public function test_prune_nonpositive_is_noop(): void {
        $this->resetAfterTest();
        revision::record($this->row(['timecreated' => 1000]));
        $this->assertSame(0, revision::prune_older_than(0));
        $this->assertSame(0, revision::prune_older_than(-5));
        $this->assertCount(1, revision::query([]));
    }
}
