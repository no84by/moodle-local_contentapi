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

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_contentapi\local\search;

/**
 * Search the text of one course.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class search_text extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'needle' => new external_value(PARAM_RAW, 'Text to find, or a regular expression when regex is true'),
            'regex' => new external_value(PARAM_BOOL, 'Treat the needle as a regular expression', VALUE_DEFAULT, false),
            'prefilter' => new external_value(
                PARAM_RAW,
                'Plain substring used to narrow the search; required with regex',
                VALUE_DEFAULT,
                null,
                NULL_ALLOWED
            ),
            'lang' => new external_value(
                PARAM_RAW,
                'Match only inside blocks of this language',
                VALUE_DEFAULT,
                null,
                NULL_ALLOWED
            ),
            'itemtypes' => new external_multiple_structure(
                new external_value(PARAM_ALPHANUMEXT, 'Item type'),
                'Only these item types',
                VALUE_DEFAULT,
                []
            ),
            'page' => new external_value(PARAM_INT, 'Zero-based page of 50 hits', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Search.
     *
     * @param int $courseid Course.
     * @param string $needle Needle.
     * @param bool $regex Regular expression.
     * @param string|null $prefilter Prefilter substring.
     * @param string|null $lang Language.
     * @param array $itemtypes Item types.
     * @param int $page Page.
     * @return array
     */
    public static function execute(
        int $courseid,
        string $needle,
        bool $regex = false,
        ?string $prefilter = null,
        ?string $lang = null,
        array $itemtypes = [],
        int $page = 0
    ): array {
        $p = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid, 'needle' => $needle, 'regex' => $regex, 'prefilter' => $prefilter, 'lang' => $lang,
            'itemtypes' => $itemtypes, 'page' => $page,
        ]);
        access::require_read(\context_course::instance($p['courseid']));
        return search::run(
            $p['courseid'],
            $p['needle'],
            (bool) $p['regex'],
            $p['prefilter'],
            $p['lang'],
            $p['itemtypes'],
            max(0, $p['page'])
        );
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'total' => new external_value(PARAM_INT, 'Hits found, at most 500'),
            'hits' => new external_multiple_structure(new external_single_structure([
                'component' => new external_value(PARAM_ALPHANUMEXT, 'Component'),
                'itemtype' => new external_value(PARAM_ALPHANUMEXT, 'Item type'),
                'itemid' => new external_value(PARAM_INT, 'Item id'),
                'field' => new external_value(PARAM_ALPHANUMEXT, 'Field'),
                'offset' => new external_value(PARAM_INT, 'Byte offset in the field'),
                'excerpt' => new external_value(PARAM_RAW, 'Text around the match (site content, masked)'),
                'viewurl' => new external_value(PARAM_RAW, 'Link to the item in Moodle'),
            ])),
        ]);
    }
}
