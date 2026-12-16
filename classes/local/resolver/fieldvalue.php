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

namespace local_contentapi\local\resolver;

/**
 * A text field value with its format.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class fieldvalue {
    /**
     * Constructor.
     *
     * @param string $text Text.
     * @param int $format Moodle text format.
     */
    public function __construct(
        /** @var string Text. */
        public string $text,
        /** @var int Format. */
        public int $format
    ) {
    }

    /**
     * Hash of this value: keyed hash of format NUL text.
     *
     * @return string
     */
    public function hash(): string {
        return \local_contentapi\local\hash::field($this->text, $this->format);
    }
}
