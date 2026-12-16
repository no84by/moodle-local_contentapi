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

/**
 * Privacy provider for local_contentapi.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_contentapi\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider: revisions record who changed course text.
 *
 * Erasure sets userid to 0 and keeps the content (audit trail).
 *
 * @package    local_contentapi
 * @copyright  2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /** @var string Revision table. */
    private const TABLE = 'local_contentapi_revision';

    /**
     * SQL condition for rows that belong to the system context: site-level items or a course that is gone.
     *
     * @return string
     */
    private static function system_condition(): string {
        return "(courseid = 0 OR courseid NOT IN (SELECT instanceid FROM {context} WHERE contextlevel = "
            . CONTEXT_COURSE . "))";
    }

    /**
     * Describe the stored data.
     *
     * @param collection $collection The collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(self::TABLE, [
            'userid' => 'privacy:metadata:local_contentapi_revision:userid',
            'oldtext' => 'privacy:metadata:local_contentapi_revision:oldtext',
            'newtext' => 'privacy:metadata:local_contentapi_revision:newtext',
            'pointers' => 'privacy:metadata:local_contentapi_revision:pointers',
            'reason' => 'privacy:metadata:local_contentapi_revision:reason',
            'timecreated' => 'privacy:metadata:local_contentapi_revision:timecreated',
        ], 'privacy:metadata:local_contentapi_revision');
        $collection->add_user_preference('local_contentapi_lastbatch', 'privacy:metadata:preference:lastbatch');
        return $collection;
    }

    /**
     * Export the user's preferences.
     *
     * @param int $userid User id.
     */
    public static function export_user_preferences(int $userid): void {
        $value = get_user_preferences('local_contentapi_lastbatch', null, $userid);
        if ($value !== null) {
            writer::export_user_preference(
                'local_contentapi',
                'local_contentapi_lastbatch',
                $value,
                get_string('privacy:preference:lastbatch', 'local_contentapi')
            );
        }
    }

    /**
     * Course contexts holding revisions by the user.
     *
     * @param int $userid User id.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            "SELECT ctx.id
               FROM {context} ctx
               JOIN {" . self::TABLE . "} r ON r.courseid = ctx.instanceid
              WHERE ctx.contextlevel = :level AND r.userid = :userid",
            ['level' => CONTEXT_COURSE, 'userid' => $userid]
        );
        $contextlist->add_from_sql(
            "SELECT ctx.id
               FROM {context} ctx
              WHERE ctx.contextlevel = :syslevel
                AND EXISTS (SELECT 1 FROM {" . self::TABLE . "} WHERE userid = :sysuserid AND " . self::system_condition() . ")",
            ['syslevel' => CONTEXT_SYSTEM, 'sysuserid' => $userid]
        );
        return $contextlist;
    }

    /**
     * Users with revisions in a course context.
     *
     * @param userlist $userlist The userlist to fill.
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            $userlist->add_from_sql(
                'userid',
                "SELECT userid FROM {" . self::TABLE . "} WHERE userid > 0 AND " . self::system_condition(),
                []
            );
        } else if ($context->contextlevel == CONTEXT_COURSE) {
            $userlist->add_from_sql(
                'userid',
                "SELECT userid FROM {" . self::TABLE . "} WHERE courseid = :courseid AND userid > 0",
                ['courseid' => $context->instanceid]
            );
        }
    }

    /**
     * Export the user's revisions.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                $rows = $DB->get_records_select(
                    self::TABLE,
                    'userid = :userid AND ' . self::system_condition(),
                    ['userid' => $userid],
                    'id ASC'
                );
            } else if ($context->contextlevel == CONTEXT_COURSE) {
                $rows = $DB->get_records(self::TABLE, ['userid' => $userid, 'courseid' => $context->instanceid], 'id ASC');
            } else {
                continue;
            }
            if (!$rows) {
                continue;
            }
            $out = [];
            foreach ($rows as $r) {
                $out[] = (object) [
                    'component' => $r->component,
                    'itemtype' => $r->itemtype,
                    'itemid' => $r->itemid,
                    'field' => $r->field,
                    'oldtext' => $r->oldtext,
                    'newtext' => $r->newtext,
                    'reason' => $r->reason,
                    'timecreated' => \core_privacy\local\request\transform::datetime($r->timecreated),
                ];
            }
            $path = [get_string('privacy:path:revisions', 'local_contentapi')];
            writer::with_context($context)->export_data($path, (object) ['revisions' => $out]);
        }
    }

    /**
     * Anonymise all users' revisions in a context.
     *
     * @param \context $context The context.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            $DB->execute("UPDATE {" . self::TABLE . "} SET userid = 0 WHERE " . self::system_condition());
        } else if ($context->contextlevel == CONTEXT_COURSE) {
            $DB->set_field(self::TABLE, 'userid', 0, ['courseid' => $context->instanceid]);
        }
    }

    /**
     * Anonymise one user's revisions in the approved contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                $DB->execute(
                    "UPDATE {" . self::TABLE . "} SET userid = 0 WHERE userid = :userid AND " . self::system_condition(),
                    ['userid' => $userid]
                );
            } else if ($context->contextlevel == CONTEXT_COURSE) {
                $DB->set_field(self::TABLE, 'userid', 0, ['userid' => $userid, 'courseid' => $context->instanceid]);
            }
        }
    }

    /**
     * Anonymise several users' revisions in a context.
     *
     * @param approved_userlist $userlist Approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        if (!$userlist->get_userids()) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            $where = self::system_condition();
        } else if ($context->contextlevel == CONTEXT_COURSE) {
            $where = 'courseid = :courseid';
            $params['courseid'] = $context->instanceid;
        } else {
            return;
        }
        $DB->execute("UPDATE {" . self::TABLE . "} SET userid = 0 WHERE $where AND userid $insql", $params);
    }
}
