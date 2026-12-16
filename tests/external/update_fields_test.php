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

use local_contentapi\local\content_exception;
use local_contentapi\local\resolver\fake_resolver;
use local_contentapi\local\revision;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/writes_testbase.php');

/**
 * Tests for the update_fields external function.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\external\update_fields::class)]
final class update_fields_test extends writes_testbase {
    public function test_replace_batch_returns_batchid_and_ok_results(): void {
        $this->item(1, 'one');
        $this->item(2, 'two');
        $r = $this->update([$this->entry(1, 'one'), $this->entry(2, 'two')]);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $r['batchid']);
        $this->assertCount(2, $r['results']);
        $this->assertSame([0, 1], array_column($r['results'], 'index'));
        foreach ($r['results'] as $i => $res) {
            $this->assertSame('ok', $res['status']);
            $this->assertSame('new ' . ($i + 1), $res['newtext']);
            $this->assertSame($this->hashof('new ' . ($i + 1)), $res['newhash']);
            $this->assertEquals($this->course->id, $res['courseid']);
            $this->assertSame($this->course->fullname, $res['coursename']);
            $this->assertSame('Fake ' . ($i + 1), $res['displayname']);
            $this->assertSame('https://example.invalid/view/' . ($i + 1), $res['viewurl']);
        }
        $this->assertSame('new 2', fake_resolver::$items[2]['text']);
        $this->assertCount(2, revision::for_batch($r['batchid']));
    }

    public function test_write_result_metadata_is_masked(): void {
        set_config('maskpatterns', "Fake \\d\n" . preg_quote($this->course->fullname), 'local_contentapi');
        $this->item(1, 'one');
        $r = $this->update([$this->entry(1, 'one', ['text' => 'Fake 1 says hi'])]);
        $this->assertSame('ok', $r['results'][0]['status']);
        $this->assertSame('[MASKED]', $r['results'][0]['displayname']);
        $this->assertSame('[MASKED] says hi', $r['results'][0]['newtext']);
        $this->assertSame('[MASKED]', $r['results'][0]['coursename']);
    }

    public function test_lang_write_on_empty_field_with_create_other(): void {
        $this->item(1, '');
        $r = $this->update([$this->entry(1, '', ['mode' => 'lang', 'lang' => 'da', 'text' => 'hej', 'createother' => true])]);
        $this->assertSame('ok', $r['results'][0]['status']);
        $this->assertSame('{mlang da}hej{mlang}', $r['results'][0]['newtext']);
        $this->assertSame('{mlang da}hej{mlang}', fake_resolver::$items[1]['text']);
    }

    public function test_stop_on_error_stops_after_first_failure(): void {
        $this->item(1, 'one');
        $this->item(2, 'two');
        $r = $this->update([$this->entry(1, 'one', ['expectedhash' => sha1('x')]), $this->entry(2, 'two')]);
        $this->assertSame('conflict', $r['results'][0]['status']);
        $this->assertSame('skipped', $r['results'][1]['status']);
        $this->assertSame(1, $r['results'][1]['index']);
        $this->assertSame('Not attempted: an earlier item in this call failed.', $r['results'][1]['message']);
        $this->assertSame('two', fake_resolver::$items[2]['text']);
        // Without stoponerror the second item goes through.
        $r = $this->update([$this->entry(1, 'one', ['expectedhash' => sha1('x')]), $this->entry(2, 'two')], false, false);
        $this->assertSame('ok', $r['results'][1]['status']);
        $this->assertSame('new 2', fake_resolver::$items[2]['text']);
    }

    public function test_dry_run_returns_no_hash_and_no_revision(): void {
        global $DB;
        $this->item(1, 'one');
        $r = $this->update([$this->entry(1, 'one')], true);
        $this->assertSame('ok', $r['results'][0]['status']);
        $this->assertNull($r['results'][0]['newhash']);
        $this->assertNull($r['results'][0]['revisionid']);
        $this->assertSame('one', fake_resolver::$items[1]['text']);
        $this->assertSame(0, $DB->count_records('local_contentapi_revision'));
    }

    public function test_redact_by_name_returns_matches_only(): void {
        $this->item(1, '<p>call 123-45 and 678-90</p>');
        $r = $this->update([
            $this->entry(1, '<p>call 123-45 and 678-90</p>', ['mode' => 'redact', 'redaction' => 'num', 'text' => null]),
        ]);
        $res = $r['results'][0];
        $this->assertSame('ok', $res['status']);
        $this->assertSame(2, $res['matches']);
        $this->assertNull($res['newtext']);
        $json = json_encode($r);
        $this->assertFalse(str_contains($json, 'oldtext'));
        $this->assertFalse(str_contains($json, '123-45'));
        $this->assertFalse(str_contains($json, '\\d{3}'));
        $this->assertSame('<p>call [x] and [x]</p>', fake_resolver::$items[1]['text']);
        $rev = revision::get($res['revisionid']);
        $this->assertEquals(1, $rev->redacted);
        $this->assertNull($rev->oldtext);
    }

    public function test_undo_last_targets_callers_newest_batch(): void {
        $this->item(1, 'one');
        $this->item(2, 'two');
        $admin = get_admin();
        $a = $this->update([$this->entry(1, 'one')]);
        $manager = $this->getDataGenerator()->create_and_enrol($this->course, 'manager');
        $this->setUser($manager);
        $b = $this->update([$this->entry(2, 'two')]);
        $this->setUser($admin);
        $r = undo_last::execute('oops');
        $r = \core_external\external_api::clean_returnvalue(undo_last::execute_returns(), $r);
        $this->assertNotSame($a['batchid'], $r['batchid']);
        $this->assertSame('ok', $r['results'][0]['status']);
        $this->assertSame('one', fake_resolver::$items[1]['text']);
        $this->assertSame('new 2', fake_resolver::$items[2]['text']);
    }

    public function test_item_without_expectedhash_refused_with_read_first_message(): void {
        $this->item(1, 'one');
        $r = $this->update([$this->entry(1, 'one', ['expectedhash' => null])]);
        $this->assertSame('refused', $r['results'][0]['status']);
        $this->assertSame('hashrequired', $r['results'][0]['code']);
        $this->assertStringContainsString('Read the field first', $r['results'][0]['message']);
        $this->assertSame('one', fake_resolver::$items[1]['text']);
    }

    public function test_redact_does_not_touch_pluginfile_urls(): void {
        $text = '<img src="@@PLUGINFILE@@/123-45.png"> 123-45';
        $this->item(1, $text);
        $r = $this->update([$this->entry(1, $text, ['mode' => 'redact', 'redaction' => 'num', 'text' => null])]);
        $this->assertSame(1, $r['results'][0]['matches']);
        $this->assertSame('<img src="@@PLUGINFILE@@/123-45.png"> [x]', fake_resolver::$items[1]['text']);
    }

    public function test_batch_over_maxbatch_rejected(): void {
        set_config('maxbatch', 2, 'local_contentapi');
        $items = [];
        for ($i = 1; $i <= 3; $i++) {
            $this->item($i, 'x');
            $items[] = $this->entry($i, 'x');
        }
        try {
            update_fields::execute($items);
            $this->fail('expected invalidrequest');
        } catch (content_exception $e) {
            $this->assertSame('invalidrequest', $e->errorcode);
            $this->assertStringContainsString('2', $e->getMessage());
            $this->assertStringContainsString('3', $e->getMessage());
        }
    }

    public function test_newtext_is_masked(): void {
        set_config('maskpatterns', 'secret\\d+', 'local_contentapi');
        $this->item(1, 'one');
        $r = $this->update([$this->entry(1, 'one', ['text' => 'a secret42 b'])]);
        $this->assertSame('a [MASKED] b', $r['results'][0]['newtext']);
        $this->assertSame('a secret42 b', fake_resolver::$items[1]['text']);
    }

    public function test_refused_result_carries_no_item_metadata(): void {
        $this->item(1, 'one');
        set_config('writablecourses', '', 'local_contentapi');
        $r = $this->update([$this->entry(1, 'one')]);
        $res = $r['results'][0];
        $this->assertSame('refused', $res['status']);
        $this->assertSame('notwritablecourse', $res['code']);
        $this->assertSame('', $res['displayname']);
        $this->assertSame('', $res['coursename']);
        $this->assertSame('', $res['viewurl']);
        $this->assertSame(0, $res['courseid']);
    }

    public function test_empty_or_overlong_reason_refused(): void {
        $this->item(1, 'one');
        $r = $this->update([$this->entry(1, 'one', ['reason' => ''])], false, false);
        $this->assertSame('refused', $r['results'][0]['status']);
        $this->assertSame('invalidrequest', $r['results'][0]['code']);
        $r = $this->update([$this->entry(1, 'one', ['reason' => str_repeat('a', 256)])], false, false);
        $this->assertSame('invalidrequest', $r['results'][0]['code']);
        $this->assertSame('one', fake_resolver::$items[1]['text']);
    }

    public function test_batch_cap_is_fifty_when_maxbatch_unusable(): void {
        set_config('maxbatch', 0, 'local_contentapi');
        $items = [];
        for ($i = 1; $i <= 51; $i++) {
            $items[] = $this->entry($i, 'x');
        }
        $this->expectException(content_exception::class);
        update_fields::execute($items);
    }

    public function test_returns_structure_has_no_token_fields(): void {
        $classes = [update_fields::class, undo_batch::class, undo_last::class, rollback::class,
            purge_revisions::class, purge_course_cache::class];
        foreach ($classes as $class) {
            $this->walk($class::execute_returns(), $class);
        }
    }

    /**
     * Walk a return structure and refuse token-like or url keys.
     *
     * @param mixed $desc Description node.
     * @param string $where Label.
     */
    private function walk($desc, string $where): void {
        if ($desc instanceof \core_external\external_multiple_structure) {
            $this->walk($desc->content, $where);
        } else if ($desc instanceof \core_external\external_single_structure) {
            foreach ($desc->keys as $key => $sub) {
                $this->assertDoesNotMatchRegularExpression('/token/i', $key, $where);
                $this->assertNotSame('url', $key, $where);
                $this->walk($sub, $where);
            }
        }
    }

    public function test_undo_last_never_undoes_an_undo(): void {
        $this->item(1, 'one');
        $this->update([$this->entry(1, 'one')]);
        $first = \core_external\external_api::clean_returnvalue(undo_last::execute_returns(), undo_last::execute('oops'));
        $this->assertSame('ok', $first['results'][0]['status']);
        $this->assertSame('one', fake_resolver::$items[1]['text']);
        $second = \core_external\external_api::clean_returnvalue(undo_last::execute_returns(), undo_last::execute('again'));
        $this->assertNull($second['batchid']);
        $this->assertSame([], $second['results']);
        $this->assertStringContainsString('undo_batch', $second['message']);
        $this->assertSame('one', fake_resolver::$items[1]['text']);
    }

    public function test_undo_last_after_a_call_that_changed_nothing_does_not_reach_back(): void {
        $this->item(1, 'one');
        $this->item(2, 'two');
        $this->update([$this->entry(1, 'one')]);
        $r = $this->update([$this->entry(2, 'two', ['expectedhash' => sha1('stale')])]);
        $this->assertSame('conflict', $r['results'][0]['status']);
        $out = \core_external\external_api::clean_returnvalue(undo_last::execute_returns(), undo_last::execute('oops'));
        $this->assertNull($out['batchid']);
        $this->assertSame([], $out['results']);
        $this->assertSame('new 1', fake_resolver::$items[1]['text']);
    }

    public function test_undo_last_after_undo_batch_does_nothing(): void {
        $this->item(1, 'one');
        $w = $this->update([$this->entry(1, 'one')]);
        undo_batch::execute($w['batchid'], 'manual');
        $this->assertSame('one', fake_resolver::$items[1]['text']);
        $out = undo_last::execute('oops');
        $this->assertNull($out['batchid']);
        $this->assertSame('one', fake_resolver::$items[1]['text']);
    }

    public function test_undo_batch_names_the_source_batch(): void {
        $this->item(1, 'one');
        $w = $this->update([$this->entry(1, 'one')]);
        $r = \core_external\external_api::clean_returnvalue(undo_batch::execute_returns(), undo_batch::execute($w['batchid'], 'x'));
        $this->assertSame($w['batchid'], $r['sourcebatchid']);
    }
}
