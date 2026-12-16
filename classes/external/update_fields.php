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
use local_contentapi\local\limits;
use local_contentapi\local\result_format;
use local_contentapi\local\revision;
use local_contentapi\local\write_request;
use local_contentapi\local\writer;

/**
 * Write one or more fields in one call.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_fields extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        $n = NULL_ALLOWED;
        return new external_function_parameters([
            'items' => new external_multiple_structure(new external_single_structure([
                'component' => new external_value(PARAM_ALPHANUMEXT, 'Component, for example mod_page'),
                'itemtype' => new external_value(PARAM_ALPHANUMEXT, 'Item type, for example cm'),
                'itemid' => new external_value(PARAM_INT, 'Item id'),
                'field' => new external_value(PARAM_ALPHANUMEXT, 'Field name'),
                'mode' => new external_value(PARAM_ALPHA, 'replace, lang or redact', VALUE_DEFAULT, 'replace'),
                'text' => new external_value(PARAM_RAW, 'New text', VALUE_DEFAULT, null, $n),
                'format' => new external_value(PARAM_INT, 'New text format', VALUE_DEFAULT, null, $n),
                'lang' => new external_value(PARAM_ALPHANUMEXT, 'Language code (lang mode)', VALUE_DEFAULT, null, $n),
                'createother' => new external_value(PARAM_BOOL, 'Keep existing text as the other block', VALUE_DEFAULT, false),
                'redaction' => new external_value(PARAM_TEXT, 'Named redaction (redact mode)', VALUE_DEFAULT, null, $n),
                'draftitemid' => new external_value(PARAM_INT, 'Draft area with files', VALUE_DEFAULT, null, $n),
                'expectedhash' => new external_value(PARAM_ALPHANUM, 'Hash of what you read', VALUE_DEFAULT, null, $n),
                'force' => new external_value(PARAM_BOOL, 'Allow broken mlang markup', VALUE_DEFAULT, false),
                'reason' => new external_value(PARAM_TEXT, 'Why the change is made'),
            ])),
            'dryrun' => new external_value(PARAM_BOOL, 'Validate only', VALUE_DEFAULT, false),
            'stoponerror' => new external_value(PARAM_BOOL, 'Skip the rest after a failure', VALUE_DEFAULT, true),
        ]);
    }

    /**
     * Write the fields.
     *
     * @param array $items Items.
     * @param bool $dryrun Validate only.
     * @param bool $stoponerror Skip the rest after a failure.
     * @return array
     */
    public static function execute(array $items, bool $dryrun = false, bool $stoponerror = true): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            [
                'items' => $items,
                'dryrun' => $dryrun,
                'stoponerror' => $stoponerror,
            ]
        );
        self::validate_context(\context_system::instance());
        limits::assert_batch(count($params['items']));
        $batchid = writer::new_batchid();
        // Remembered even when nothing is recorded, so undo_last never reaches back to an earlier call.
        revision::note_batch($batchid);
        $writer = new writer($batchid, $params['dryrun']);
        $results = [];
        $failed = false;
        foreach ($params['items'] as $index => $i) {
            if ($failed) {
                $res = result_format::plain('skipped', get_string('notattempted', 'local_contentapi'));
            } else {
                $r = new write_request();
                foreach ($i as $k => $v) {
                    $r->$k = $v;
                }
                $res = $writer->write($r);
            }
            $results[] = result_format::to_array($res, $index);
            if ($params['stoponerror'] && !in_array($res->status, ['ok', 'skipped'], true)) {
                $failed = true;
            }
        }
        return ['batchid' => $batchid, 'results' => $results];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'batchid' => new external_value(PARAM_ALPHANUMEXT, 'Batch id; use it to undo the whole call'),
            'results' => new external_multiple_structure(result_format::structure()),
        ]);
    }
}
