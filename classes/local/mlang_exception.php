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
 * Raised when a {mlang} field cannot be parsed or written safely.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mlang_exception extends \moodle_exception {
    /**
     * Constructor.
     *
     * @param string $code Problem code: unbalanced, nested, emptyother or nomlangblocks.
     * @param int $offset Byte offset of the problem in the field text.
     */
    public function __construct(string $code, int $offset = 0) {
        parent::__construct(
            'mlang_' . $code,
            'local_contentapi',
            '',
            (object) ['offset' => $offset]
        );
        // The message is built from the mlang_ string; expose the bare problem code.
        $this->errorcode = $code;
    }
}
