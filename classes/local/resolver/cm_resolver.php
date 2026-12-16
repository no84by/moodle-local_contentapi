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
 * Base for resolvers of the text fields of one activity module (the name, the intro and the module's own content fields).
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class cm_resolver implements resolver {
    /**
     * Module name, for example page.
     *
     * @return string
     */
    abstract protected function modname(): string;

    /**
     * The module's own fields beyond name and intro.
     *
     * @return array field => ['column', 'formatcolumn', 'filearea', 'maxlength', 'revision']
     */
    protected function content_fields(): array {
        return [];
    }

    /**
     * Every writable field with its storage.
     *
     * @return array field => ['column', 'formatcolumn', 'filearea', 'maxlength', 'revision']
     */
    private function specs(): array {
        return [
            'name' => ['column' => 'name', 'formatcolumn' => null, 'filearea' => null, 'maxlength' => 255, 'revision' => false],
            'intro' => ['column' => 'intro', 'formatcolumn' => 'introformat', 'filearea' => 'intro', 'maxlength' => null,
                'revision' => false],
        ] + $this->content_fields();
    }

    /**
     * Component name.
     *
     * @return string
     */
    public function component(): string {
        return 'mod_' . $this->modname();
    }

    /**
     * Item type name.
     *
     * @return string
     */
    public function itemtype(): string {
        return 'cm';
    }

    /**
     * Writable fields of the item type.
     *
     * @return array
     */
    public function fields(): array {
        $out = [];
        foreach ($this->specs() as $field => $spec) {
            $out[$field] = [
                'hasformat' => $spec['formatcolumn'] !== null,
                'filearea' => $spec['filearea'],
                'maxlength' => $spec['maxlength'],
            ];
        }
        return $out;
    }

    /**
     * Load an item.
     *
     * @param int $itemid Item id.
     * @return item
     */
    public function load(int $itemid): item {
        global $DB;
        $cm = get_coursemodule_from_id($this->modname(), $itemid, 0, false, MUST_EXIST);
        $item = new item();
        $item->itemid = (int) $cm->id;
        $item->courseid = (int) $cm->course;
        $item->context = \context_module::instance($cm->id);
        $item->cmid = (int) $cm->id;
        $item->sectionid = (int) $cm->section;
        $item->viewurl = (new \moodle_url('/mod/' . $this->modname() . '/view.php', ['id' => $cm->id]))->out(false);
        $item->timemodified = (int) $DB->get_field($this->modname(), 'timemodified', ['id' => $cm->instance]);
        $item->displayname = (string) $cm->name;
        return $item;
    }

    /**
     * Database row of the module instance behind an item.
     *
     * @param item $item Item.
     * @return \stdClass
     */
    private function instance_row(item $item): \stdClass {
        global $DB;
        $instance = $DB->get_field('course_modules', 'instance', ['id' => $item->cmid], MUST_EXIST);
        return $DB->get_record($this->modname(), ['id' => $instance], '*', MUST_EXIST);
    }

    /**
     * Read the current value of a field.
     *
     * @param item $item The item.
     * @param string $field Field name.
     * @return fieldvalue
     */
    public function read(item $item, string $field): fieldvalue {
        $spec = $this->specs()[$field];
        $row = $this->instance_row($item);
        $format = $spec['formatcolumn'] === null ? 0 : (int) $row->{$spec['formatcolumn']};
        return new fieldvalue((string) $row->{$spec['column']}, $format);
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
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $spec = $this->specs()[$field];
        $text = $new->text;

        if ($field === 'name') {
            if (trim($text) === '') {
                throw new content_exception('invalidvalue', ['field' => $field, 'detail' => 'The name is empty.']);
            }
            if (clean_param($text, PARAM_TEXT) !== $text) {
                throw new content_exception('invalidvalue', ['field' => $field,
                    'detail' => 'The name contains characters or markup that Moodle removes from names.']);
            }
            set_coursemodule_name($item->cmid, $text);
            return;
        }
        if ($field === 'externalurl') {
            $clean = clean_param($text, PARAM_URL);
            if ($clean === '' || $clean !== $text) {
                throw new content_exception('invalidvalue', ['field' => $field, 'detail' => 'This is not a valid web address.']);
            }
            $text = $clean;
        }
        if ($draftitemid !== null && $spec['filearea'] !== null) {
            $text = files::merge_and_save($draftitemid, $item->context, $this->component(), $spec['filearea'], 0, $text);
        }
        $row = $this->instance_row($item);
        $update = (object) ['id' => $row->id, $spec['column'] => $text, 'timemodified' => time()];
        if ($spec['formatcolumn'] !== null) {
            $update->{$spec['formatcolumn']} = $new->format;
        }
        if ($spec['revision']) {
            $changed = (string) $row->{$spec['column']} !== $text || (int) $row->{$spec['formatcolumn']} !== $new->format;
            if ($changed) {
                $update->revision = (int) $row->revision + 1;
            }
        }
        $DB->update_record($this->modname(), $update);
    }

    /**
     * Native capability needed to write a field.
     *
     * @param string $field Field name.
     * @return string
     */
    public function native_capability(string $field): string {
        return 'moodle/course:manageactivities';
    }

    /**
     * Hook run once after the write committed.
     *
     * @param item $item The item.
     * @param string $field Field name.
     */
    public function after_commit(item $item, string $field): void {
        \course_modinfo::purge_course_module_cache($item->courseid, $item->cmid);
        if ($field === 'name') {
            // Core's rename has already fired the event.
            return;
        }
        $cm = get_coursemodule_from_id($this->modname(), $item->cmid, 0, false, MUST_EXIST);
        \core\event\course_module_updated::create_from_cm($cm, $item->context)->trigger();
    }
}
