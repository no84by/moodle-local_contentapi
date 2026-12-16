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
 * Hashing rules shared by the write door and its callers.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hash {
    /**
     * Hash of a whole field: HMAC-SHA1 over format NUL text, keyed per site.
     *
     * @param string $text Text.
     * @param int $format Text format.
     * @return string 40 lower-case hex characters.
     */
    public static function field(string $text, int $format): string {
        return hash_hmac('sha1', $format . "\0" . $text, self::key());
    }

    /**
     * Hash of one language block: HMAC-SHA1 over the block text, keyed per site.
     *
     * @param string $blocktext Block text.
     * @return string 40 lower-case hex characters.
     */
    public static function block(string $blocktext): string {
        return hash_hmac('sha1', $blocktext, self::key());
    }

    /**
     * The per-site secret. Install and upgrade set it; the lazy fallback below is for test sites and is
     * last-writer-wins (a concurrent first caller's tokens go stale and the client re-reads). Never leaves the server.
     *
     * @return string
     */
    private static function key(): string {
        $key = get_config('local_contentapi', 'hashkey');
        if (is_string($key) && $key !== '') {
            return $key;
        }
        // Fallback only: generate, store, re-read. Not race-free; see the docblock.
        set_config('hashkey', random_string(64), 'local_contentapi');
        return (string) get_config('local_contentapi', 'hashkey');
    }
}
