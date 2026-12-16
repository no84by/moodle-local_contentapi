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
use local_contentapi\local\limits;
use local_contentapi\local\reader;

/**
 * Read text fields with their hashes, language blocks and files.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_fields extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'items' => new external_multiple_structure(new external_single_structure([
                'component' => new external_value(PARAM_ALPHANUMEXT, 'Component, for example mod_page'),
                'itemtype' => new external_value(PARAM_ALPHANUMEXT, 'Item type, for example cm'),
                'itemid' => new external_value(PARAM_INT, 'Item id'),
                'field' => new external_value(PARAM_ALPHANUMEXT, 'Field name'),
            ])),
        ]);
    }

    /**
     * Read fields.
     *
     * @param array $items Item references.
     * @return array
     */
    public static function execute(array $items): array {
        $params = self::validate_parameters(self::execute_parameters(), ['items' => $items]);
        limits::assert_batch(count($params['items']));
        $rows = [];
        foreach ($params['items'] as $index => $ref) {
            $rows[] = self::read_one($index, $ref);
        }
        return ['data' => $rows];
    }

    /**
     * Read one item, naming its position in the call when it cannot be read.
     *
     * @param int $index Position in the call.
     * @param array $ref Item reference.
     * @return array
     * @throws content_exception With code invalidrequest.
     */
    private static function read_one(int $index, array $ref): array {
        return access::read_item($index, function () use ($ref) {
            $resolver = reader::resolver($ref['component'], $ref['itemtype']);
            reader::assert_field($resolver, $ref['field']);
            $item = $resolver->load($ref['itemid']);
            access::require_read($item->context);
            return reader::row($resolver, $item, $ref['field']);
        });
    }

    /**
     * Structure of one row.
     *
     * @return external_single_structure
     */
    public static function row_structure(): external_single_structure {
        return new external_single_structure([
            'component' => new external_value(PARAM_ALPHANUMEXT, 'Component'),
            'itemtype' => new external_value(PARAM_ALPHANUMEXT, 'Item type'),
            'itemid' => new external_value(PARAM_INT, 'Item id'),
            'field' => new external_value(PARAM_ALPHANUMEXT, 'Field'),
            'text' => new external_value(PARAM_RAW, 'Field text (site content, masked)'),
            'format' => new external_value(PARAM_INT, 'Moodle text format'),
            'hash' => new external_value(PARAM_ALPHANUMEXT, 'Hash of the whole field'),
            'blocks' => new external_multiple_structure(new external_single_structure([
                'langs' => new external_multiple_structure(new external_value(PARAM_RAW, 'Language code')),
                'hash' => new external_value(PARAM_ALPHANUMEXT, 'Hash of the block text'),
            ])),
            'shared' => new external_value(PARAM_BOOL, 'Whether text lies outside language blocks'),
            'languages' => new external_multiple_structure(new external_value(PARAM_RAW, 'Language code')),
            'problems' => new external_multiple_structure(new external_single_structure([
                'code' => new external_value(PARAM_ALPHANUMEXT, 'Problem code'),
                'offset' => new external_value(PARAM_INT, 'Byte offset'),
                'message' => new external_value(PARAM_RAW, 'Plain-language message'),
            ])),
            'files' => new external_multiple_structure(new external_single_structure([
                'fileid' => new external_value(PARAM_INT, 'File id'),
                'filename' => new external_value(PARAM_RAW, 'File name'),
                'filesize' => new external_value(PARAM_INT, 'Size in bytes'),
                'mimetype' => new external_value(PARAM_RAW, 'Mime type'),
                'filepath' => new external_value(PARAM_RAW, 'Path inside the area'),
                'contextid' => new external_value(PARAM_INT, 'Context id'),
                'component' => new external_value(PARAM_RAW, 'File component'),
                'filearea' => new external_value(PARAM_RAW, 'File area'),
                'itemid' => new external_value(PARAM_INT, 'File area item id'),
            ])),
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'cmid' => new external_value(PARAM_INT, 'Course module id', VALUE_OPTIONAL),
            'sectionid' => new external_value(PARAM_INT, 'Section id', VALUE_OPTIONAL),
            'viewurl' => new external_value(PARAM_RAW, 'Link to the item in Moodle'),
            'timemodified' => new external_value(PARAM_INT, 'Last modified'),
            'displayname' => new external_value(PARAM_RAW, 'Name of the item'),
        ]);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['data' => new external_multiple_structure(self::row_structure())]);
    }
}
