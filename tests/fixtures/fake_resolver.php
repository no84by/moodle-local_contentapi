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
 * In-memory resolver used to test the write door without a module.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class fake_resolver implements resolver {
    /** @var array itemid => ['courseid' => int, 'text' => string, 'format' => int]. */
    public static array $items = [];
    /** @var int Number of after_commit calls. */
    public static int $commits = 0;
    /** @var bool Make write() throw. */
    public static bool $throw = false;
    /** @var bool Make after_commit() throw. */
    public static bool $committhrows = false;
    /** @var string Native capability required. */
    public static string $cap = 'moodle/course:update';

    /**
     * Reset the static state.
     */
    public static function reset(): void {
        self::$items = [];
        self::$commits = 0;
        self::$throw = false;
        self::$committhrows = false;
        self::$cap = 'moodle/course:update';
    }

    /**
     * Component name.
     *
     * @return string
     */
    public function component(): string {
        return 'fake';
    }

    /**
     * Item type name.
     *
     * @return string
     */
    public function itemtype(): string {
        return 'thing';
    }

    /**
     * Writable fields of the item type.
     *
     * @return array
     */
    public function fields(): array {
        return ['body' => ['hasformat' => true, 'filearea' => null, 'maxlength' => null]];
    }

    /**
     * Load an item.
     *
     * @param int $itemid Item id.
     * @return item
     */
    public function load(int $itemid): item {
        if (!isset(self::$items[$itemid])) {
            throw new \dml_missing_record_exception('fake');
        }
        $i = new item();
        $i->itemid = $itemid;
        $i->courseid = self::$items[$itemid]['courseid'];
        $i->context = \context_course::instance($i->courseid);
        $i->viewurl = 'https://example.invalid/view/' . $itemid;
        $i->displayname = 'Fake ' . $itemid;
        return $i;
    }

    /**
     * Read the current value of a field.
     *
     * @param item $item The item.
     * @param string $field Field name.
     * @return fieldvalue
     */
    public function read(item $item, string $field): fieldvalue {
        return new fieldvalue(self::$items[$item->itemid]['text'], self::$items[$item->itemid]['format']);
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
        if (self::$throw) {
            throw new \moodle_exception('generalexceptionmessage', 'error', '', 'boom');
        }
        self::$items[$item->itemid]['text'] = $new->text;
        self::$items[$item->itemid]['format'] = $new->format;
    }

    /**
     * Native capability needed to write a field.
     *
     * @param string $field Field name.
     * @return string
     */
    public function native_capability(string $field): string {
        return self::$cap;
    }

    /**
     * Hook run once after the write committed.
     *
     * @param item $item The item.
     * @param string $field Field name.
     */
    public function after_commit(item $item, string $field): void {
        if (self::$committhrows) {
            throw new \moodle_exception('generalexceptionmessage', 'error', '', 'cache down');
        }
        self::$commits++;
    }
}
