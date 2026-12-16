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
 * A resolved content item.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class item {
    /** @var int Item id. */
    public int $itemid;
    /** @var int Course id the item belongs to. */
    public int $courseid;
    /** @var \context Context of the item. */
    public \context $context;
    /** @var int|null Course module id. */
    public ?int $cmid = null;
    /** @var int|null Section id. */
    public ?int $sectionid = null;
    /** @var string Link to the item in Moodle. */
    public string $viewurl = '';
    /** @var int Last modified time. */
    public int $timemodified = 0;
    /** @var string Human name of the item. */
    public string $displayname = '';
}
