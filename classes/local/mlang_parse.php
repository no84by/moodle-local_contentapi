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
 * Result of parsing a {mlang} field.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mlang_parse {
    /**
     * Constructor.
     *
     * @param mlang_span[] $spans
     * @param array $problems
     */
    public function __construct(
        /** @var mlang_span[] spans in order */
        public readonly array $spans,
        /** @var array problems with code, offset, message */
        public readonly array $problems
    ) {
    }

    /**
     * Sorted language codes present in blocks.
     *
     * @return string[]
     */
    public function languages(): array {
        $all = [];
        foreach ($this->spans as $s) {
            if ($s->kind === 'block') {
                $all = array_merge($all, $s->langs);
            }
        }
        $all = array_values(array_unique($all));
        sort($all);
        return $all;
    }

    /**
     * Whether any text lies outside blocks.
     *
     * @return bool
     */
    public function has_shared(): bool {
        foreach ($this->spans as $s) {
            if ($s->kind === 'shared' && $s->text !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * Index of the first block carrying a language.
     *
     * @param string $lang
     * @return int|null
     */
    private function find(string $lang): ?int {
        $lang = strtolower($lang);
        foreach ($this->spans as $i => $s) {
            if ($s->kind === 'block' && in_array($lang, $s->langs, true)) {
                return $i;
            }
        }
        return null;
    }

    /**
     * Text of the block for a language.
     *
     * @param string $lang
     * @return string|null
     */
    public function block_text(string $lang): ?string {
        $i = $this->find($lang);
        return $i === null ? null : $this->spans[$i]->text;
    }

    /**
     * Keyed hash of the block text for a language.
     *
     * @param string $lang
     * @return string|null
     */
    public function block_hash(string $lang): ?string {
        $t = $this->block_text($lang);
        return $t === null ? null : hash::block($t);
    }

    /**
     * The original text, byte for byte.
     *
     * @return string
     */
    public function render(): string {
        return implode('', array_map(fn($s) => $s->render(), $this->spans));
    }

    /**
     * Rebuild the text with one language block replaced, appended or created.
     *
     * @param string $lang
     * @param string $newtext
     * @param bool $createother Wrap block-less text in an other block.
     * @return string
     * @throws mlang_exception
     */
    public function with_block(string $lang, string $newtext, bool $createother = false): string {
        if ($this->problems) {
            throw new mlang_exception($this->problems[0]['code'], $this->problems[0]['offset']);
        }
        if (preg_match(mlang::TAG, $newtext, $nm, PREG_OFFSET_CAPTURE)) {
            throw new mlang_exception('nested', $nm[0][1]);
        }
        $lang = strtolower($lang);
        $last = null;
        foreach ($this->spans as $i => $s) {
            if ($s->kind === 'block') {
                $last = $i;
            }
        }
        if ($last === null) {
            if (!$createother) {
                throw new mlang_exception('nomlangblocks', 0);
            }
            $old = $this->render();
            // An empty field has nothing to keep: an empty other block would be a parser problem.
            $wrapped = ($lang === 'other' || trim($old) === '') ? '' : '{mlang other}' . $old . '{mlang}';
            return $wrapped . '{mlang ' . $lang . '}' . $newtext . '{mlang}';
        }
        $target = $this->find($lang);
        $out = '';
        foreach ($this->spans as $i => $s) {
            if ($i === $target) {
                if (count($s->langs) === 1) {
                    $out .= $s->opener . $newtext . $s->closer;
                } else {
                    // Shared by several languages: keep the others on the old text.
                    $rest = implode(',', array_diff($s->langs, [$lang]));
                    $out .= '{mlang ' . $rest . '}' . $s->text . $s->closer;
                    $out .= '{mlang ' . $lang . '}' . $newtext . '{mlang}';
                }
            } else {
                $out .= $s->render();
            }
            if ($target === null && $i === $last) {
                $out .= '{mlang ' . $lang . '}' . $newtext . '{mlang}';
            }
        }
        return $out;
    }
}
