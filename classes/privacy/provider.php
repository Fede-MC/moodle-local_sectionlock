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

namespace local_sectionlock\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider: the plugin only records who configured a lock.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the stored data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_sectionlock', [
            'courseid' => 'privacy:metadata:local_sectionlock:courseid',
            'sectionid' => 'privacy:metadata:local_sectionlock:sectionid',
            'roleid' => 'privacy:metadata:local_sectionlock:roleid',
            'usermodified' => 'privacy:metadata:local_sectionlock:usermodified',
            'timecreated' => 'privacy:metadata:local_sectionlock:timecreated',
        ], 'privacy:metadata:local_sectionlock');
        // Notices about undone changes are sent with the core messaging system, which stores them.
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        return $collection;
    }

    /**
     * Contexts where the user configured locks.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $sql = "SELECT ctx.id
                  FROM {local_sectionlock} sl
                  JOIN {context} ctx ON ctx.instanceid = sl.courseid AND ctx.contextlevel = :level
                 WHERE sl.usermodified = :userid";
        $contextlist->add_from_sql($sql, ['level' => CONTEXT_COURSE, 'userid' => $userid]);
        return $contextlist;
    }

    /**
     * Users who configured locks in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_course) {
            return;
        }
        $userlist->add_from_sql(
            'usermodified',
            "SELECT usermodified FROM {local_sectionlock} WHERE courseid = :courseid",
            ['courseid' => $context->instanceid]
        );
    }

    /**
     * Export the locks the user configured.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_course) {
                continue;
            }
            $records = $DB->get_records('local_sectionlock', ['courseid' => $context->instanceid, 'usermodified' => $userid]);
            $data = [];
            foreach ($records as $record) {
                $data[] = (object)[
                    'sectionid' => $record->sectionid,
                    'roleid' => $record->roleid,
                    'timecreated' => \core_privacy\local\request\transform::datetime($record->timecreated),
                ];
            }
            if ($data) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_sectionlock')],
                    (object)['locks' => $data]
                );
            }
        }
    }

    /**
     * Locks belong to the course, so only the reference to the user is removed.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context instanceof \context_course) {
            $DB->set_field('local_sectionlock', 'usermodified', 0, ['courseid' => $context->instanceid]);
        }
    }

    /**
     * Remove the reference to the user in the given contexts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_course) {
                $DB->set_field(
                    'local_sectionlock',
                    'usermodified',
                    0,
                    ['courseid' => $context->instanceid, 'usermodified' => $userid]
                );
            }
        }
    }

    /**
     * Remove the reference to several users in one context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $context = $userlist->get_context();
        if (!$context instanceof \context_course) {
            return;
        }
        foreach ($userlist->get_userids() as $userid) {
            $DB->set_field(
                'local_sectionlock',
                'usermodified',
                0,
                ['courseid' => $context->instanceid, 'usermodified' => $userid]
            );
        }
    }
}
