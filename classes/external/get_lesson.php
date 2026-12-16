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
use local_contentapi\local\reader;

/**
 * The page graph of a lesson.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_lesson extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(['cmid' => new external_value(PARAM_INT, 'Course module id of the lesson')]);
    }

    /**
     * Read the lesson.
     *
     * @param int $cmid Course module id.
     * @return array
     */
    public static function execute(int $cmid): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);
        $cm = get_coursemodule_from_id('lesson', $params['cmid'], 0, false, MUST_EXIST);
        access::require_read(\context_module::instance($cm->id));
        $pages = [];
        foreach (reader::lesson_pages((int) $cm->instance) as $page) {
            $answers = [];
            foreach ($DB->get_records('lesson_answers', ['pageid' => $page->id], 'id') as $answer) {
                $answers[] = [
                    'answerid' => (int) $answer->id,
                    'jumpto' => (int) $answer->jumpto,
                    'score' => (int) $answer->score,
                    'languages' => reader::mlang_info((string) $answer->answer)['languages'],
                ];
            }
            $pages[] = [
                'pageid' => (int) $page->id,
                'qtype' => (int) $page->qtype,
                'title' => (string) $page->title,
                'languages' => reader::mlang_info((string) $page->contents)['languages'],
                'prevpageid' => (int) $page->prevpageid,
                'nextpageid' => (int) $page->nextpageid,
                'answers' => $answers,
            ];
        }
        return mask::apply_keys(['cmid' => (int) $cm->id, 'pages' => $pages]);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'pages' => new external_multiple_structure(new external_single_structure([
                'pageid' => new external_value(PARAM_INT, 'Page id'),
                'qtype' => new external_value(PARAM_INT, 'Page type as stored'),
                'title' => new external_value(PARAM_RAW, 'Title'),
                'languages' => new external_multiple_structure(new external_value(PARAM_RAW, 'Language code')),
                'prevpageid' => new external_value(PARAM_INT, 'Previous page id, 0 for the first'),
                'nextpageid' => new external_value(PARAM_INT, 'Next page id, 0 for the last'),
                'answers' => new external_multiple_structure(new external_single_structure([
                    'answerid' => new external_value(PARAM_INT, 'Answer id'),
                    'jumpto' => new external_value(PARAM_INT, 'Jump target'),
                    'score' => new external_value(PARAM_INT, 'Score'),
                    'languages' => new external_multiple_structure(new external_value(PARAM_RAW, 'Language code')),
                ])),
            ])),
        ]);
    }
}
