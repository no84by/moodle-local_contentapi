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
 * Parser and writer for {mlang} multi-language markup.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mlang {
    /** @var string Tag tokenizer. */
    public const TAG = '/\{mlang(?:\s+([a-z0-9_,\-]+))?\}/i';

    /**
     * Parse a field value.
     *
     * @param string $text
     * @return mlang_parse
     */
    public static function parse(string $text): mlang_parse {
        preg_match_all(self::TAG, $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $spans = [];
        $problems = [];
        $shared = 0;       // Start of the pending shared text.
        $open = null;      // Current open block: [offset, raw opener, langs].
        foreach ($m as $tag) {
            [$raw, $off] = $tag[0];
            $langs = isset($tag[1]) && $tag[1][0] !== '' ? $tag[1][0] : null;
            if ($langs !== null) {
                if ($open !== null) {
                    $problems[] = self::problem('nested', $off);
                    continue;
                }
                if ($off > $shared) {
                    $spans[] = new mlang_span('shared', [], substr($text, $shared, $off - $shared), $shared, $off);
                }
                $shared = $off;
                $open = [$off, $raw, array_values(array_unique(array_filter(explode(',', strtolower($langs)), 'strlen')))];
                continue;
            }
            // Closer.
            if ($open === null) {
                $problems[] = self::problem('unbalanced', $off);
                continue;
            }
            $end = $off + strlen($raw);
            $inner = substr($text, $open[0] + strlen($open[1]), $off - $open[0] - strlen($open[1]));
            if ($inner === '' && $open[2] === ['other']) {
                $problems[] = self::problem('emptyother', $open[0]);
            }
            $spans[] = new mlang_span('block', $open[2], $inner, $open[0], $end, $open[1], $raw);
            $open = null;
            $shared = $end;
        }
        if ($open !== null) {
            $problems[] = self::problem('unbalanced', $open[0]);
        }
        // An unclosed block stays plain shared text so that render is exact.
        if ($shared < strlen($text)) {
            $spans[] = new mlang_span('shared', [], substr($text, $shared), $shared, strlen($text));
        }
        usort($problems, fn($a, $b) => $a['offset'] <=> $b['offset']);
        return new mlang_parse($spans, $problems);
    }

    /**
     * Build a problem record.
     *
     * @param string $code
     * @param int $offset
     * @return array
     */
    private static function problem(string $code, int $offset): array {
        return [
            'code' => $code,
            'offset' => $offset,
            'message' => get_string('mlang_' . $code, 'local_contentapi', (object) ['offset' => $offset]),
        ];
    }
}
