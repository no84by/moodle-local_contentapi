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
 * Resolver for the full name, short name and summary of a course, written through core's course update.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course implements resolver {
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
        return 'course';
    }

    /**
     * Writable fields of the item type.
     *
     * @return array
     */
    public function fields(): array {
        return [
            'fullname' => ['hasformat' => false, 'filearea' => null, 'maxlength' => 254],
            'shortname' => ['hasformat' => false, 'filearea' => null, 'maxlength' => 255],
            'summary' => ['hasformat' => true, 'filearea' => 'summary', 'maxlength' => null],
        ];
    }

    /**
     * Load an item.
     *
     * @param int $itemid Item id.
     * @return item
     */
    public function load(int $itemid): item {
        global $DB;
        $course = $DB->get_record('course', ['id' => $itemid], '*', MUST_EXIST);
        $item = new item();
        $item->itemid = (int) $course->id;
        $item->courseid = (int) $course->id;
        $item->context = \context_course::instance($course->id);
        $item->viewurl = (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false);
        $item->timemodified = (int) $course->timemodified;
        $item->displayname = (string) $course->fullname;
        return $item;
    }

    /**
     * Read the current value of a field.
     *
     * @param item $item The item.
     * @param string $field Field name.
     * @return fieldvalue
     */
    public function read(item $item, string $field): fieldvalue {
        global $DB;
        $course = $DB->get_record('course', ['id' => $item->itemid], '*', MUST_EXIST);
        if ($field === 'summary') {
            return new fieldvalue((string) $course->summary, (int) $course->summaryformat);
        }
        return new fieldvalue((string) $course->$field, 0);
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
        $update = (object) ['id' => $item->itemid];
        if ($field === 'summary') {
            $update->summary = $new->text;
            if ($draftitemid !== null) {
                $update->summary = files::merge_and_save($draftitemid, $item->context, 'course', 'summary', 0, $new->text);
            }
            $update->summaryformat = $new->format;
        } else {
            if (trim($new->text) === '') {
                throw new content_exception('invalidvalue', ['field' => $field, 'detail' => 'The value is empty.']);
            }
            if (clean_param($new->text, PARAM_TEXT) !== $new->text) {
                throw new content_exception('invalidvalue', ['field' => $field,
                    'detail' => 'The value contains characters or markup that Moodle removes from names.']);
            }
            $update->$field = $new->text;
        }
        try {
            update_course($update);
        } catch (\moodle_exception $e) {
            if ($e->errorcode !== 'shortnametaken') {
                throw $e;
            }
            throw new content_exception('invalidvalue', ['field' => $field,
                'detail' => 'Another course already uses this short name.']);
        }
    }

    /**
     * Native capability needed to write a field.
     *
     * @param string $field Field name.
     * @return array
     */
    public function native_capability(string $field): array {
        return ['moodle/course:update', [
            'fullname' => 'moodle/course:changefullname',
            'shortname' => 'moodle/course:changeshortname',
            'summary' => 'moodle/course:changesummary',
        ][$field]];
    }

    /**
     * Hook run once after the write committed.
     *
     * @param item $item The item.
     * @param string $field Field name.
     */
    public function after_commit(item $item, string $field): void {
        // Core's course update has already purged the caches and fired the event.
    }
}
