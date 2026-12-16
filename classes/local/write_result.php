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
 * Outcome of one write.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class write_result {
    /** @var string ok, skipped, conflict, refused or error. */
    public string $status = 'ok';
    /** @var string|null Error code when not ok (a content_exception code). */
    public ?string $code = null;
    /** @var string|null Current hash of the field (block hash in lang mode), set on conflict. */
    public ?string $currenthash = null;
    /** @var int|null Revision id; null on dry run, skip or failure. */
    public ?int $revisionid = null;
    /** @var string|null Hash to send as expected hash next time (block hash in lang mode). */
    public ?string $newhash = null;
    /** @var string|null Whole new field text; null for redact. */
    public ?string $newtext = null;
    /** @var int Redact matches. */
    public int $matches = 0;
    /** @var string Link to the item. */
    public string $viewurl = '';
    /** @var int Course id of the item; 0 until scope and capabilities have passed. */
    public int $courseid = 0;
    /** @var string Course full name; empty until scope and capabilities have passed. */
    public string $coursename = '';
    /** @var string Item name; empty until scope and capabilities have passed. */
    public string $displayname = '';
    /** @var string Plain-language outcome. */
    public string $message = '';
    /** @var string[] Warnings. */
    public array $warnings = [];
}
