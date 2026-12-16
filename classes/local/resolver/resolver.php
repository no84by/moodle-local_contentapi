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
 * One kind of content item that the Content API can read and write.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface resolver {
    /**
     * Component name.
     *
     * @return string
     */
    public function component(): string;

    /**
     * Item type name.
     *
     * @return string
     */
    public function itemtype(): string;

    /**
     * Writable fields.
     *
     * @return array field => ['hasformat' => bool, 'filearea' => ?string, 'maxlength' => ?int]
     */
    public function fields(): array;

    /**
     * Load an item.
     *
     * @param int $itemid Item id.
     * @return item
     */
    public function load(int $itemid): item;

    /**
     * Read the current value of a field.
     *
     * @param item $item Item.
     * @param string $field Field.
     * @return fieldvalue
     */
    public function read(item $item, string $field): fieldvalue;

    /**
     * Write a field value. Called inside the write door's transaction.
     *
     * @param item $item Item.
     * @param string $field Field.
     * @param fieldvalue $new New value.
     * @param int|null $draftitemid Draft area holding the files for the text, if any.
     */
    public function write(item $item, string $field, fieldvalue $new, ?int $draftitemid): void;

    /**
     * Moodle capability a user needs on the item to change this field (one or more, all required).
     *
     * @param string $field Field.
     * @return string|string[]
     */
    public function native_capability(string $field): string|array;

    /**
     * Called once after the transaction commits (cache refresh, events).
     *
     * @param item $item Item.
     * @param string $field Field.
     */
    public function after_commit(item $item, string $field): void;
}
