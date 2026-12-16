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
 * The batch limit shared by reads and writes.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class limits {
    /** @var int Default items per call. */
    public const DEFAULT_MAXBATCH = 50;
    /** @var int Hard ceiling of the setting. */
    public const CEILING_MAXBATCH = 200;

    /**
     * Items one get_fields or update_fields call may carry (setting maxbatch: default 50, at most 200).
     *
     * @return int
     */
    public static function maxbatch(): int {
        $value = (int) get_config('local_contentapi', 'maxbatch');
        // Unset or unusable (below 1) falls back to the default.
        return $value < 1 ? self::DEFAULT_MAXBATCH : min(self::CEILING_MAXBATCH, $value);
    }

    /**
     * Refuse a call that carries too many items; the message names the limit and the count sent.
     *
     * @param int $count Items sent.
     * @throws content_exception With code invalidrequest.
     */
    public static function assert_batch(int $count): void {
        $max = self::maxbatch();
        if ($count > $max) {
            throw new content_exception('invalidrequest', [
                'what' => get_string('batchtoolarge', 'local_contentapi', (object) ['max' => $max, 'count' => $count]),
            ]);
        }
    }
}
