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
use local_contentapi\local\mask;
use local_contentapi\local\revision;

/**
 * One revision with its text.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_revision extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(['id' => new external_value(PARAM_INT, 'Revision id')]);
    }

    /**
     * Read a revision.
     *
     * @param int $id Revision id.
     * @return array
     */
    public static function execute(int $id): array {
        $p = self::validate_parameters(self::execute_parameters(), ['id' => $id]);
        $r = revision::get($p['id']);
        access::require(get_revisions::context_for((int) $r->courseid), 'local/contentapi:viewrevisions');
        return mask::apply_keys(get_revisions::meta($r) + [
            'oldtext' => $r->redacted || $r->oldtext === null ? null : (string) $r->oldtext,
            'newtext' => $r->newtext === null ? null : (string) $r->newtext,
        ]);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(get_revisions::meta_structure() + [
            'oldtext' => new external_value(
                PARAM_RAW,
                'Text before (null when redacted; site content, masked)',
                VALUE_DEFAULT,
                null,
                NULL_ALLOWED
            ),
            'newtext' => new external_value(PARAM_RAW, 'Text after (site content, masked)', VALUE_DEFAULT, null, NULL_ALLOWED),
        ]);
    }
}
