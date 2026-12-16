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
use local_contentapi\local\content_exception;
use local_contentapi\local\reader;

/**
 * Parse a text for {mlang} blocks. Changes nothing; reads an item only to check access when one is named.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mlang_inspect extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        $n = NULL_ALLOWED;
        return new external_function_parameters([
            'text' => new external_value(PARAM_RAW, 'Text to parse'),
            'component' => new external_value(PARAM_ALPHANUMEXT, 'Component of the item the text is from', VALUE_DEFAULT, null, $n),
            'itemtype' => new external_value(PARAM_ALPHANUMEXT, 'Item type of that item', VALUE_DEFAULT, null, $n),
            'itemid' => new external_value(PARAM_INT, 'Id of that item', VALUE_DEFAULT, null, $n),
        ]);
    }

    /**
     * Inspect.
     *
     * @param string $text Text.
     * @param string|null $component Component of the item the text belongs to (optional).
     * @param string|null $itemtype Item type (optional).
     * @param int|null $itemid Item id (optional).
     * @return array
     */
    public static function execute(string $text, ?string $component = null, ?string $itemtype = null, ?int $itemid = null): array {
        $p = self::validate_parameters(
            self::execute_parameters(),
            ['text' => $text, 'component' => $component, 'itemtype' => $itemtype, 'itemid' => $itemid]
        );
        external_api::validate_context(\context_system::instance());
        if ($p['itemid'] !== null) {
            // An item was named: the caller needs the read capability there.
            access::read_item(0, function () use ($p) {
                $resolver = reader::resolver((string) $p['component'], (string) $p['itemtype']);
                access::require_read($resolver->load($p['itemid'])->context);
            });
        }
        $max = (int) get_config('local_contentapi', 'maxtextbytes');
        if ($max > 0 && strlen($p['text']) > $max) {
            throw new content_exception('toolarge', [
                'max' => $max,
                'size' => strlen($p['text']),
                'unit' => get_string('unitbytes', 'local_contentapi'),
            ]);
        }
        $info = reader::mlang_info($p['text']);
        return ['languages' => $info['languages'], 'shared' => $info['shared'], 'blocks' => $info['blocks'],
            'problems' => $info['problems']];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'languages' => new external_multiple_structure(new external_value(PARAM_RAW, 'Language code')),
            'shared' => new external_value(PARAM_BOOL, 'Whether text lies outside language blocks'),
            'blocks' => new external_multiple_structure(new external_single_structure([
                'langs' => new external_multiple_structure(new external_value(PARAM_RAW, 'Language code')),
            ])),
            'problems' => new external_multiple_structure(new external_single_structure([
                'code' => new external_value(PARAM_ALPHANUMEXT, 'Problem code'),
                'offset' => new external_value(PARAM_INT, 'Byte offset'),
                'message' => new external_value(PARAM_RAW, 'Plain-language message'),
            ])),
        ]);
    }
}
