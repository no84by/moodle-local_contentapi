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

use local_contentapi\local\hash;
use core_external\external_api;
use local_contentapi\local\content_exception;
use local_contentapi\local\resolver\registry;
use local_contentapi\local\revision;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/resolver_testbase.php');
require_once(__DIR__ . '/../fixtures/fake_resolver.php');

/**
 * Tests for the read external functions.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\external\get_fields::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\external\get_course_map::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\external\search_text::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\external\get_lesson::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\external\get_revisions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\external\get_revision::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\external\mlang_inspect::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\local\mask::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\local\reader::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\local\search::class)]
final class reads_test extends \local_contentapi\local\resolver\resolver_testbase {
    /** @var string Pattern that must never appear in anything a read returns. */
    private const LEAK = '/token=|wstoken|pluginfile\.php/';

    /**
     * Call an external function the way the web service layer does and validate the result.
     *
     * @param string $class Class name without namespace.
     * @param mixed ...$args Arguments of execute().
     * @return array
     */
    private function call(string $class, ...$args): array {
        $fqcn = 'local_contentapi\\external\\' . $class;
        $result = $fqcn::execute(...$args);
        $clean = external_api::clean_returnvalue($fqcn::execute_returns(), $result);
        $this->assertDoesNotMatchRegularExpression(self::LEAK, json_encode($clean));
        return $clean;
    }

    /**
     * Item reference for get_fields.
     *
     * @param string $component Component.
     * @param string $itemtype Item type.
     * @param int $itemid Item id.
     * @param string $field Field.
     * @return array
     */
    private function ref(string $component, string $itemtype, int $itemid, string $field): array {
        return ['component' => $component, 'itemtype' => $itemtype, 'itemid' => $itemid, 'field' => $field];
    }

    /**
     * Create a page and set its content straight in the database.
     *
     * @param string $content Content.
     * @param array $extra Extra generator fields.
     * @return \stdClass
     */
    private function page(string $content, array $extra = []): \stdClass {
        global $DB;
        $page = $this->getDataGenerator()->create_module('page', $extra + ['course' => $this->course->id, 'name' => 'A page']);
        $DB->update_record('page', (object) ['id' => $page->id, 'content' => $content, 'contentformat' => FORMAT_HTML]);
        return $page;
    }

    public function test_get_fields_returns_hash_blocks_files_no_urls(): void {
        global $DB;
        $page = $this->page('placeholder');
        [$draftid, $link] = $this->draft_with_file('file.txt');
        $text = '{mlang en}Hello' . $link . '{mlang}{mlang ro}Salut{mlang}';
        $this->assertSame('ok', $this->door('mod_page', 'cm', (int) $page->cmid, 'content', $text, $draftid)->status);
        $stored = $DB->get_field('page', 'content', ['id' => $page->id]);

        $out = $this->call('get_fields', [
            $this->ref('mod_page', 'cm', (int) $page->cmid, 'content'),
            $this->ref('mod_page', 'cm', (int) $page->cmid, 'name'),
        ]);
        $this->assertSame(['data'], array_keys($out));
        $this->assertCount(2, $out['data']);
        $row = $out['data'][0];
        $this->assertSame($stored, $row['text']);
        $this->assertSame((int) FORMAT_HTML, $row['format']);
        $this->assertSame(hash::field($stored, FORMAT_HTML), $row['hash']);
        $this->assertSame([
            ['langs' => ['en'], 'hash' => hash::block(substr($stored, 10, strpos($stored, '{mlang}') - 10))],
            ['langs' => ['ro'], 'hash' => hash::block('Salut')],
        ], $row['blocks']);
        $this->assertFalse($row['shared']);
        $this->assertSame(['en', 'ro'], $row['languages']);
        $this->assertSame([], $row['problems']);
        $this->assertCount(1, $row['files']);
        $file = $row['files'][0];
        $this->assertSame('file.txt', $file['filename']);
        $this->assertSame(12, $file['filesize']);
        $this->assertSame('/', $file['filepath']);
        $this->assertSame('text/plain', $file['mimetype']);
        $this->assertSame(\context_module::instance($page->cmid)->id, $file['contextid']);
        $this->assertSame('mod_page', $file['component']);
        $this->assertSame('content', $file['filearea']);
        $this->assertSame(0, $file['itemid']);
        $this->assertArrayHasKey('fileid', $file);
        $this->assertSame((int) $this->course->id, $row['courseid']);
        $this->assertSame((int) $page->cmid, $row['cmid']);
        $this->assertArrayHasKey('sectionid', $row);
        $this->assertStringContainsString('/mod/page/view.php?id=' . $page->cmid, $row['viewurl']);
        $this->assertSame('A page', $row['displayname']);
        $this->assertGreaterThan(0, $row['timemodified']);

        $name = $out['data'][1];
        $this->assertSame('A page', $name['text']);
        $this->assertSame(hash::field('A page', 0), $name['hash']);
        $this->assertSame([], $name['files']);
        $this->assertSame([], $name['blocks']);
        $this->assertTrue($name['shared']);
    }

    public function test_get_fields_unknown_field_lists_valid_ones(): void {
        $page = $this->page('x');
        try {
            $this->call('get_fields', [$this->ref('mod_page', 'cm', (int) $page->cmid, 'nope')]);
            $this->fail('expected invalidfield');
        } catch (content_exception $e) {
            $this->assertSame('invalidfield', $e->errorcode);
            $this->assertStringContainsString('content, intro, name', $e->getMessage());
        }
        $this->expectException(content_exception::class);
        $this->call('get_fields', [$this->ref('mod_nothing', 'cm', 1, 'name')]);
    }

    public function test_get_course_map_lists_sections_modules_lesson_children_and_restriction_lang(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $page = $this->page('<p>x</p>');
        $label = $gen->create_module('label', ['course' => $this->course->id, 'intro' => 'Lbl']);
        $forum = $gen->create_module('forum', ['course' => $this->course->id]);
        $hidden = $gen->create_module('url', ['course' => $this->course->id, 'visible' => 0]);
        $lesson = $gen->create_module('lesson', ['course' => $this->course->id]);
        $lg = $gen->get_plugin_generator('mod_lesson');
        $p1 = $lg->create_content($lesson, ['title' => 'First']);
        $p2 = $lg->create_content($lesson, ['title' => 'Second', 'pageid' => $p1->id]);
        $DB->set_field('lesson_pages', 'contents', '{mlang en}One{mlang}{mlang ro}Unu{mlang}', ['id' => $p1->id]);

        $availability = '{"op":"&","c":[{"op":"|","c":[{"type":"date","d":">=","t":1},'
            . '{"type":"language","id":"ro"}]}],"show":true}';
        $pagesection = (int) $DB->get_field('course_modules', 'section', ['id' => $page->cmid]);
        $DB->set_field('course_modules', 'availability', $availability, ['id' => $page->cmid]);
        $DB->set_field(
            'course_sections',
            'availability',
            '{"op":"&","c":[{"type":"language","id":"da"}],"showc":[true]}',
            ['id' => $pagesection]
        );
        $DB->set_field('course_sections', 'visible', 0, ['course' => $this->course->id, 'section' => 3]);

        $map = $this->call('get_course_map', (int) $this->course->id);
        $this->assertSame((int) $this->course->id, $map['courseid']);
        $this->assertCount(4, $map['sections']);
        $sec = null;
        foreach ($map['sections'] as $s) {
            if ($s['sectionid'] === $pagesection) {
                $sec = $s;
            }
        }
        $this->assertNotNull($sec);
        $this->assertSame('da', $sec['restrictionlang']);
        $this->assertSame(['name', 'summary'], array_column($sec['fields'], 'field'));
        $this->assertFalse($map['sections'][3]['visible']);
        $this->assertArrayNotHasKey('restrictionlang', $map['sections'][3]);

        $mods = [];
        foreach ($map['sections'] as $s) {
            foreach ($s['modules'] as $m) {
                $mods[$m['cmid']] = $m;
            }
        }
        $this->assertCount(5, $mods);
        $pm = $mods[$page->cmid];
        $this->assertSame('page', $pm['modname']);
        $this->assertSame('A page', $pm['name']);
        $this->assertSame('ro', $pm['restrictionlang']);
        $this->assertSame('mod_page', $pm['component']);
        $this->assertSame('cm', $pm['itemtype']);
        $this->assertSame(['name', 'intro', 'content'], array_column($pm['fields'], 'field'));
        $this->assertSame(hash::field('<p>x</p>', FORMAT_HTML), $pm['fields'][2]['hash']);
        $this->assertFalse($pm['fields'][2]['hasfiles']);
        $this->assertSame('', $mods[$label->cmid]['restrictionlang'] ?? '');
        $this->assertSame('mod_forum', $mods[$forum->cmid]['component']);
        $this->assertSame([], $mods[$forum->cmid]['fields']);
        $this->assertFalse($mods[$hidden->cmid]['visible']);

        $children = $mods[$lesson->cmid]['children'];
        $this->assertSame(['First', 'Second'], array_column($children, 'displayname'));
        $this->assertSame([(int) $p1->id, (int) $p2->id], array_column($children, 'itemid'));
        $this->assertSame('page', $children[0]['itemtype']);
        $this->assertSame(['en', 'ro'], $children[0]['languages']);

        $visibleonly = $this->call('get_course_map', (int) $this->course->id, false);
        $count = 0;
        foreach ($visibleonly['sections'] as $s) {
            $this->assertTrue($s['visible']);
            foreach ($s['modules'] as $m) {
                $this->assertTrue($m['visible']);
                $count++;
            }
        }
        $this->assertSame(4, $count);
    }

    /**
     * Pages whose content carries a known word, for the search tests.
     *
     * @param int $n How many.
     */
    private function many_pages(int $n): void {
        for ($i = 1; $i <= $n; $i++) {
            $this->page(sprintf('<p>row %03d findme here</p>', $i), ['name' => sprintf('Page %03d', $i)]);
        }
    }

    public function test_search_text_plain_needle_paged(): void {
        $this->many_pages(55);
        $this->page('<p>nothing to see</p>');
        $cid = (int) $this->course->id;
        $first = $this->call('search_text', $cid, 'FINDME');
        $this->assertSame(55, $first['total']);
        $this->assertCount(50, $first['hits']);
        $hit = $first['hits'][0];
        $this->assertSame('mod_page', $hit['component']);
        $this->assertSame('cm', $hit['itemtype']);
        $this->assertSame('content', $hit['field']);
        $this->assertSame(strlen('<p>row 001 '), $hit['offset']);
        $this->assertStringContainsString('findme', $hit['excerpt']);
        $this->assertStringContainsString('/mod/page/view.php?id=' . $hit['itemid'], $hit['viewurl']);
        $second = $this->call('search_text', $cid, 'findme', false, null, null, [], 1);
        $this->assertSame(55, $second['total']);
        $this->assertCount(5, $second['hits']);
        $this->assertStringContainsString('row 055', $second['hits'][4]['excerpt']);
        $this->assertSame([], $this->call('search_text', $cid, 'absent-word')['hits']);
        $only = $this->call('search_text', $cid, 'findme', false, null, null, ['section']);
        $this->assertSame(0, $only['total']);
    }

    public function test_search_text_regex_requires_prefilter(): void {
        $page = $this->page('<p>order 12345 and 678</p>');
        $cid = (int) $this->course->id;
        try {
            $this->call('search_text', $cid, '\d{3,}', true);
            $this->fail('expected invalidrequest');
        } catch (content_exception $e) {
            $this->assertSame('invalidrequest', $e->errorcode);
        }
        $out = $this->call('search_text', $cid, '\d{3,}', true, 'order');
        $this->assertSame(2, $out['total']);
        $this->assertSame([strlen('<p>order '), strlen('<p>order 12345 and ')], array_column($out['hits'], 'offset'));
        $this->assertSame((int) $page->cmid, $out['hits'][0]['itemid']);
    }

    public function test_search_text_lang_restricts_to_block(): void {
        $this->page('{mlang en}red apple{mlang}{mlang ro}mar rosu apple{mlang}');
        $cid = (int) $this->course->id;
        $all = $this->call('search_text', $cid, 'apple');
        $this->assertSame(2, $all['total']);
        $ro = $this->call('search_text', $cid, 'apple', false, null, 'ro');
        $this->assertSame(1, $ro['total']);
        $this->assertSame(strlen('{mlang en}red apple{mlang}{mlang ro}mar rosu '), $ro['hits'][0]['offset']);
        $none = $this->call('search_text', $cid, 'apple', false, null, 'da');
        $this->assertSame(0, $none['total']);
    }

    public function test_get_lesson_page_graph(): void {
        global $DB;
        $lesson = $this->getDataGenerator()->create_module('lesson', ['course' => $this->course->id]);
        $lg = $this->getDataGenerator()->get_plugin_generator('mod_lesson');
        $p1 = $lg->create_content($lesson, ['title' => 'Intro']);
        $p2 = $lg->create_question_truefalse($lesson, ['title' => 'Quiz', 'pageid' => $p1->id]);
        $answers = array_values($DB->get_records('lesson_answers', ['pageid' => $p2->id], 'id'));
        $this->assertGreaterThanOrEqual(2, count($answers));
        $DB->set_field('lesson_answers', 'answer', '{mlang en}Yes{mlang}{mlang ro}Da{mlang}', ['id' => $answers[0]->id]);
        $DB->set_field('lesson_answers', 'score', 3, ['id' => $answers[0]->id]);

        $out = $this->call('get_lesson', (int) $lesson->cmid);
        $this->assertSame((int) $lesson->cmid, $out['cmid']);
        $this->assertSame([(int) $p1->id, (int) $p2->id], array_column($out['pages'], 'pageid'));
        [$a, $b] = $out['pages'];
        $this->assertSame(0, $a['prevpageid']);
        $this->assertSame((int) $p2->id, $a['nextpageid']);
        $this->assertSame((int) $p1->id, $b['prevpageid']);
        $this->assertSame(0, $b['nextpageid']);
        $this->assertSame('Intro', $a['title']);
        $this->assertSame((int) $p2->qtype, $b['qtype']);
        $this->assertSame(['en', 'ro'], $b['answers'][0]['languages']);
        $this->assertSame(array_map('intval', array_column($answers, 'id')), array_column($b['answers'], 'answerid'));
        $this->assertSame(3, $b['answers'][0]['score']);
        $this->assertSame((int) $answers[0]->jumpto, $b['answers'][0]['jumpto']);
        $this->assertSame([], $b['answers'][1]['languages']);
    }

    public function test_get_revisions_never_returns_text_and_get_revision_hides_redacted_oldtext(): void {
        $base = [
            'batchid' => 'b0000000-0000-4000-8000-000000000001', 'component' => 'mod_page', 'itemtype' => 'cm',
            'itemid' => 5, 'courseid' => (int) $this->course->id, 'field' => 'content', 'mode' => 'replace', 'lang' => null,
            'oldformat' => FORMAT_HTML, 'newformat' => FORMAT_HTML, 'pointers' => null, 'userid' => 2,
            'timecreated' => time(), 'reason' => 'because',
        ];
        $plain = revision::record((object) ($base + ['oldtext' => 'OLD', 'newtext' => 'NEW', 'oldhash' => sha1('o'),
            'newhash' => sha1('n'), 'redacted' => 0]));
        $red = revision::record((object) (['oldtext' => null, 'newtext' => 'NEW2', 'oldhash' => sha1('o2'),
            'newhash' => sha1('n2'), 'redacted' => 1] + $base));

        $list = $this->call('get_revisions', ['courseid' => (int) $this->course->id, 'itemid' => 5]);
        $this->assertSame(['data'], array_keys($list));
        $this->assertSame([$red, $plain], array_column($list['data'], 'id'));
        $encoded = json_encode($list);
        $this->assertStringNotContainsString('OLD', $encoded);
        $this->assertStringNotContainsString('NEW', $encoded);
        $row = $list['data'][1];
        $this->assertSame(['id', 'batchid', 'component', 'itemtype', 'itemid', 'field', 'mode', 'lang', 'redacted', 'oldhash',
            'newhash', 'userid', 'timecreated', 'reason', 'undoneby'], array_keys($row));
        $this->assertSame(sha1('o'), $row['oldhash']);
        $this->assertSame(0, $row['redacted']);
        $this->assertSame([], $this->call('get_revisions', ['courseid' => (int) $this->course->id, 'itemid' => 5], 1)['data']);

        $one = $this->call('get_revision', $plain);
        $this->assertSame('OLD', $one['oldtext']);
        $this->assertSame('NEW', $one['newtext']);
        $two = $this->call('get_revision', $red);
        $this->assertNull($two['oldtext']);
        $this->assertSame('NEW2', $two['newtext']);
        $this->assertSame(1, $two['redacted']);

        $this->login_student();
        $this->expectException(content_exception::class);
        $this->call('get_revision', $plain);
    }

    public function test_mlang_inspect_pure(): void {
        global $DB;
        $before = $DB->count_records('local_contentapi_revision');
        $text = '{mlang en}One{mlang}tail{mlang ro}broken';
        $out = $this->call('mlang_inspect', $text);
        $this->assertSame(['en'], $out['languages']);
        $this->assertTrue($out['shared']);
        $this->assertSame([['langs' => ['en']]], $out['blocks']);
        $this->assertCount(1, $out['problems']);
        $this->assertSame('unbalanced', $out['problems'][0]['code']);
        $this->assertSame(strlen('{mlang en}One{mlang}tail'), $out['problems'][0]['offset']);
        $this->assertNotSame('', $out['problems'][0]['message']);
        $this->assertSame($out, $this->call('mlang_inspect', $text));
        $this->assertSame($before, $DB->count_records('local_contentapi_revision'));
        $plain = $this->call('mlang_inspect', 'no blocks');
        $this->assertSame([], $plain['languages']);
        $this->assertSame([], $plain['blocks']);
        $this->assertSame([], $plain['problems']);
    }

    /**
     * Whether a key named hash occurs anywhere in a nested array.
     *
     * @param array $data Data.
     * @return bool
     */
    private function has_hash_key(array $data): bool {
        foreach ($data as $key => $value) {
            if ($key === 'hash' || (is_array($value) && $this->has_hash_key($value))) {
                return true;
            }
        }
        return false;
    }

    public function test_mlang_inspect_returns_no_hash_at_any_depth(): void {
        $out = $this->call('mlang_inspect', '{mlang da}Kode: 4711{mlang}{mlang en}Code{mlang}');
        $this->assertCount(2, $out['blocks']);
        $this->assertFalse($this->has_hash_key($out));
    }

    public function test_mlang_inspect_refuses_text_over_the_size_cap(): void {
        set_config('maxtextbytes', 20, 'local_contentapi');
        $this->assertSame([], $this->call('mlang_inspect', 'short')['blocks']);
        try {
            $this->call('mlang_inspect', str_repeat('x', 21));
            $this->fail('expected toolarge');
        } catch (content_exception $e) {
            $this->assertSame('toolarge', $e->errorcode);
            $this->assertStringContainsString('bytes', $e->getMessage());
        }
    }

    public function test_mlang_inspect_with_an_item_needs_the_read_capability_there(): void {
        $page = $this->page('<p>x</p>');
        $out = $this->call('mlang_inspect', '{mlang en}a{mlang}', 'mod_page', 'cm', (int) $page->cmid);
        $this->assertCount(1, $out['blocks']);
        set_coursemodule_visible($page->cmid, 0);
        $this->login_student();
        try {
            $this->call('mlang_inspect', '{mlang en}a{mlang}', 'mod_page', 'cm', (int) $page->cmid);
            $this->fail('expected invalidrequest');
        } catch (content_exception $e) {
            $this->assertSame('invalidrequest', $e->errorcode);
        }
    }

    public function test_get_fields_over_maxbatch_names_limit_and_count(): void {
        $page = $this->page('<p>x</p>');
        set_config('maxbatch', 2, 'local_contentapi');
        $ref = $this->ref('mod_page', 'cm', (int) $page->cmid, 'content');
        $this->assertCount(2, $this->call('get_fields', [$ref, $ref])['data']);
        try {
            $this->call('get_fields', [$ref, $ref, $ref]);
            $this->fail('expected invalidrequest');
        } catch (content_exception $e) {
            $this->assertSame('invalidrequest', $e->errorcode);
            $this->assertStringContainsString('2', $e->getMessage());
            $this->assertStringContainsString('3', $e->getMessage());
        }
    }

    public function test_get_fields_names_the_bad_item(): void {
        $page = $this->page('<p>x</p>');
        $good = $this->ref('mod_page', 'cm', (int) $page->cmid, 'content');
        $bad = [
            'missing' => $this->ref('mod_page', 'cm', 987654, 'content'),
            'wrongtype' => $this->ref('mod_label', 'cm', (int) $page->cmid, 'intro'),
        ];
        foreach ($bad as $why => $ref) {
            try {
                $this->call('get_fields', [$good, $good, $ref]);
                $this->fail("expected invalidrequest ($why)");
            } catch (content_exception $e) {
                $this->assertSame('invalidrequest', $e->errorcode, $why);
                $this->assertStringContainsString('items[2]', $e->getMessage(), $why);
            }
        }
        set_coursemodule_visible($page->cmid, 0);
        $this->login_student();
        try {
            $this->call('get_fields', [$good]);
            $this->fail('expected invalidrequest');
        } catch (content_exception $e) {
            $this->assertSame('invalidrequest', $e->errorcode);
            $this->assertStringContainsString('items[0]', $e->getMessage());
        }
    }

    public function test_missing_and_hidden_items_give_the_same_message_in_both_reads(): void {
        $page = $this->page('<p>x</p>');
        set_coursemodule_visible($page->cmid, 0);
        $this->login_student();
        $messages = [];
        foreach ([(int) $page->cmid, 987654] as $cmid) {
            try {
                $this->call('get_fields', [$this->ref('mod_page', 'cm', $cmid, 'content')]);
                $this->fail('expected invalidrequest');
            } catch (content_exception $e) {
                $this->assertSame('invalidrequest', $e->errorcode);
                $messages[] = $e->getMessage();
            }
            try {
                $this->call('mlang_inspect', 'x', 'mod_page', 'cm', $cmid);
                $this->fail('expected invalidrequest');
            } catch (content_exception $e) {
                $this->assertSame('invalidrequest', $e->errorcode);
                $messages[] = $e->getMessage();
            }
        }
        $this->assertStringContainsString('items[0]', $messages[0]);
        $this->assertCount(1, array_unique($messages));
    }

    public function test_invalid_mask_pattern_refuses_reads_and_search_and_never_echoes_the_pattern(): void {
        $page = $this->page('<p>the secret4711 is here</p>');
        $cid = (int) $this->course->id;
        set_config('maskpatterns', "secret\\d+\n(unclosed-marker", 'local_contentapi');
        $attempts = [
            fn() => $this->call('get_fields', [$this->ref('mod_page', 'cm', (int) $page->cmid, 'content')]),
            fn() => $this->call('search_text', $cid, 'here'),
            fn() => $this->call('get_course_map', $cid),
        ];
        foreach ($attempts as $attempt) {
            try {
                $attempt();
                $this->fail('expected invalidpattern');
            } catch (content_exception $e) {
                $this->assertSame('invalidpattern', $e->errorcode);
                $this->assertStringNotContainsString('unclosed-marker', $e->getMessage());
            }
        }
        $this->assertDebuggingNotCalled();
    }

    public function test_mask_pattern_with_an_escaped_tilde_still_matches(): void {
        set_config('maskpatterns', "a\\~b\nc~d", 'local_contentapi');
        $this->assertSame('x [MASKED] y [MASKED]', \local_contentapi\local\mask::apply('x a~b y c~d'));
    }

    public function test_search_unknown_itemtypes_are_refused(): void {
        $this->page('<p>x</p>');
        try {
            $this->call('search_text', (int) $this->course->id, 'x', false, null, null, ['pagee']);
            $this->fail('expected invalidrequest');
        } catch (content_exception $e) {
            $this->assertSame('invalidrequest', $e->errorcode);
            $this->assertStringContainsString('pagee', $e->getMessage());
        }
    }

    public function test_maskpatterns_applied_to_every_returned_text(): void {
        set_config('maskpatterns', "secret\\d+", 'local_contentapi');
        $page = $this->page('<p>the secret4711 is here</p>');
        $cid = (int) $this->course->id;
        $this->assertSame('x [MASKED] y', \local_contentapi\local\mask::apply('x secret99 y'));

        $row = $this->call('get_fields', [$this->ref('mod_page', 'cm', (int) $page->cmid, 'content')])['data'][0];
        $this->assertSame('<p>the [MASKED] is here</p>', $row['text']);
        $this->assertSame(hash::field('<p>the secret4711 is here</p>', FORMAT_HTML), $row['hash']);

        $hit = $this->call('search_text', $cid, 'here')['hits'][0];
        $this->assertStringContainsString('[MASKED]', $hit['excerpt']);
        $this->assertStringNotContainsString('secret', $hit['excerpt']);

        $rid = revision::record((object) ['batchid' => 'b0000000-0000-4000-8000-000000000009', 'component' => 'mod_page',
            'itemtype' => 'cm', 'itemid' => $page->cmid, 'courseid' => $cid, 'field' => 'content', 'mode' => 'replace',
            'oldtext' => 'was secret1', 'oldformat' => 1, 'newtext' => 'now secret22', 'newformat' => 1,
            'oldhash' => sha1('a'), 'newhash' => sha1('b'), 'redacted' => 0, 'userid' => 2, 'timecreated' => time(),
            'reason' => 'r']);
        $rev = $this->call('get_revision', $rid);
        $this->assertSame('now [MASKED]', $rev['newtext']);
        $this->assertSame('was [MASKED]', $rev['oldtext']);
        $this->assertDebuggingNotCalled();
    }

    public function test_student_cannot_read_hidden_course_fields(): void {
        $page = $this->page('<p>x</p>');
        set_coursemodule_visible($page->cmid, 0);
        $lesson = $this->getDataGenerator()->create_module('lesson', ['course' => $this->course->id]);
        $this->login_student();
        foreach (
            [
            fn() => $this->call('get_fields', [$this->ref('mod_page', 'cm', (int) $page->cmid, 'content')]),
            fn() => $this->call('get_course_map', (int) $this->course->id),
            fn() => $this->call('search_text', (int) $this->course->id, 'x'),
            fn() => $this->call('get_lesson', (int) $lesson->cmid),
            ] as $attempt
        ) {
            try {
                $attempt();
                $this->fail('expected nocapability');
            } catch (content_exception $e) {
                // A get_fields refusal is invalidrequest naming the item; the others are nocapability.
                $this->assertContains($e->errorcode, ['nocapability', 'invalidrequest']);
            }
        }
    }

    public function test_search_cannot_probe_masked_text(): void {
        set_config('maskpatterns', 'secret\\d+', 'local_contentapi');
        $this->page('<p>the code is secret42 here</p>');
        $cid = (int) $this->course->id;
        foreach (['secret4', '42', 'secret'] as $probe) {
            $out = $this->call('search_text', $cid, $probe);
            $this->assertSame(0, $out['total'], $probe);
            $this->assertSame([], $out['hits'], $probe);
        }
        $out = $this->call('search_text', $cid, 'is\\s+secret\\d+', true, 'secret');
        $this->assertSame(0, $out['total']);
        $out = $this->call('search_text', $cid, 'code');
        $this->assertSame(1, $out['total']);
        $this->assertStringContainsString('[MASKED]', $out['hits'][0]['excerpt']);
        $this->assertStringNotContainsString('42', $out['hits'][0]['excerpt']);
        $this->assertSame(strlen('<p>the '), $out['hits'][0]['offset']);
    }

    /**
     * Forbid the read capability on one module only.
     *
     * @param int $cmid Course module id.
     */
    private function prohibit_read(int $cmid): void {
        $role = $this->getDataGenerator()->create_role();
        assign_capability('local/contentapi:read', CAP_PROHIBIT, $role, \context_module::instance($cmid)->id, true);
        role_assign($role, $GLOBALS['USER']->id, \context_module::instance($cmid)->id);
        accesslib_clear_all_caches_for_unit_testing();
    }

    public function test_search_omits_modules_where_read_is_prohibited(): void {
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $open = $this->page('<p>findme open</p>');
        $closed = $this->page('<p>findme closed</p>');
        $this->setUser($teacher);
        $this->prohibit_read((int) $closed->cmid);
        $out = $this->call('search_text', (int) $this->course->id, 'findme');
        $this->assertSame(1, $out['total']);
        $this->assertSame((int) $open->cmid, $out['hits'][0]['itemid']);
    }

    public function test_course_map_omits_modules_where_read_is_prohibited(): void {
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $open = $this->page('<p>a</p>');
        $closed = $this->page('<p>b</p>');
        $this->setUser($teacher);
        $this->prohibit_read((int) $closed->cmid);
        $map = $this->call('get_course_map', (int) $this->course->id);
        $cmids = [];
        foreach ($map['sections'] as $s) {
            $cmids = array_merge($cmids, array_column($s['modules'], 'cmid'));
        }
        $this->assertSame([(int) $open->cmid], $cmids);
    }

    public function test_search_regex_prefilter_cannot_probe_masked_text(): void {
        set_config('maskpatterns', 'secret\\d+', 'local_contentapi');
        $this->page('<p>the code is secret42 here</p>');
        $cid = (int) $this->course->id;
        $out = $this->call('search_text', $cid, '.', true, 'secret4');
        $this->assertSame(0, $out['total']);
        $this->assertSame([], $out['hits']);
        $this->assertGreaterThan(0, $this->call('search_text', $cid, 'c.de', true, 'code')['total']);
    }

    public function test_search_regex_limits(): void {
        $this->page('<p>abc</p>');
        $cid = (int) $this->course->id;
        foreach (['(unclosed', str_repeat('a', 201)] as $bad) {
            try {
                $this->call('search_text', $cid, $bad, true, 'abc');
                $this->fail('expected invalidrequest');
            } catch (content_exception $e) {
                $this->assertSame('invalidrequest', $e->errorcode);
            }
        }
        $this->assertSame(0, $this->call('search_text', $cid, str_repeat('a', 200), true, 'abc')['total']);
    }

    public function test_search_ignores_resolvers_without_a_table_map(): void {
        $this->page('<p>findme</p>');
        registry::register('mod_fake', 'cm', new \local_contentapi\local\resolver\fake_resolver());
        $this->assertSame(1, $this->call('search_text', (int) $this->course->id, 'findme')['total']);
    }

    public function test_names_titles_filenames_and_reasons_are_masked(): void {
        global $DB;
        set_config('maskpatterns', 'secret\\d+', 'local_contentapi');
        $page = $this->page('<p>x</p>', ['name' => 'Room secret11']);
        [$draftid, $link] = $this->draft_with_file('secret22.txt');
        $this->door('mod_page', 'cm', (int) $page->cmid, 'content', $link, $draftid);
        $row = $this->call('get_fields', [$this->ref('mod_page', 'cm', (int) $page->cmid, 'content')])['data'][0];
        $this->assertSame('[MASKED].txt', $row['files'][0]['filename']);
        $this->assertSame('Room [MASKED]', $row['displayname']);
        $map = $this->call('get_course_map', (int) $this->course->id);
        $this->assertStringNotContainsString('secret', json_encode($map));
        $lesson = $this->getDataGenerator()->create_module('lesson', ['course' => $this->course->id]);
        $this->getDataGenerator()->get_plugin_generator('mod_lesson')->create_content($lesson, ['title' => 'Pg secret33']);
        $this->assertStringNotContainsString('secret', json_encode($this->call('get_lesson', (int) $lesson->cmid)));
        $this->assertStringNotContainsString('secret', json_encode($this->call('get_course_map', (int) $this->course->id)));
        $rid = revision::record((object) ['batchid' => 'b0000000-0000-4000-8000-000000000008', 'component' => 'mod_page',
            'itemtype' => 'cm', 'itemid' => $page->cmid, 'courseid' => (int) $this->course->id, 'field' => 'content',
            'mode' => 'replace', 'oldtext' => 'a', 'oldformat' => 1, 'newtext' => 'b', 'newformat' => 1,
            'oldhash' => sha1('a'), 'newhash' => sha1('b'), 'redacted' => 0, 'userid' => 2, 'timecreated' => time(),
            'reason' => 'because secret44']);
        $this->assertSame('because [MASKED]', $this->call('get_revision', $rid)['reason']);
        $this->assertStringNotContainsString('secret', json_encode($this->call('get_revisions', ['itemid' => (int) $page->cmid])));
    }
}
