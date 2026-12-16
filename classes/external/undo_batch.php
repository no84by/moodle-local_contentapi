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
use local_contentapi\local\result_format;
use local_contentapi\local\revision;
use local_contentapi\local\undo;
use local_contentapi\local\writer;

/**
 * Undo every change of a batch.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class undo_batch extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'batchid' => new external_value(PARAM_ALPHANUMEXT, 'Batch to undo'),
            'reason' => new external_value(PARAM_TEXT, 'Why'),
        ]);
    }

    /**
     * Undo a batch.
     *
     * @param string $batchid Batch id.
     * @param string $reason Why.
     * @return array
     */
    public static function execute(string $batchid, string $reason): array {
        $params = self::validate_parameters(self::execute_parameters(), ['batchid' => $batchid, 'reason' => $reason]);
        self::validate_context(\context_system::instance());
        return self::run($params['batchid'], $params['reason']);
    }

    /**
     * Undo and shape the outcome (shared with undo_last).
     *
     * @param string $batchid Batch to undo.
     * @param string $reason Why.
     * @return array
     */
    public static function run(string $batchid, string $reason): array {
        $new = writer::new_batchid();
        revision::note_batch($new);
        $results = [];
        foreach (undo::batch($batchid, $reason, false, $new) as $index => $o) {
            $results[] = result_format::to_array($o->result, $index, $o->sourcerevisionid);
        }
        return ['batchid' => $new, 'sourcebatchid' => $batchid, 'results' => $results];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'batchid' => new external_value(
                PARAM_ALPHANUMEXT,
                'Batch id of the undo writes; null when nothing was undone',
                VALUE_REQUIRED,
                null,
                NULL_ALLOWED
            ),
            'sourcebatchid' => new external_value(PARAM_ALPHANUMEXT, 'Batch that was undone', VALUE_OPTIONAL, null, NULL_ALLOWED),
            'message' => new external_value(
                PARAM_RAW,
                'Plain-language note when nothing was undone',
                VALUE_OPTIONAL,
                null,
                NULL_ALLOWED
            ),
            'results' => new external_multiple_structure(result_format::structure()),
        ]);
    }
}
