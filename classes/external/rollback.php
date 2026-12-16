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
use local_contentapi\local\content_exception;
use local_contentapi\local\result_format;
use local_contentapi\local\revision;
use local_contentapi\local\undo;
use local_contentapi\local\writer;

/**
 * Roll one revision back.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rollback extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'revisionid' => new external_value(PARAM_INT, 'Revision to undo'),
            'reason' => new external_value(PARAM_TEXT, 'Why'),
            'force' => new external_value(PARAM_BOOL, 'Overwrite a field that changed since', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Roll back one revision.
     *
     * @param int $revisionid Revision id.
     * @param string $reason Why.
     * @param bool $force Overwrite a field that changed since.
     * @return array
     */
    public static function execute(int $revisionid, string $reason, bool $force = false): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['revisionid' => $revisionid, 'reason' => $reason, 'force' => $force]
        );
        self::validate_context(\context_system::instance());
        try {
            $rev = revision::get($params['revisionid']);
        } catch (\dml_missing_record_exception $e) {
            throw new content_exception('invalidrequest', ['what' => 'revisionid']);
        }
        $batchid = writer::new_batchid();
        revision::note_batch($batchid);
        $res = undo::revision($rev->id, $params['reason'], $params['force'], $batchid);
        return result_format::to_array($res, 0, (int) $rev->id);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return result_format::structure();
    }
}
