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

use local_contentapi\local\resolver\fake_resolver;
use local_contentapi\local\revision;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/writes_testbase.php');

/**
 * Tests for undo_batch and rollback.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\external\undo_batch::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\external\rollback::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\local\undo::class)]
final class undo_test extends writes_testbase {
    public function test_undo_batch_restores_in_reverse_and_links_revisions(): void {
        // The same field twice in one batch: reverse order restores the first old text.
        $this->item(1, 'v0');
        $this->item(2, 'w0');
        $w = $this->update([
            $this->entry(1, 'v0', ['text' => 'v1']),
            $this->entry(2, 'w0', ['text' => 'w1']),
            $this->entry(1, 'v1', ['text' => 'v2']),
        ]);
        $r = undo_batch::execute($w['batchid'], 'back out');
        $r = \core_external\external_api::clean_returnvalue(undo_batch::execute_returns(), $r);
        $this->assertNotSame($w['batchid'], $r['batchid']);
        $this->assertCount(3, $r['results']);
        $this->assertSame('v0', fake_resolver::$items[1]['text']);
        $this->assertSame('w0', fake_resolver::$items[2]['text']);
        $ids = array_column($w['results'], 'revisionid');
        // Reverse order: last revision is undone first.
        $this->assertEquals(array_reverse($ids), array_column($r['results'], 'sourcerevisionid'));
        foreach ($r['results'] as $res) {
            $this->assertSame('ok', $res['status']);
            $this->assertEquals($this->course->id, $res['courseid']);
            $old = revision::get($res['sourcerevisionid']);
            $this->assertEquals($res['revisionid'], $old->undoneby);
            $this->assertSame('back out', revision::get($res['revisionid'])->reason);
        }
    }

    public function test_undo_skips_redacted_and_conflicts_on_changed_field(): void {
        $this->item(1, 'one');
        $this->item(2, 'call 123-45');
        $this->item(3, 'three');
        $w = $this->update([
            $this->entry(1, 'one'),
            $this->entry(2, 'call 123-45', ['mode' => 'redact', 'redaction' => 'num', 'text' => null]),
            $this->entry(3, 'three'),
        ]);
        fake_resolver::$items[3]['text'] = 'edited by a human';
        $r = undo_batch::execute($w['batchid'], 'back out');
        $r = \core_external\external_api::clean_returnvalue(undo_batch::execute_returns(), $r);
        $this->assertSame('conflict', $r['results'][0]['status']);
        $this->assertSame('skipped', $r['results'][1]['status']);
        $this->assertSame('ok', $r['results'][2]['status']);
        $this->assertSame('edited by a human', fake_resolver::$items[3]['text']);
        $this->assertSame('call [x]', fake_resolver::$items[2]['text']);
        $this->assertSame('one', fake_resolver::$items[1]['text']);
        // Already undone rows are skipped on a second pass.
        $again = undo_batch::execute($w['batchid'], 'again');
        $this->assertSame('skipped', $again['results'][2]['status']);
    }

    public function test_rollback_single_revision(): void {
        $this->item(1, 'one');
        $w = $this->update([$this->entry(1, 'one')]);
        $revid = $w['results'][0]['revisionid'];
        fake_resolver::$items[1]['text'] = 'changed since';
        $r = rollback::execute($revid, 'undo it');
        $r = \core_external\external_api::clean_returnvalue(rollback::execute_returns(), $r);
        $this->assertSame('conflict', $r['status']);
        $this->assertSame('changed since', fake_resolver::$items[1]['text']);
        $r = rollback::execute($revid, 'undo it', true);
        $r = \core_external\external_api::clean_returnvalue(rollback::execute_returns(), $r);
        $this->assertSame('ok', $r['status']);
        $this->assertSame('one', fake_resolver::$items[1]['text']);
        $this->assertNotNull($r['revisionid']);
        $this->assertEquals($r['revisionid'], revision::get($revid)->undoneby);
    }

    public function test_undo_restores_text_with_broken_markup(): void {
        $broken = '{mlang da}unclosed';
        $this->item(1, $broken);
        $w = $this->update([$this->entry(1, $broken, ['text' => 'fixed'])]);
        $this->assertSame('ok', $w['results'][0]['status']);
        $r = undo_batch::execute($w['batchid'], 'back out');
        $this->assertSame('ok', $r['results'][0]['status']);
        $this->assertSame($broken, fake_resolver::$items[1]['text']);
    }

    public function test_undo_of_lang_mode_revision(): void {
        $text = '{mlang en}a{mlang}{mlang da}b{mlang}';
        $this->item(1, $text);
        $hash = \local_contentapi\local\mlang::parse($text)->block_hash('da');
        $w = $this->update([$this->entry(1, $text, ['mode' => 'lang', 'lang' => 'da', 'text' => 'c', 'expectedhash' => $hash])]);
        $this->assertSame('ok', $w['results'][0]['status']);
        $this->assertSame('{mlang en}a{mlang}{mlang da}c{mlang}', fake_resolver::$items[1]['text']);
        $r = undo_batch::execute($w['batchid'], 'back out');
        $this->assertSame('ok', $r['results'][0]['status']);
        $this->assertSame($text, fake_resolver::$items[1]['text']);
    }

    public function test_undo_without_capability_is_refused_without_metadata(): void {
        $this->item(1, 'one');
        $w = $this->update([$this->entry(1, 'one')]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($student);
        $r = rollback::execute($w['results'][0]['revisionid'], 'nope');
        $this->assertSame('refused', $r['status']);
        $this->assertSame('nocapability', $r['code']);
        $this->assertSame('', $r['displayname']);
        $this->assertSame('', $r['coursename']);
        $b = undo_batch::execute($w['batchid'], 'nope');
        $this->assertSame('refused', $b['results'][0]['status']);
        $this->assertSame('', $b['results'][0]['displayname']);
        $this->assertSame('new 1', fake_resolver::$items[1]['text']);
    }

    public function test_rollback_of_missing_revision(): void {
        $this->expectException(\local_contentapi\local\content_exception::class);
        rollback::execute(999999, 'x');
    }
}
