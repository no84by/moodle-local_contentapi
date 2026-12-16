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
 * Storage for text revisions written through the Content API.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class revision {
    /** @var string Table name. */
    private const TABLE = 'local_contentapi_revision';

    /** @var string User preference holding the batch id of the user's newest API call. */
    private const LASTBATCH_PREF = 'local_contentapi_lastbatch';

    /** @var string[] Filter keys accepted by query() and purge(). */
    private const FILTER_KEYS = ['component', 'itemtype', 'itemid', 'batchid', 'courseid'];

    /**
     * Record a revision.
     *
     * @param \stdClass $row The row (without id).
     * @return int New revision id.
     * @throws \coding_exception If a redacted row carries old text.
     */
    public static function record(\stdClass $row): int {
        global $DB;
        if (!empty($row->redacted) && isset($row->oldtext)) {
            throw new \coding_exception('A redacted revision must not store oldtext.');
        }
        return (int) $DB->insert_record(self::TABLE, $row);
    }

    /**
     * Get one revision.
     *
     * @param int $id Revision id.
     * @return \stdClass
     */
    public static function get(int $id): \stdClass {
        global $DB;
        $row = $DB->get_record(self::TABLE, ['id' => $id]);
        if (!$row) {
            throw new content_exception('invalidrequest', ['what' => 'no such revision']);
        }
        return $row;
    }

    /**
     * Get all revisions of a batch, oldest first.
     *
     * @param string $batchid Batch id.
     * @return \stdClass[] Keyed by id.
     */
    public static function for_batch(string $batchid): array {
        global $DB;
        return $DB->get_records(self::TABLE, ['batchid' => $batchid], 'id ASC');
    }

    /**
     * Query revisions, newest first.
     *
     * @param array $filter Any of component, itemtype, itemid, batchid, courseid, olderthan.
     * @param int $page Zero-based page.
     * @param int $perpage Page size.
     * @return \stdClass[] Keyed by id.
     */
    public static function query(array $filter, int $page = 0, int $perpage = 100): array {
        global $DB;
        [$where, $params] = self::where($filter);
        return $DB->get_records_select(self::TABLE, $where, $params, 'id DESC', '*', $page * $perpage, $perpage);
    }

    /**
     * Mark a revision as undone by another revision.
     *
     * @param int $id Revision that was undone.
     * @param int $byrevisionid Revision that undid it.
     */
    public static function mark_undone(int $id, int $byrevisionid): void {
        global $DB;
        $DB->set_field(self::TABLE, 'undoneby', $byrevisionid, ['id' => $id]);
    }

    /**
     * Replace the new text, format and hash of a revision with what the resolver really stored.
     *
     * @param int $id Revision id.
     * @param string|null $text Stored text; null keeps the revision text-free (redaction).
     * @param int $format Stored format.
     * @param string $hash Hash of the stored value.
     */
    public static function set_new(int $id, ?string $text, int $format, string $hash): void {
        global $DB;
        $DB->update_record(self::TABLE, (object) ['id' => $id, 'newtext' => $text, 'newformat' => $format, 'newhash' => $hash]);
    }

    /**
     * After a redaction, strip the text from every earlier revision of the same field, so the redacted
     * secret survives nowhere in the revision store. Hashes stay; those rows can no longer be rolled back.
     *
     * @param int $redactionid Id of the redaction revision.
     */
    public static function redact_earlier(int $redactionid): void {
        global $DB;
        $rev = self::get($redactionid);
        $DB->execute(
            "UPDATE {" . self::TABLE . "} SET oldtext = NULL, newtext = NULL, redacted = 1
              WHERE component = :component AND itemtype = :itemtype AND itemid = :itemid AND field = :field AND id < :id",
            ['component' => $rev->component, 'itemtype' => $rev->itemtype, 'itemid' => $rev->itemid,
                'field' => $rev->field, 'id' => $rev->id]
        );
    }

    /**
     * Remember the batch of the caller's newest API call, even when it recorded no revision.
     *
     * @param string $batchid Batch id.
     */
    public static function note_batch(string $batchid): void {
        global $USER;
        if (!empty($USER->id) && !isguestuser()) {
            set_user_preference(self::LASTBATCH_PREF, $batchid);
        }
    }

    /**
     * The batch of the caller's newest API call (see note_batch), falling back to the newest recorded batch.
     *
     * @param int $userid User id (the current user).
     * @return string|null
     */
    public static function newest_batch_for_user(int $userid): ?string {
        $noted = get_user_preferences(self::LASTBATCH_PREF, null, $userid);
        return is_string($noted) && $noted !== '' ? $noted : self::last_batch_for_user($userid);
    }

    /**
     * Whether a batch consists of undo writes (some revision of it undid another revision).
     *
     * @param string $batchid Batch id.
     * @return bool
     */
    public static function is_undo_batch(string $batchid): bool {
        global $DB;
        return $DB->record_exists_sql(
            "SELECT 1 FROM {" . self::TABLE . "} r WHERE r.batchid = :b
                AND EXISTS (SELECT 1 FROM {" . self::TABLE . "} u WHERE u.undoneby = r.id)",
            ['b' => $batchid]
        );
    }

    /**
     * Whether a batch has revisions and every one of them was undone already.
     *
     * @param string $batchid Batch id.
     * @return bool
     */
    public static function is_fully_undone(string $batchid): bool {
        global $DB;
        return $DB->record_exists(self::TABLE, ['batchid' => $batchid])
            && !$DB->record_exists_select(self::TABLE, 'batchid = :b AND (undoneby IS NULL OR undoneby = 0)', ['b' => $batchid]);
    }

    /**
     * Delete revisions matching a filter.
     *
     * @param array $filter Any of component, itemtype, itemid, batchid, courseid, olderthan.
     * @return int Number of rows deleted.
     */
    public static function purge(array $filter): int {
        global $DB;
        [$where, $params] = self::where($filter);
        $count = $DB->count_records_select(self::TABLE, $where, $params);
        $DB->delete_records_select(self::TABLE, $where, $params);
        return $count;
    }

    /**
     * Delete revisions older than a number of days.
     *
     * @param int $days Age in days; zero or less is a no-op.
     * @return int Number of rows deleted.
     */
    public static function prune_older_than(int $days): int {
        if ($days <= 0) {
            return 0;
        }
        return self::purge(['olderthan' => time() - $days * DAYSECS]);
    }

    /**
     * Newest batch id written by a user.
     *
     * @param int $userid User id.
     * @return string|null Batch id, or null if the user wrote none.
     */
    public static function last_batch_for_user(int $userid): ?string {
        global $DB;
        $rows = $DB->get_records(self::TABLE, ['userid' => $userid], 'timecreated DESC, id DESC', 'id, batchid', 0, 1);
        return $rows ? reset($rows)->batchid : null;
    }

    /**
     * Build a WHERE clause from a filter.
     *
     * @param array $filter Filter.
     * @return array [sql, params]
     * @throws \coding_exception On an unknown key.
     */
    private static function where(array $filter): array {
        $conds = ['1 = 1'];
        $params = [];
        foreach ($filter as $key => $value) {
            if ($key === 'olderthan') {
                $conds[] = 'timecreated < :olderthan';
                $params['olderthan'] = (int) $value;
            } else if (in_array($key, self::FILTER_KEYS, true)) {
                if ($value === null || is_array($value)) {
                    throw new \coding_exception("Revision filter value for $key must be a scalar.");
                }
                $conds[] = "$key = :$key";
                $params[$key] = $value;
            } else {
                throw new \coding_exception("Unknown revision filter key: $key");
            }
        }
        return [implode(' AND ', $conds), $params];
    }
}
