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

namespace local_contentapi\local;

/**
 * One requested write.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class write_request {
    /** @var string Component. */
    public string $component;
    /** @var string Item type. */
    public string $itemtype;
    /** @var int Item id. */
    public int $itemid;
    /** @var string Field. */
    public string $field;
    /** @var string replace, lang or redact. */
    public string $mode = 'replace';
    /** @var string|null New text (replace, lang). */
    public ?string $text = null;
    /** @var int|null New format; null keeps the current one. */
    public ?int $format = null;
    /** @var string|null Language code (lang mode). */
    public ?string $lang = null;
    /** @var bool Wrap block-less text in an other block (lang mode). */
    public bool $createother = false;
    /** @var string|null Name in the redactions setting (redact mode). */
    public ?string $redaction = null;
    /** @var int|null Draft area id for files. */
    public ?int $draftitemid = null;
    /** @var string|null Hash of what the caller last read. */
    public ?string $expectedhash = null;
    /** @var bool Allow whole-field text whose mlang markup is broken. */
    public bool $force = false;
    /** @var string Why the change is made. */
    public string $reason = '';
}
