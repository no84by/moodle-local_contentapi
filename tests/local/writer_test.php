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

use local_contentapi\local\hash;
use local_contentapi\local\resolver\fake_resolver;
use local_contentapi\local\resolver\fieldvalue;
use local_contentapi\local\resolver\registry;
use local_contentapi\local\revision;

/**
 * Tests for the write door.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\local\writer::class)]
final class writer_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private $course;

    protected function setUp(): void {
        parent::setUp();
        require_once(__DIR__ . '/../fixtures/fake_resolver.php');
        $this->resetAfterTest();
        // The writer rolls back its own delegated transaction on failure; reset by truncation, not by rollback.
        $this->preventResetByRollback();
        $this->setAdminUser();
        fake_resolver::reset();
        registry::reset();
        registry::register('fake', 'thing', new fake_resolver());
        writer::$locktimeout = 10;
        $this->course = $this->getDataGenerator()->create_course();
        set_config('writablecourses', (string) $this->course->id, 'local_contentapi');
        set_config('requireexpectedhash', 1, 'local_contentapi');
        set_config('maxtextbytes', 1048576, 'local_contentapi');
        $this->item(1, 'old text');
    }

    protected function tearDown(): void {
        writer::$locktimeout = 10;
        registry::reset();
        fake_resolver::reset();
        parent::tearDown();
    }

    /**
     * Create a fake item.
     *
     * @param int $id Item id.
     * @param string $text Text.
     * @param int|null $courseid Course id.
     */
    private function item(int $id, string $text, ?int $courseid = null): void {
        fake_resolver::$items[$id] = [
            'courseid' => $courseid ?? $this->course->id,
            'text' => $text,
            'format' => FORMAT_HTML,
        ];
    }

    /**
     * Build a request.
     *
     * @param array $o Overrides.
     * @return write_request
     */
    private function req(array $o = []): write_request {
        $r = new write_request();
        $r->component = 'fake';
        $r->itemtype = 'thing';
        $r->itemid = 1;
        $r->field = 'body';
        $r->mode = 'replace';
        $r->text = 'new text';
        $r->reason = 'test';
        $r->expectedhash = (new fieldvalue('old text', FORMAT_HTML))->hash();
        foreach ($o as $k => $v) {
            $r->$k = $v;
        }
        return $r;
    }

    /**
     * Run a write.
     *
     * @param write_request $r Request.
     * @param bool $dry Dry run.
     * @return write_result
     */
    private function go(write_request $r, bool $dry = false): write_result {
        return (new writer(writer::new_batchid(), $dry))->write($r);
    }

    /**
     * Keyed whole-field hash of a text in HTML format.
     *
     * @param string $t Text.
     * @return string
     */
    private function hashof(string $t): string {
        return (new fieldvalue($t, FORMAT_HTML))->hash();
    }

    public function test_replace_writes_revision_and_calls_resolver(): void {
        global $DB;
        $res = $this->go($this->req());
        $this->assertSame('ok', $res->status);
        $this->assertSame('new text', fake_resolver::$items[1]['text']);
        $this->assertSame($this->hashof('new text'), $res->newhash);
        $rev = revision::get($res->revisionid);
        $this->assertSame('old text', $rev->oldtext);
        $this->assertSame('new text', $rev->newtext);
        $this->assertSame($this->hashof('old text'), $rev->oldhash);
        $this->assertEquals($this->course->id, $rev->courseid);
        $this->assertSame('https://example.invalid/view/1', $res->viewurl);
        $this->assertSame(1, $DB->count_records('local_contentapi_revision'));
    }

    public function test_dry_run_writes_nothing_but_reports_no_hash(): void {
        global $DB;
        $res = $this->go($this->req(), true);
        $this->assertSame('ok', $res->status);
        $this->assertNull($res->newhash);
        $this->assertNull($res->revisionid);
        $this->assertSame('old text', fake_resolver::$items[1]['text']);
        $this->assertSame(0, $DB->count_records('local_contentapi_revision'));
        $this->assertSame(0, fake_resolver::$commits);
    }

    public function test_expected_hash_mismatch_is_conflict(): void {
        $res = $this->go($this->req(['expectedhash' => sha1('other')]));
        $this->assertSame('conflict', $res->status);
        $this->assertSame('conflict', $res->code);
        $this->assertSame('old text', fake_resolver::$items[1]['text']);
    }

    public function test_lang_mode_uses_block_hash(): void {
        $this->item(1, '{mlang en}Hello{mlang}{mlang ro}Salut{mlang}');
        $ok = $this->go($this->req(['mode' => 'lang', 'lang' => 'ro', 'text' => 'Buna', 'expectedhash' => hash::block('Salut')]));
        $this->assertSame('ok', $ok->status);
        $this->assertSame('{mlang en}Hello{mlang}{mlang ro}Buna{mlang}', fake_resolver::$items[1]['text']);
        $this->assertSame(hash::block('Buna'), $ok->newhash);
        // The whole-field hash is not accepted in lang mode.
        $bad = $this->go($this->req(['mode' => 'lang', 'lang' => 'en', 'text' => 'Hi',
            'expectedhash' => $this->hashof(fake_resolver::$items[1]['text'])]));
        $this->assertSame('conflict', $bad->status);
    }

    public function test_plain_sha1_is_not_accepted_as_expectedhash(): void {
        $this->item(1, 'old text');
        $res = $this->go($this->req(['expectedhash' => sha1(FORMAT_HTML . "\0" . 'old text')]));
        $this->assertSame('conflict', $res->status);
        $this->assertSame('old text', fake_resolver::$items[1]['text']);
    }

    public function test_upper_case_expectedhash_is_accepted(): void {
        $this->item(1, 'old text');
        $res = $this->go($this->req(['expectedhash' => strtoupper($this->hashof('old text'))]));
        $this->assertSame('ok', $res->status);
    }

    public function test_lang_write_refused_on_dirty_current_text(): void {
        $this->item(1, '{mlang en}Hello');
        $res = $this->go($this->req(['mode' => 'lang', 'lang' => 'en', 'text' => 'Hi', 'expectedhash' => hash::block('Hello')]));
        $this->assertSame('refused', $res->status);
        $this->assertSame('mlangunbalanced', $res->code);
        $this->assertStringContainsString('byte 0', $res->message);
    }

    public function test_force_only_applies_to_whole_field(): void {
        $this->item(1, '{mlang en}Hello');
        $res = $this->go($this->req(['mode' => 'lang', 'lang' => 'en', 'text' => 'Hi', 'force' => true,
            'expectedhash' => hash::block('Hello')]));
        $this->assertSame('refused', $res->status);
        $broken = $this->go($this->req(['text' => '{mlang en}Hi', 'expectedhash' => $this->hashof('{mlang en}Hello')]));
        $this->assertSame('refused', $broken->status);
        $forced = $this->go($this->req(['text' => '{mlang en}Hi', 'force' => true,
            'expectedhash' => $this->hashof('{mlang en}Hello')]));
        $this->assertSame('ok', $forced->status);
    }

    public function test_token_in_text_refused(): void {
        foreach (['see x/pluginfile.php?token=abc', 'a wstoken=1', 'https://x/webservice/pluginfile.php/1'] as $t) {
            $res = $this->go($this->req(['text' => $t]));
            $this->assertSame('refused', $res->status, $t);
            $this->assertSame('tokenintext', $res->code, $t);
        }
        $this->assertSame('old text', fake_resolver::$items[1]['text']);
    }

    public function test_text_over_maxtextbytes_refused(): void {
        set_config('maxtextbytes', 10, 'local_contentapi');
        $res = $this->go($this->req(['text' => str_repeat('x', 11)]));
        $this->assertSame('toolarge', $res->code);
        $this->assertSame('refused', $res->status);
    }

    public function test_course_not_in_writablecourses_refused(): void {
        set_config('writablecourses', (string) ($this->course->id + 100), 'local_contentapi');
        $res = $this->go($this->req());
        $this->assertSame('refused', $res->status);
        $this->assertSame('notwritablecourse', $res->code);
    }

    public function test_empty_writablecourses_refuses_everything(): void {
        set_config('writablecourses', '', 'local_contentapi');
        $this->assertSame('notwritablecourse', $this->go($this->req())->code);
    }

    public function test_scope_resolved_from_item_not_parameters(): void {
        $other = $this->getDataGenerator()->create_course();
        $this->item(2, 'old text', $other->id);
        $res = $this->go($this->req(['itemid' => 2]));
        $this->assertSame('notwritablecourse', $res->code);
        $this->assertSame('old text', fake_resolver::$items[2]['text']);
    }

    public function test_token_restricted_to_another_context_is_nocapability(): void {
        $other = $this->getDataGenerator()->create_course();
        \core_external\external_api::set_context_restriction(\context_course::instance($other->id));
        try {
            $res = $this->go($this->req());
        } finally {
            \core_external\external_api::set_context_restriction(null);
        }
        $this->assertSame('refused', $res->status);
        $this->assertSame('nocapability', $res->code);
        $this->assertSame('old text', fake_resolver::$items[1]['text']);
    }

    public function test_native_capability_checked_for_non_admin(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $this->course->id, 'editingteacher');
        $role = $DB->get_record('role', ['shortname' => 'editingteacher'], '*', MUST_EXIST);
        assign_capability('local/contentapi:write', CAP_ALLOW, $role->id, \context_system::instance()->id, true);
        fake_resolver::$cap = 'moodle/site:config';
        $this->setUser($user);
        $res = $this->go($this->req());
        $this->assertSame('refused', $res->status);
        $this->assertSame('nocapability', $res->code);
        // With a capability the teacher holds, the same write passes.
        fake_resolver::$cap = 'moodle/course:update';
        $this->assertSame('ok', $this->go($this->req())->status);
    }

    public function test_resolver_exception_rolls_back_revision(): void {
        global $DB;
        fake_resolver::$throw = true;
        $res = $this->go($this->req());
        $this->assertSame('error', $res->status);
        $this->assertNull($res->revisionid);
        $this->assertSame(0, $DB->count_records('local_contentapi_revision'));
        $this->assertSame('old text', fake_resolver::$items[1]['text']);
        $this->assertSame(0, fake_resolver::$commits);
        $this->assertDebuggingCalled();
    }

    public function test_concurrent_writes_one_conflicts(): void {
        global $CFG;
        // The database lock is re-entrant inside one connection; flock is not.
        $CFG->lock_factory = '\\core\\lock\\file_lock_factory';
        $factory = \core\lock\lock_config::get_lock_factory('local_contentapi');
        $held = $factory->get_lock('local_contentapi:fake:thing:1:body', 1);
        $this->assertNotFalse($held);
        writer::$locktimeout = 1;
        try {
            $res = $this->go($this->req());
        } finally {
            $held->release();
        }
        $this->assertSame('conflict', $res->status);
        $this->assertSame('locktimeout', $res->code);
        $this->assertSame('old text', fake_resolver::$items[1]['text']);
        $this->assertSame('ok', $this->go($this->req())->status);
    }

    public function test_redact_by_name_stores_hash_only_and_counts_matches(): void {
        set_config('redactions', json_encode(['digits' => ['pattern' => '/\d{3}/', 'replacement' => '###']]), 'local_contentapi');
        $text = '<p class="a123">Call 123 or 456</p> @@PLUGINFILE@@/789.png';
        $this->item(1, $text);
        $res = $this->go($this->req(['mode' => 'redact', 'redaction' => 'digits', 'text' => null,
            'expectedhash' => $this->hashof($text)]));
        $this->assertSame('ok', $res->status);
        $this->assertSame(2, $res->matches);
        $this->assertNull($res->newtext);
        $this->assertSame('<p class="a123">Call ### or ###</p> @@PLUGINFILE@@/789.png', fake_resolver::$items[1]['text']);
        $rev = revision::get($res->revisionid);
        $this->assertEquals(1, $rev->redacted);
        $this->assertNull($rev->oldtext);
        $this->assertNull($rev->newtext);
        $this->assertSame($this->hashof($text), $rev->oldhash);
        $this->assertSame([21, 28], json_decode($rev->pointers));
        $this->assertStringNotContainsString('\d{3}', json_encode($res));
    }

    public function test_redact_unknown_name_refused(): void {
        $res = $this->go($this->req(['mode' => 'redact', 'redaction' => 'nope', 'text' => null]));
        $this->assertSame('refused', $res->status);
        $this->assertSame('unknownredaction', $res->code);
        set_config('redactions', json_encode(['bad' => ['pattern' => '/(/', 'replacement' => '']]), 'local_contentapi');
        $bad = $this->go($this->req(['mode' => 'redact', 'redaction' => 'bad', 'text' => null]));
        $this->assertSame('invalidpattern', $bad->code);
        $this->assertStringNotContainsString('/(/', $bad->message);
    }

    public function test_redact_zero_matches_writes_nothing(): void {
        global $DB;
        set_config('redactions', json_encode(['digits' => ['pattern' => '/\d+/', 'replacement' => '#']]), 'local_contentapi');
        $res = $this->go($this->req(['mode' => 'redact', 'redaction' => 'digits', 'text' => null]));
        $this->assertSame('skipped', $res->status);
        $this->assertSame(0, $res->matches);
        $this->assertNull($res->revisionid);
        $this->assertSame(0, $DB->count_records('local_contentapi_revision'));
        $this->assertSame(0, fake_resolver::$commits);
    }

    public function test_hash_required_by_default_and_optional_when_setting_off(): void {
        $res = $this->go($this->req(['expectedhash' => null]));
        $this->assertSame('hashrequired', $res->code);
        $this->assertSame('old text', fake_resolver::$items[1]['text']);
        set_config('requireexpectedhash', 0, 'local_contentapi');
        $this->assertSame('ok', $this->go($this->req(['expectedhash' => null]))->status);
    }

    public function test_after_commit_called_once_on_success(): void {
        $this->go($this->req());
        $this->assertSame(1, fake_resolver::$commits);
        $this->go($this->req(['expectedhash' => sha1('wrong')]));
        $this->assertSame(1, fake_resolver::$commits);
    }

    public function test_lang_new_block_requires_field_hash(): void {
        $this->item(1, '{mlang en}Hello{mlang}');
        $r = ['mode' => 'lang', 'lang' => 'ro', 'text' => 'Salut'];
        $this->assertSame('hashrequired', $this->go($this->req($r + ['expectedhash' => null]))->code);
        $bad = $this->go($this->req($r + ['expectedhash' => hash::block('Hello')]));
        $this->assertSame('conflict', $bad->status);
        $this->assertSame($this->hashof('{mlang en}Hello{mlang}'), $bad->currenthash);
        $ok = $this->go($this->req($r + ['expectedhash' => $this->hashof('{mlang en}Hello{mlang}')]));
        $this->assertSame('ok', $ok->status);
        $this->assertSame('{mlang en}Hello{mlang}{mlang ro}Salut{mlang}', fake_resolver::$items[1]['text']);
    }

    public function test_lang_createother_requires_field_hash(): void {
        $r = ['mode' => 'lang', 'lang' => 'other', 'text' => 'X', 'createother' => true];
        $this->assertSame('hashrequired', $this->go($this->req($r + ['expectedhash' => null]))->code);
        $this->assertSame('conflict', $this->go($this->req($r + ['expectedhash' => sha1('x')]))->status);
        $this->assertSame('old text', fake_resolver::$items[1]['text']);
        $ok = $this->go($this->req($r));
        $this->assertSame('ok', $ok->status);
        $this->assertSame('{mlang other}X{mlang}', fake_resolver::$items[1]['text']);
    }

    public function test_invalid_requests_are_refused_not_errors(): void {
        $cases = [['mode' => 'bogus'], ['text' => null], ['mode' => 'lang', 'lang' => null],
            ['mode' => 'lang', 'lang' => 'en}x{mlang'], ['mode' => 'redact', 'text' => null, 'redaction' => null]];
        foreach ($cases as $o) {
            $res = $this->go($this->req($o));
            $this->assertSame('refused', $res->status, json_encode($o));
            $this->assertSame('invalidrequest', $res->code, json_encode($o));
        }
    }

    public function test_lang_result_size_is_checked(): void {
        $this->item(1, '{mlang en}' . str_repeat('a', 30) . '{mlang}');
        set_config('maxtextbytes', 50, 'local_contentapi');
        $res = $this->go($this->req(['mode' => 'lang', 'lang' => 'ro', 'text' => str_repeat('b', 15),
            'expectedhash' => $this->hashof(fake_resolver::$items[1]['text'])]));
        $this->assertSame('toolarge', $res->code);
    }

    public function test_after_commit_failure_is_a_warning(): void {
        global $DB;
        fake_resolver::$committhrows = true;
        $res = $this->go($this->req());
        $this->assertSame('ok', $res->status);
        $this->assertCount(1, $res->warnings);
        $this->assertNotNull($res->revisionid);
        $this->assertSame(1, $DB->count_records('local_contentapi_revision'));
        $this->assertSame('new text', fake_resolver::$items[1]['text']);
        $this->assertDebuggingCalled();
    }

    public function test_dry_run_in_lang_mode_returns_no_hash_either(): void {
        $this->item(1, '{mlang en}Hello{mlang}{mlang ro}Salut{mlang}');
        $res = $this->go($this->req([
            'mode' => 'lang', 'lang' => 'ro', 'text' => 'Buna', 'expectedhash' => hash::block('Salut'),
        ]), true);
        $this->assertSame('ok', $res->status);
        $this->assertNull($res->newhash);
    }

    public function test_refusals_carry_no_new_hash_or_text(): void {
        $res = $this->go($this->req(['text' => 'a token=abc']));
        $this->assertSame('refused', $res->status);
        $this->assertNull($res->newhash);
        $this->assertNull($res->newtext);
    }

    public function test_missing_item_is_invalidrequest_not_rolled_back(): void {
        $res = $this->go($this->req(['itemid' => 99]));
        $this->assertSame('refused', $res->status);
        $this->assertSame('invalidrequest', $res->code);
        $this->assertStringNotContainsString('rolled back', $res->message);
    }

    public function test_unknown_format_and_draft_on_a_field_without_file_area_are_refused(): void {
        $this->assertSame('invalidrequest', $this->go($this->req(['format' => 77]))->code);
        $this->assertSame('invalidrequest', $this->go($this->req(['draftitemid' => 5]))->code);
        $this->assertSame('old text', fake_resolver::$items[1]['text']);
        $fmt = $this->go($this->req(['format' => FORMAT_PLAIN]));
        $this->assertSame('ok', $fmt->status, $fmt->message);
    }

    public function test_redaction_strips_text_from_earlier_revisions_of_the_field(): void {
        global $DB;
        $redactions = ['num' => ['pattern' => '/\\d{3}-\\d{2}/', 'replacement' => '[x]']];
        set_config('redactions', json_encode($redactions), 'local_contentapi');
        $this->item(1, 'start');
        $first = $this->go($this->req(['text' => 'code 123-45', 'expectedhash' => $this->hashof('start')]));
        $this->assertSame('ok', $first->status);
        $red = $this->go($this->req(['mode' => 'redact', 'redaction' => 'num', 'text' => null,
            'expectedhash' => $this->hashof('code 123-45')]));
        $this->assertSame('ok', $red->status);
        $row = revision::get($first->revisionid);
        $this->assertNull($row->oldtext);
        $this->assertNull($row->newtext);
        $this->assertEquals(1, $row->redacted);
        $this->assertSame($this->hashof('code 123-45'), $row->newhash);
        foreach ($DB->get_records('local_contentapi_revision') as $stored) {
            $this->assertStringNotContainsString('123-45', (string) $stored->oldtext . (string) $stored->newtext);
        }
        $undo = \local_contentapi\local\undo::revision($first->revisionid, 'back', true);
        $this->assertSame('skipped', $undo->status);
        $this->assertStringContainsString('redaction', $undo->message);
        $this->assertSame('code [x]', fake_resolver::$items[1]['text']);
    }

    public function test_broken_mask_pattern_refuses_the_write_before_anything_changes(): void {
        set_config('maskpatterns', '(unclosed', 'local_contentapi');
        $res = $this->go($this->req());
        $this->assertSame('refused', $res->status);
        $this->assertSame('invalidpattern', $res->code);
        $this->assertSame('old text', fake_resolver::$items[1]['text']);
    }
}
