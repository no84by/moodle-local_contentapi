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
use core_external\external_single_structure;
use core_external\external_value;
use local_contentapi\local\revision;

/**
 * Undo the calling user's newest batch.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class undo_last extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(['reason' => new external_value(PARAM_TEXT, 'Why')]);
    }

    /**
     * Undo the newest batch of the calling user.
     *
     * @param string $reason Why.
     * @return array
     */
    public static function execute(string $reason): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['reason' => $reason]);
        self::validate_context(\context_system::instance());
        $batchid = revision::newest_batch_for_user((int) $USER->id);
        // Never guess: an undo is not undone again, a batch is not undone twice, and a call that changed
        // nothing is not replaced by the call before it.
        if (
            $batchid === null
            || !$DB->record_exists('local_contentapi_revision', ['batchid' => $batchid])
            || revision::is_undo_batch($batchid)
            || revision::is_fully_undone($batchid)
        ) {
            return ['batchid' => null, 'message' => get_string('nothingtoundo', 'local_contentapi'), 'results' => []];
        }
        return undo_batch::run($batchid, $params['reason']);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return undo_batch::execute_returns();
    }
}
