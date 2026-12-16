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

use local_contentapi\local\resolver\registry;

/**
 * Undo: writes the old text back through the write door.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class undo {
    /**
     * Undo a whole batch, newest revision first.
     *
     * @param string $batchid Batch to undo.
     * @param string $reason Why.
     * @param bool $force Overwrite a field that changed since.
     * @param string|null $newbatchid Batch id for the undo writes.
     * @return \stdClass[] Each with sourcerevisionid, rev (the undone row) and result (write_result).
     * @throws content_exception When the batch has no revisions.
     */
    public static function batch(string $batchid, string $reason, bool $force = false, ?string $newbatchid = null): array {
        $revs = array_reverse(revision::for_batch($batchid), true);
        if (!$revs) {
            throw new content_exception('invalidrequest', ['what' => 'batchid']);
        }
        $writer = new writer($newbatchid ?? writer::new_batchid(), false);
        $out = [];
        foreach ($revs as $rev) {
            $out[] = (object) [
                'sourcerevisionid' => (int) $rev->id,
                'rev' => $rev,
                'result' => self::one($rev, $writer, $reason, $force),
            ];
        }
        return $out;
    }

    /**
     * Undo one revision.
     *
     * @param int $id Revision id.
     * @param string $reason Why.
     * @param bool $force Overwrite a field that changed since.
     * @param string|null $batchid Batch id for the undo write.
     * @return write_result
     */
    public static function revision(int $id, string $reason, bool $force, ?string $batchid = null): write_result {
        return self::one(revision::get($id), new writer($batchid ?? writer::new_batchid(), false), $reason, $force);
    }

    /**
     * Undo one row.
     *
     * @param \stdClass $rev Revision row.
     * @param writer $writer Writer for the undo batch.
     * @param string $reason Why.
     * @param bool $force Overwrite a field that changed since.
     * @return write_result
     */
    private static function one(\stdClass $rev, writer $writer, string $reason, bool $force): write_result {
        if (!empty($rev->undoneby)) {
            return result_format::plain('skipped', get_string('undoalreadydone', 'local_contentapi'));
        }
        if (!empty($rev->redacted) || $rev->oldtext === null) {
            return result_format::plain('skipped', get_string('undoredacted', 'local_contentapi'));
        }
        try {
            $context = $rev->courseid > 0 ? \context_course::instance($rev->courseid) : \context_system::instance();
        } catch (\moodle_exception $e) {
            return result_format::plain('refused', get_string('nocapability', 'local_contentapi'), 'nocapability');
        }
        if (!has_capability('local/contentapi:undo', $context)) {
            return result_format::plain('refused', get_string('nocapability', 'local_contentapi'), 'nocapability');
        }
        $r = new write_request();
        $r->component = $rev->component;
        $r->itemtype = $rev->itemtype;
        $r->itemid = (int) $rev->itemid;
        $r->field = $rev->field;
        $r->mode = 'replace';
        $r->text = $rev->oldtext;
        $r->format = (int) $rev->oldformat;
        $r->reason = $reason;
        $r->expectedhash = $rev->newhash;
        // The old text is what was there; markup problems must not block restoring it.
        $r->force = true;
        if ($force) {
            // Force overrides the changed-since check: expect whatever is there now.
            try {
                $resolver = registry::get($rev->component, $rev->itemtype);
                $r->expectedhash = $resolver->read($resolver->load($r->itemid), $rev->field)->hash();
            } catch (content_exception $e) {
                return result_format::plain('refused', $e->getMessage(), $e->errorcode);
            }
        }
        $result = $writer->write($r);
        if ($result->status === 'ok' && $result->revisionid) {
            revision::mark_undone((int) $rev->id, $result->revisionid);
        }
        return $result;
    }
}
