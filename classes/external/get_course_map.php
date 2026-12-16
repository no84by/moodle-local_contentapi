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
use local_contentapi\local\resolver\registry;

/**
 * Map of a course: sections, modules, their fields and lesson pages.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_course_map extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'includehidden' => new external_value(PARAM_BOOL, 'List hidden sections and modules too', VALUE_DEFAULT, true),
        ]);
    }

    /**
     * Build the map.
     *
     * @param int $courseid Course id.
     * @param bool $includehidden Include hidden items.
     * @return array
     */
    public static function execute(int $courseid, bool $includehidden = true): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['courseid' => $courseid, 'includehidden' => $includehidden]
        );
        $course = $DB->get_record('course', ['id' => $params['courseid']], '*', MUST_EXIST);
        access::require_read(\context_course::instance($course->id));

        $cms = $DB->get_records_sql(
            "SELECT cm.id, cm.section, cm.visible, cm.availability, cm.instance, m.name AS modname
               FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module
              WHERE cm.course = :course AND cm.deletioninprogress = 0",
            ['course' => $course->id]
        );
        $sections = [];
        foreach ($DB->get_records('course_sections', ['course' => $course->id], 'section') as $section) {
            if (!$params['includehidden'] && !$section->visible) {
                continue;
            }
            $out = [
                'sectionid' => (int) $section->id,
                'number' => (int) $section->section,
                'name' => get_section_name($course, $section),
                'visible' => (bool) $section->visible,
            ];
            $lang = reader::restriction_lang($section->availability);
            if ($lang !== '') {
                $out['restrictionlang'] = $lang;
            }
            $out['fields'] = self::fields(registry::get('core_course', 'section'), (int) $section->id);
            $out['modules'] = [];
            foreach (array_filter(explode(',', (string) $section->sequence)) as $cmid) {
                if (!isset($cms[$cmid]) || (!$params['includehidden'] && !$cms[$cmid]->visible)) {
                    continue;
                }
                if (!has_capability('local/contentapi:read', \context_module::instance($cmid))) {
                    continue;
                }
                $out['modules'][] = self::module($cms[$cmid]);
            }
            $sections[] = $out;
        }
        return mask::apply_keys(['courseid' => (int) $course->id, 'sections' => $sections]);
    }

    /**
     * Field summaries of an item.
     *
     * @param \local_contentapi\local\resolver\resolver $resolver Resolver.
     * @param int $itemid Item id.
     * @return array
     */
    private static function fields($resolver, int $itemid): array {
        $item = $resolver->load($itemid);
        $out = [];
        foreach (array_keys($resolver->fields()) as $field) {
            $value = $resolver->read($item, $field);
            $out[] = [
                'field' => $field,
                'languages' => reader::mlang_info($value->text)['languages'],
                'hash' => $value->hash(),
                'hasfiles' => (bool) reader::files($resolver, $item, $field),
            ];
        }
        return $out;
    }

    /**
     * One module entry.
     *
     * @param \stdClass $cm Course module row with modname.
     * @return array
     */
    private static function module(\stdClass $cm): array {
        global $DB;
        $component = 'mod_' . $cm->modname;
        $known = array_key_exists($component . ':cm', registry::all());
        $out = [
            'cmid' => (int) $cm->id,
            'modname' => $cm->modname,
            'name' => (string) $DB->get_field($cm->modname, 'name', ['id' => $cm->instance]),
            'visible' => (bool) $cm->visible,
        ];
        $lang = reader::restriction_lang($cm->availability);
        if ($lang !== '') {
            $out['restrictionlang'] = $lang;
        }
        $out['component'] = $component;
        $out['itemtype'] = 'cm';
        $out['fields'] = $known ? self::fields(registry::get($component, 'cm'), (int) $cm->id) : [];
        $out['children'] = [];
        if ($cm->modname === 'lesson') {
            foreach (reader::lesson_pages((int) $cm->instance) as $page) {
                $out['children'][] = [
                    'itemtype' => 'page',
                    'itemid' => (int) $page->id,
                    'displayname' => (string) $page->title,
                    'languages' => reader::mlang_info((string) $page->contents)['languages'],
                ];
            }
        }
        return $out;
    }

    /**
     * Structure of the field summaries.
     *
     * @return external_multiple_structure
     */
    private static function fields_structure(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'field' => new external_value(PARAM_ALPHANUMEXT, 'Field'),
            'languages' => new external_multiple_structure(new external_value(PARAM_RAW, 'Language code')),
            'hash' => new external_value(PARAM_ALPHANUMEXT, 'Hash of the whole field'),
            'hasfiles' => new external_value(PARAM_BOOL, 'Whether the field has files'),
        ]));
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'sections' => new external_multiple_structure(new external_single_structure([
                'sectionid' => new external_value(PARAM_INT, 'Section id'),
                'number' => new external_value(PARAM_INT, 'Section number'),
                'name' => new external_value(PARAM_RAW, 'Section name'),
                'visible' => new external_value(PARAM_BOOL, 'Visible'),
                'restrictionlang' => new external_value(PARAM_RAW, 'Language the section is restricted to', VALUE_OPTIONAL),
                'fields' => self::fields_structure(),
                'modules' => new external_multiple_structure(new external_single_structure([
                    'cmid' => new external_value(PARAM_INT, 'Course module id'),
                    'modname' => new external_value(PARAM_ALPHANUMEXT, 'Module type'),
                    'name' => new external_value(PARAM_RAW, 'Module name'),
                    'visible' => new external_value(PARAM_BOOL, 'Visible'),
                    'restrictionlang' => new external_value(PARAM_RAW, 'Language the module is restricted to', VALUE_OPTIONAL),
                    'component' => new external_value(PARAM_ALPHANUMEXT, 'Component'),
                    'itemtype' => new external_value(PARAM_ALPHANUMEXT, 'Item type'),
                    'fields' => self::fields_structure(),
                    'children' => new external_multiple_structure(new external_single_structure([
                        'itemtype' => new external_value(PARAM_ALPHANUMEXT, 'Item type'),
                        'itemid' => new external_value(PARAM_INT, 'Item id'),
                        'displayname' => new external_value(PARAM_RAW, 'Name'),
                        'languages' => new external_multiple_structure(new external_value(PARAM_RAW, 'Language code')),
                    ])),
                ])),
            ])),
        ]);
    }
}
