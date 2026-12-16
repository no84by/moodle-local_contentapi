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

namespace local_contentapi\local\resolver;

use local_contentapi\local\content_exception;

/**
 * Resolver for the name and summary of a course section, written through core's section update.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_section implements resolver {
    /**
     * Component name.
     *
     * @return string
     */
    public function component(): string {
        return 'core_course';
    }

    /**
     * Item type name.
     *
     * @return string
     */
    public function itemtype(): string {
        return 'section';
    }

    /**
     * Writable fields of the item type.
     *
     * @return array
     */
    public function fields(): array {
        return [
            'name' => ['hasformat' => false, 'filearea' => null, 'maxlength' => 255],
            'summary' => ['hasformat' => true, 'filearea' => 'section', 'maxlength' => null],
        ];
    }

    /**
     * Load an item.
     *
     * @param int $itemid Item id.
     * @return item
     */
    public function load(int $itemid): item {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $section = $this->record($itemid);
        $item = new item();
        $item->itemid = (int) $section->id;
        $item->courseid = (int) $section->course;
        $item->context = \context_course::instance($section->course);
        $item->sectionid = (int) $section->id;
        $item->viewurl = (new \moodle_url('/course/section.php', ['id' => $section->id]))->out(false);
        $item->timemodified = (int) $section->timemodified;
        $item->displayname = get_section_name($section->course, $section);
        return $item;
    }

    /**
     * Section row.
     *
     * @param int $id Section id.
     * @return \stdClass
     */
    private function record(int $id): \stdClass {
        global $DB;
        return $DB->get_record('course_sections', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Read the current value of a field.
     *
     * @param item $item The item.
     * @param string $field Field name.
     * @return fieldvalue
     */
    public function read(item $item, string $field): fieldvalue {
        $section = $this->record($item->itemid);
        if ($field === 'name') {
            return new fieldvalue((string) $section->name, 0);
        }
        return new fieldvalue((string) $section->summary, (int) $section->summaryformat);
    }

    /**
     * Write a field value.
     *
     * @param item $item The item.
     * @param string $field Field name.
     * @param fieldvalue $new New value.
     * @param ?int $draftitemid Draft area item id, if any.
     */
    public function write(item $item, string $field, fieldvalue $new, ?int $draftitemid): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $section = $this->record($item->itemid);
        if ($field === 'name') {
            if (clean_param($new->text, PARAM_TEXT) !== $new->text) {
                throw new content_exception('invalidvalue', ['field' => $field,
                    'detail' => 'The name contains characters or markup that Moodle removes from names.']);
            }
            // Core stores NULL for the default name (editsection usedefaultname); keep that convention.
            course_update_section($section->course, $section, ['name' => $new->text === '' ? null : $new->text]);
            return;
        }
        $text = $new->text;
        if ($draftitemid !== null) {
            $text = files::merge_and_save($draftitemid, $item->context, 'course', 'section', $item->itemid, $text);
        }
        course_update_section($section->course, $section, ['summary' => $text, 'summaryformat' => $new->format]);
    }

    /**
     * Native capability needed to write a field.
     *
     * @param string $field Field name.
     * @return string
     */
    public function native_capability(string $field): string {
        return 'moodle/course:update';
    }

    /**
     * Hook run once after the write committed.
     *
     * @param item $item The item.
     * @param string $field Field name.
     */
    public function after_commit(item $item, string $field): void {
        // Core's section update has already purged the caches and fired the event.
    }
}
