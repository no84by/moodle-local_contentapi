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
 * Tests for the {mlang} parser.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\local\mlang::class)]
final class mlang_test extends \advanced_testcase {
    /**
     * Shared text and blocks are split in order.
     */
    public function test_parse_shared_and_blocks(): void {
        $p = mlang::parse('A{mlang da}B{mlang}{mlang other}C{mlang}D');
        $this->assertSame([], $p->problems);
        $kinds = array_map(fn($s) => $s->kind, $p->spans);
        $this->assertSame(['shared', 'block', 'block', 'shared'], $kinds);
        $this->assertSame(['da', 'other'], $p->languages());
        $this->assertTrue($p->has_shared());
    }

    /**
     * A comma list gives one block with several languages.
     */
    public function test_language_list_syntax(): void {
        $p = mlang::parse('{mlang en,es}x{mlang}');
        $this->assertCount(1, $p->spans);
        $this->assertSame(['en', 'es'], $p->spans[0]->langs);
        $this->assertFalse($p->has_shared());
    }

    /**
     * Render returns the input bytes unchanged.
     */
    public function test_render_is_byte_identical(): void {
        $fixtures = [
            "A  {MLANG Da}B \r\n{Mlang}\r\n{mlang OTHER}C {mlang}  ",
            "{mlang da}x",
            "x{mlang}y",
            "{mlang da}{mlang de}x{mlang}",
            "A{mlang da}x",
            "{mlang da}a{mlang}B{mlang}C",
            "{mlang}tail",
            "A{mlang}B{mlang da}x",
            'plain',
            '',
        ];
        foreach ($fixtures as $f) {
            $this->assertSame($f, mlang::parse($f)->render());
        }
    }

    /**
     * Replacing a block leaves every other byte alone.
     */
    public function test_with_block_replaces_only_that_block(): void {
        $in = "A\r\n{MLANG da}old {mlang}{mlang other}C{mlang} D";
        $out = mlang::parse($in)->with_block('da', 'new');
        $this->assertSame("A\r\n{MLANG da}new{mlang}{mlang other}C{mlang} D", $out);
    }

    /**
     * A missing language is appended after the last block.
     */
    public function test_with_block_appends_missing_language(): void {
        $out = mlang::parse('A{mlang da}B{mlang}T')->with_block('de', 'N');
        $this->assertSame('A{mlang da}B{mlang}{mlang de}N{mlang}T', $out);
    }

    /**
     * Block-less text needs createother.
     */
    public function test_with_block_on_blockless_text_needs_createother(): void {
        $p = mlang::parse('old');
        try {
            $p->with_block('de', 'new');
            $this->fail('expected exception');
        } catch (mlang_exception $e) {
            $this->assertSame('nomlangblocks', $e->errorcode);
        }
        $this->assertSame('{mlang other}old{mlang}{mlang de}new{mlang}', $p->with_block('de', 'new', true));
    }

    /**
     * Unclosed block carries its byte offset.
     */
    public function test_unbalanced_reported_with_offset(): void {
        $p = mlang::parse('{mlang da}x');
        $this->assertSame('unbalanced', $p->problems[0]['code']);
        $this->assertSame(0, $p->problems[0]['offset']);
        $p = mlang::parse('ab{mlang}');
        $this->assertSame('unbalanced', $p->problems[0]['code']);
        $this->assertSame(2, $p->problems[0]['offset']);
    }

    /**
     * Nested openers are reported at the inner opener.
     */
    public function test_nested_reported(): void {
        $p = mlang::parse('{mlang da}{mlang de}x{mlang}');
        $this->assertSame('nested', $p->problems[0]['code']);
        $this->assertSame(10, $p->problems[0]['offset']);
    }

    /**
     * A dirty parse refuses to write.
     */
    public function test_with_block_refuses_dirty_parse(): void {
        $p = mlang::parse('{mlang da}x');
        try {
            $p->with_block('da', 'y');
            $this->fail('expected exception');
        } catch (mlang_exception $e) {
            $this->assertSame('unbalanced', $e->errorcode);
            $this->assertSame(0, $e->a->offset);
        }
    }

    /**
     * Markup context does not matter.
     */
    public function test_blocks_inside_code_are_still_blocks(): void {
        $p = mlang::parse('<pre>{mlang da}x{mlang}</pre>');
        $blocks = array_filter($p->spans, fn($s) => $s->kind === 'block');
        $this->assertCount(1, $blocks);
    }

    /**
     * Hash is the keyed block hash of the block text.
     */
    public function test_block_hash_is_keyed_hash_of_block_text(): void {
        $this->resetAfterTest();
        $p = mlang::parse('{mlang da}hello{mlang}');
        $this->assertSame(hash::block('hello'), $p->block_hash('da'));
        $this->assertSame('hello', $p->block_text('da'));
        $this->assertNull($p->block_hash('de'));
        $this->assertNull($p->block_text('de'));
    }

    /**
     * Dirty input with prefix text renders without duplication.
     */
    public function test_dirty_render_with_prefix(): void {
        $p = mlang::parse('A{mlang da}x');
        $this->assertSame('A{mlang da}x', $p->render());
        $this->assertSame(0, $p->spans[0]->start);
        $this->assertSame(1, $p->spans[0]->end);
        $this->assertSame(1, $p->spans[1]->start);
        $p = mlang::parse('{mlang da}a{mlang}B{mlang}C');
        $this->assertSame('unbalanced', $p->problems[0]['code']);
        $this->assertSame(19, $p->problems[0]['offset']);
        $this->assertSame('{mlang da}a{mlang}B{mlang}C', $p->render());
    }

    /**
     * An empty other block is a problem.
     */
    public function test_emptyother_reported(): void {
        $p = mlang::parse('x{mlang other}{mlang}');
        $this->assertSame('emptyother', $p->problems[0]['code']);
        $this->assertSame(1, $p->problems[0]['offset']);
        $this->assertSame('x{mlang other}{mlang}', $p->render());
    }

    /**
     * Replacing one language of a shared block splits it.
     */
    public function test_multilanguage_split(): void {
        $out = mlang::parse('{mlang da,de}X{mlang}!')->with_block('de', 'Y');
        $this->assertSame('{mlang da}X{mlang}{mlang de}Y{mlang}!', $out);
        $out = mlang::parse('{mlang da,da}X{mlang}')->with_block('da', 'Y');
        $this->assertSame('{mlang da,da}Y{mlang}', $out);
    }

    /**
     * With duplicate blocks for one language the first is replaced.
     */
    public function test_duplicate_blocks_first_replaced(): void {
        $p = mlang::parse('{mlang da}1{mlang}{mlang da}2{mlang}');
        $this->assertSame('1', $p->block_text('da'));
        $this->assertSame('{mlang da}N{mlang}{mlang da}2{mlang}', $p->with_block('da', 'N'));
    }

    /**
     * Offsets are bytes and multibyte text is never split.
     */
    public function test_utf8_offsets_are_bytes(): void {
        $in = "\u{e9}\u{e9}{mlang da}\u{e6}\u{f8}{mlang}\u{e5}{mlang}";
        $p = mlang::parse($in);
        $this->assertSame($in, $p->render());
        $this->assertSame('unbalanced', $p->problems[0]['code']);
        $this->assertSame(strlen("\u{e9}\u{e9}{mlang da}\u{e6}\u{f8}{mlang}\u{e5}"), $p->problems[0]['offset']);
        $q = mlang::parse("\u{e9}{mlang da}\u{e6}{mlang}");
        $this->assertSame("\u{e9}{mlang da}\u{f8}{mlang}", $q->with_block('da', "\u{f8}"));
    }

    /**
     * New text holding mlang tags is refused.
     */
    public function test_newtext_with_tags_refused(): void {
        try {
            mlang::parse('{mlang da}x{mlang}')->with_block('da', 'a{mlang de}b');
            $this->fail('expected exception');
        } catch (mlang_exception $e) {
            $this->assertSame('nested', $e->errorcode);
        }
    }
}
