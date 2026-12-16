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
use local_contentapi\local\mask;
use local_contentapi\local\revision;

/**
 * List revisions, without their text.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_revisions extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'filter' => new external_single_structure([
                'component' => new external_value(PARAM_ALPHANUMEXT, 'Component', VALUE_OPTIONAL),
                'itemtype' => new external_value(PARAM_ALPHANUMEXT, 'Item type', VALUE_OPTIONAL),
                'itemid' => new external_value(PARAM_INT, 'Item id', VALUE_OPTIONAL),
                'batchid' => new external_value(PARAM_ALPHANUMEXT, 'Batch id', VALUE_OPTIONAL),
                'courseid' => new external_value(PARAM_INT, 'Course id', VALUE_OPTIONAL),
            ], 'Filter', VALUE_DEFAULT, []),
            'page' => new external_value(PARAM_INT, 'Zero-based page of 100 rows', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Context in which a revision is viewed.
     *
     * @param int $courseid Course id of the revision or filter, 0 for none.
     * @return \context
     */
    public static function context_for(int $courseid): \context {
        $context = $courseid ? \context_course::instance($courseid, IGNORE_MISSING) : false;
        return $context ?: \context_system::instance();
    }

    /**
     * Revision metadata of a row.
     *
     * @param \stdClass $r Revision row.
     * @return array
     */
    public static function meta(\stdClass $r): array {
        return [
            'id' => (int) $r->id,
            'batchid' => (string) $r->batchid,
            'component' => (string) $r->component,
            'itemtype' => (string) $r->itemtype,
            'itemid' => (int) $r->itemid,
            'field' => (string) $r->field,
            'mode' => (string) $r->mode,
            'lang' => $r->lang === null ? null : (string) $r->lang,
            'redacted' => (int) $r->redacted,
            'oldhash' => (string) $r->oldhash,
            'newhash' => (string) $r->newhash,
            'userid' => (int) $r->userid,
            'timecreated' => (int) $r->timecreated,
            'reason' => (string) $r->reason,
            'undoneby' => $r->undoneby === null ? null : (int) $r->undoneby,
        ];
    }

    /**
     * Structure of revision metadata.
     *
     * @return array
     */
    public static function meta_structure(): array {
        return [
            'id' => new external_value(PARAM_INT, 'Revision id'),
            'batchid' => new external_value(PARAM_ALPHANUMEXT, 'Batch id'),
            'component' => new external_value(PARAM_ALPHANUMEXT, 'Component'),
            'itemtype' => new external_value(PARAM_ALPHANUMEXT, 'Item type'),
            'itemid' => new external_value(PARAM_INT, 'Item id'),
            'field' => new external_value(PARAM_ALPHANUMEXT, 'Field'),
            'mode' => new external_value(PARAM_ALPHANUMEXT, 'Write mode'),
            'lang' => new external_value(
                PARAM_RAW,
                'Language, when a language block was written',
                VALUE_DEFAULT,
                null,
                NULL_ALLOWED
            ),
            'redacted' => new external_value(PARAM_INT, '1 when the old text was redacted'),
            'oldhash' => new external_value(PARAM_ALPHANUMEXT, 'Hash before'),
            'newhash' => new external_value(PARAM_ALPHANUMEXT, 'Hash after'),
            'userid' => new external_value(PARAM_INT, 'User who wrote'),
            'timecreated' => new external_value(PARAM_INT, 'When'),
            'reason' => new external_value(PARAM_RAW, 'Reason given'),
            'undoneby' => new external_value(PARAM_INT, 'Revision that undid this one', VALUE_DEFAULT, null, NULL_ALLOWED),
        ];
    }

    /**
     * List revisions.
     *
     * @param array $filter Filter.
     * @param int $page Page.
     * @return array
     */
    public static function execute(array $filter = [], int $page = 0): array {
        $p = self::validate_parameters(self::execute_parameters(), ['filter' => $filter, 'page' => $page]);
        access::require(self::context_for((int) ($p['filter']['courseid'] ?? 0)), 'local/contentapi:viewrevisions');
        $rows = array_map([self::class, 'meta'], array_values(revision::query($p['filter'], max(0, $p['page']))));
        return mask::apply_keys(['data' => $rows]);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'data' => new external_multiple_structure(new external_single_structure(self::meta_structure())),
        ]);
    }
}
