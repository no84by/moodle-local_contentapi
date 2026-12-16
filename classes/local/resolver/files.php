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
 * File handling shared by the resolvers. The API never deletes files.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class files {
    /**
     * Add the files already in the area to the caller's draft (keeping the caller's own uploads), then save the draft
     * into the area and return the text with its file links rewritten to the placeholder form.
     *
     * @param int $draftitemid Draft area of the caller.
     * @param \context $context Context that owns the area.
     * @param string $component Component of the area.
     * @param string $filearea File area.
     * @param int $itemid Item id of the area.
     * @param string $text New text.
     * @return string Text to store.
     */
    public static function merge_and_save(
        int $draftitemid,
        \context $context,
        string $component,
        string $filearea,
        int $itemid,
        string $text
    ): string {
        global $USER;
        $fs = get_file_storage();
        $draftrecord = [
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftitemid,
        ];
        foreach ($fs->get_area_files($context->id, $component, $filearea, $itemid, 'id', true) as $file) {
            if ($file->is_directory() && $file->get_filepath() === '/') {
                continue;
            }
            $exists = $fs->file_exists(
                $draftrecord['contextid'],
                'user',
                'draft',
                $draftitemid,
                $file->get_filepath(),
                $file->get_filename()
            );
            if ($exists) {
                continue;
            }
            $fs->create_file_from_storedfile($draftrecord, $file);
        }
        return file_save_draft_area_files(
            $draftitemid,
            $context->id,
            $component,
            $filearea,
            $itemid,
            ['subdirs' => true, 'maxfiles' => -1],
            $text
        );
    }
}
