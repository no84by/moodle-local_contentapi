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
 * One piece of a {mlang} field: shared text or a language block.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mlang_span {
    /**
     * Constructor.
     *
     * @param string $kind 'shared' or 'block'.
     * @param string[] $langs Lowercased language codes (empty for shared).
     * @param string $text Inner text of the block, or the shared text.
     * @param int $start Byte offset where the span starts (including its opener).
     * @param int $end Byte offset just after the span (including its closer).
     * @param string $opener Original opener tag bytes (blocks only).
     * @param string $closer Original closer tag bytes (blocks only).
     */
    public function __construct(
        /** @var string 'shared' or 'block' */
        public readonly string $kind,
        /** @var string[] language codes */
        public readonly array $langs,
        /** @var string inner text */
        public readonly string $text,
        /** @var int start offset */
        public readonly int $start,
        /** @var int end offset */
        public readonly int $end,
        /** @var string original opener */
        public readonly string $opener = '',
        /** @var string original closer */
        public readonly string $closer = ''
    ) {
    }

    /**
     * The exact bytes of this span.
     *
     * @return string
     */
    public function render(): string {
        return $this->opener . $this->text . $this->closer;
    }
}
