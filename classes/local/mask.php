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
 * Masks site-configured patterns (secrets, keys) in text the API returns.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mask {
    /** @var string Replacement for every match. */
    public const MASKED = '[MASKED]';

    /** @var string[] Keys of a result array that carry site content and are masked. */
    private const KEYS = ['text', 'excerpt', 'oldtext', 'newtext', 'displayname', 'name', 'title', 'coursename', 'filename',
        'reason'];

    /** @var string|null Setting value the cache was compiled from. */
    private static ?string $source = null;
    /** @var string[] Compiled patterns. */
    private static array $compiled = [];

    /**
     * The delimited regular expression of one setting line.
     *
     * @param string $line One line of the maskpatterns setting.
     * @return string
     */
    public static function compile_line(string $line): string {
        // Escape every tilde that is not already escaped.
        return '~' . preg_replace('/(?<!\\\\)((?:\\\\\\\\)*)~/', '$1\\~', trim($line)) . '~u';
    }

    /**
     * Number of the first line of a maskpatterns value that does not compile.
     *
     * @param string $raw Setting value.
     * @return int|null Line number (from 1), or null when every line compiles.
     */
    public static function first_invalid_line(string $raw): ?int {
        foreach (preg_split('/\R/', $raw) as $n => $line) {
            if (trim($line) !== '' && @preg_match(self::compile_line($line), '') === false) {
                return $n + 1;
            }
        }
        return null;
    }

    /**
     * Refuse to go on when the maskpatterns setting is broken (fail closed).
     *
     * @throws content_exception With code invalidpattern; the message never carries the pattern.
     */
    public static function assert_valid(): void {
        self::patterns();
    }

    /**
     * Compiled patterns of the maskpatterns setting, cached for the request.
     *
     * @return string[]
     * @throws content_exception With code invalidpattern when a line does not compile.
     */
    private static function patterns(): array {
        $raw = (string) get_config('local_contentapi', 'maskpatterns');
        if (self::$source === $raw) {
            return self::$compiled;
        }
        if (self::first_invalid_line($raw) !== null) {
            self::$source = null;
            throw new content_exception('invalidpattern');
        }
        $compiled = [];
        foreach (preg_split('/\R/', $raw) as $line) {
            if (trim($line) !== '') {
                $compiled[] = self::compile_line($line);
            }
        }
        self::$source = $raw;
        self::$compiled = $compiled;
        return $compiled;
    }

    /**
     * Mask every content-bearing string in a result array, at any depth. The one door for read results.
     *
     * @param array $data Result array.
     * @return array
     */
    public static function apply_keys(array $data): array {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::apply_keys($value);
            } else if (is_string($value) && in_array($key, self::KEYS, true)) {
                $data[$key] = self::apply($value);
            }
        }
        return $data;
    }

    /**
     * Replace every match of every mask pattern with [MASKED].
     *
     * @param string $text Text.
     * @return string
     */
    public static function apply(string $text): string {
        foreach (self::patterns() as $regex) {
            $out = preg_replace($regex, self::MASKED, $text);
            if ($out === null) {
                return self::MASKED;
            }
            $text = $out;
        }
        return $text;
    }
}
