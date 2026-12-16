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

use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Shapes a write result for the web service layer.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class result_format {
    /**
     * Structure of one result.
     *
     * @return external_single_structure
     */
    public static function structure(): external_single_structure {
        $opt = VALUE_OPTIONAL;
        return new external_single_structure([
            'index' => new external_value(PARAM_INT, 'Position of the item in the call'),
            'status' => new external_value(PARAM_ALPHA, 'ok, skipped, conflict, refused or error'),
            'code' => new external_value(PARAM_ALPHANUMEXT, 'Reason code when not ok', $opt, null, NULL_ALLOWED),
            'revisionid' => new external_value(PARAM_INT, 'Revision id; empty on dry run or failure', $opt, null, NULL_ALLOWED),
            'sourcerevisionid' => new external_value(PARAM_INT, 'Revision that was undone', $opt, null, NULL_ALLOWED),
            'newhash' => new external_value(PARAM_ALPHANUM, 'Hash to send next time', $opt, null, NULL_ALLOWED),
            'currenthash' => new external_value(PARAM_ALPHANUM, 'Current hash on conflict', $opt, null, NULL_ALLOWED),
            'newtext' => new external_value(PARAM_RAW, 'New field text (masked); empty for redact', $opt, null, NULL_ALLOWED),
            'matches' => new external_value(PARAM_INT, 'Redact matches'),
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'coursename' => new external_value(PARAM_RAW, 'Course full name'),
            'displayname' => new external_value(PARAM_RAW, 'Item name'),
            'viewurl' => new external_value(PARAM_RAW, 'Link to the item'),
            'message' => new external_value(PARAM_RAW, 'Plain-language outcome'),
            'warnings' => new external_multiple_structure(new external_value(PARAM_RAW, 'Warning')),
        ]);
    }

    /**
     * Convert a result.
     *
     * @param write_result $res Result.
     * @param int $index Position.
     * @param int|null $sourcerevisionid Revision that was undone.
     * @return array
     */
    public static function to_array(write_result $res, int $index, ?int $sourcerevisionid = null): array {
        return mask::apply_keys([
            'index' => $index,
            'status' => $res->status,
            'code' => $res->code,
            'revisionid' => $res->revisionid,
            'sourcerevisionid' => $sourcerevisionid,
            'newhash' => $res->newhash,
            'currenthash' => $res->currenthash,
            'newtext' => $res->newtext,
            'matches' => $res->matches,
            'courseid' => $res->courseid,
            'coursename' => $res->coursename,
            'displayname' => $res->displayname,
            'viewurl' => $res->viewurl,
            'message' => $res->message,
            'warnings' => $res->warnings,
        ]);
    }

    /**
     * A result that was not attempted.
     *
     * @param string $status Status.
     * @param string $message Message.
     * @param string|null $code Code.
     * @return write_result
     */
    public static function plain(string $status, string $message, ?string $code = null): write_result {
        $r = new write_result();
        $r->status = $status;
        $r->message = $message;
        $r->code = $code;
        return $r;
    }
}
