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
 * Delete stored revisions.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class purge_revisions extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        $n = NULL_ALLOWED;
        return new external_function_parameters([
            'filter' => new external_single_structure([
                'component' => new external_value(PARAM_ALPHANUMEXT, 'Component', VALUE_DEFAULT, null, $n),
                'itemtype' => new external_value(PARAM_ALPHANUMEXT, 'Item type', VALUE_DEFAULT, null, $n),
                'itemid' => new external_value(PARAM_INT, 'Item id', VALUE_DEFAULT, null, $n),
                'batchid' => new external_value(PARAM_ALPHANUMEXT, 'Batch id', VALUE_DEFAULT, null, $n),
                'courseid' => new external_value(PARAM_INT, 'Course id', VALUE_DEFAULT, null, $n),
                'olderthan' => new external_value(PARAM_INT, 'Unix time; older revisions go', VALUE_DEFAULT, null, $n),
            ]),
        ]);
    }

    /**
     * Purge revisions.
     *
     * @param array $filter Filter; at least one key is required.
     * @return array
     */
    public static function execute(array $filter): array {
        $params = self::validate_parameters(self::execute_parameters(), ['filter' => $filter]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/contentapi:purgerevisions', $context);
        $clean = array_filter($params['filter'], fn($v) => $v !== null);
        if (!$clean) {
            throw new \invalid_parameter_exception('Give at least one filter key; purging everything is not allowed.');
        }
        return ['deleted' => revision::purge($clean)];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['deleted' => new external_value(PARAM_INT, 'Revisions deleted')]);
    }
}
