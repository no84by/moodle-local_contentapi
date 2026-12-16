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
 * Resolver for one page of a lesson: its title and contents, nothing else on the page or its answers.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class lesson_page implements resolver {
    use lesson_support;

    /**
     * Component name.
     *
     * @return string
     */
    public function component(): string {
        return 'mod_lesson';
    }

    /**
     * Item type name.
     *
     * @return string
     */
    public function itemtype(): string {
        return 'page';
    }

    /**
     * Writable fields of the item type.
     *
     * @return array
     */
    public function fields(): array {
        return [
            'title' => ['hasformat' => false, 'filearea' => null, 'maxlength' => 255],
            'contents' => ['hasformat' => true, 'filearea' => 'page_contents', 'maxlength' => null],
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
        $page = $DB->get_record('lesson_pages', ['id' => $itemid], '*', MUST_EXIST);
        return $this->build_item($page, (int) $page->id, (string) $page->title);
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
        $page = $DB->get_record('lesson_pages', ['id' => $item->itemid], '*', MUST_EXIST);
        if ($field === 'title') {
            return new fieldvalue((string) $page->title, 0);
        }
        return new fieldvalue((string) $page->contents, (int) $page->contentsformat);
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
        global $DB;
        $update = (object) ['id' => $item->itemid, 'timemodified' => time()];
        if ($field === 'title') {
            if (trim($new->text) === '') {
                throw new content_exception('invalidvalue', ['field' => $field, 'detail' => 'The title is empty.']);
            }
            if (clean_param($new->text, PARAM_TEXT) !== $new->text) {
                throw new content_exception('invalidvalue', ['field' => $field,
                    'detail' => 'The title contains characters or markup that Moodle removes from names.']);
            }
            $update->title = $new->text;
        } else {
            $update->contents = $this->save_files($item, 'page_contents', $new->text, $draftitemid);
            $update->contentsformat = $new->format;
        }
        $DB->update_record('lesson_pages', $update);
    }

    /**
     * Native capability needed to write a field.
     *
     * @param string $field Field name.
     * @return string
     */
    public function native_capability(string $field): string {
        return 'mod/lesson:edit';
    }

    /**
     * Hook run once after the write committed.
     *
     * @param item $item The item.
     * @param string $field Field name.
     */
    public function after_commit(item $item, string $field): void {
        $this->announce_page_update($item, $item->itemid);
    }
}
