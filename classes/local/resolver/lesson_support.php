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

/**
 * Loading and after-commit work shared by the lesson page and lesson answer resolvers.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait lesson_support {
    /**
     * Fill an item from a lesson sub-record.
     *
     * @param \stdClass $record Page or answer row (has lessonid).
     * @param int $pageid Page the record belongs to.
     * @param string $displayname Display name.
     * @return item
     */
    private function build_item(\stdClass $record, int $pageid, string $displayname): item {
        $cm = get_coursemodule_from_instance('lesson', $record->lessonid, 0, false, MUST_EXIST);
        $item = new item();
        $item->itemid = (int) $record->id;
        $item->courseid = (int) $cm->course;
        $item->context = \context_module::instance($cm->id);
        $item->cmid = (int) $cm->id;
        $item->sectionid = (int) $cm->section;
        $item->viewurl = (new \moodle_url('/mod/lesson/view.php', ['id' => $cm->id, 'pageid' => $pageid]))->out(false);
        $item->timemodified = (int) $record->timemodified;
        $item->displayname = $displayname;
        return $item;
    }

    /**
     * Save a draft area into a lesson file area and return the rewritten text.
     *
     * @param item $item Item.
     * @param string $filearea File area.
     * @param string $text Text.
     * @param int|null $draftitemid Draft area.
     * @return string
     */
    private function save_files(item $item, string $filearea, string $text, ?int $draftitemid): string {
        if ($draftitemid === null) {
            return $text;
        }
        return files::merge_and_save($draftitemid, $item->context, 'mod_lesson', $filearea, $item->itemid, $text);
    }

    /**
     * Purge the module cache and fire the page updated event.
     *
     * @param item $item Item.
     * @param int $pageid Page id.
     */
    private function announce_page_update(item $item, int $pageid): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/lesson/locallib.php');
        \course_modinfo::purge_course_module_cache($item->courseid, $item->cmid);
        $lesson = new \lesson($DB->get_record(
            'lesson',
            ['id' => $DB->get_field('lesson_pages', 'lessonid', ['id' => $pageid], MUST_EXIST)],
            '*',
            MUST_EXIST
        ));
        \mod_lesson\event\page_updated::create_from_lesson_page($lesson->load_page($pageid), $item->context)->trigger();
    }
}
