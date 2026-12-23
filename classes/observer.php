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

namespace local_sectionlock;

/**
 * Event observers: keep activity overrides and stored locks consistent.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Something changed in the activities of a course.
     *
     * @param \core\event\base $event
     */
    public static function course_changed(\core\event\base $event): void {
        self::safe_sync((int)$event->courseid);
    }

    /**
     * A section changed: undo the change if a locked role made it, then sync.
     *
     * @param \core\event\course_section_updated $event
     */
    public static function course_section_updated(\core\event\course_section_updated $event): void {
        try {
            safety_net::section_updated((int)$event->objectid, (int)$event->userid);
        } catch (\Throwable $e) {
            debugging('local_sectionlock: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        self::safe_sync((int)$event->courseid);
    }

    /**
     * An activity was created: move it out of a section the creator cannot edit, then sync.
     *
     * @param \core\event\course_module_created $event
     */
    public static function course_module_created(\core\event\course_module_created $event): void {
        try {
            safety_net::relocate((int)$event->courseid, [(int)$event->objectid], (int)$event->userid);
        } catch (\Throwable $e) {
            debugging('local_sectionlock: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        try {
            protection::course_module_created((int)$event->courseid, (int)$event->objectid, (int)$event->userid);
        } catch (\Throwable $e) {
            debugging('local_sectionlock: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        self::safe_sync((int)$event->courseid);
    }

    /**
     * A course was restored (new course or merged into an existing one).
     *
     * @param \core\event\course_restored $event
     */
    public static function course_restored(\core\event\course_restored $event): void {
        try {
            override_sync::adopt_restored((int)$event->courseid);
        } catch (\Throwable $e) {
            debugging('local_sectionlock: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        self::safe_sync((int)$event->courseid);
    }

    /**
     * A section was deleted: forget its locks.
     *
     * @param \core\event\course_section_deleted $event
     */
    public static function course_section_deleted(\core\event\course_section_deleted $event): void {
        global $DB;
        $DB->delete_records('local_sectionlock', ['sectionid' => $event->objectid]);
        $DB->delete_records('local_sectionlock_snap', ['sectionid' => $event->objectid]);
        manager::reset_caches();
        self::safe_sync((int)$event->courseid);
    }

    /**
     * A course was deleted: forget everything about it.
     *
     * @param \core\event\course_deleted $event
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        manager::delete_course_data((int)$event->objectid);
        protection::delete_course_data((int)$event->objectid);
    }

    /**
     * A role was deleted: forget its locks (its overrides are deleted by core).
     *
     * @param \core\event\role_deleted $event
     */
    public static function role_deleted(\core\event\role_deleted $event): void {
        global $DB;
        $DB->delete_records('local_sectionlock', ['roleid' => $event->objectid]);
        $DB->delete_records('local_sectionlock_ovr', ['roleid' => $event->objectid]);
        manager::reset_caches();
    }

    /**
     * A role definition changed at site or category level: the "Allow" overrides of the
     * "Activity manager" role depend on what the locked roles have, so sync again soon.
     *
     * @param \core\event\base $event capability_assigned or capability_unassigned
     */
    public static function role_capability_changed(\core\event\base $event): void {
        global $CFG;
        if (during_initial_install() || !empty($CFG->upgraderunning)) {
            // The upgrade step and the daily full pass take care of it.
            return;
        }
        if (!get_config('local_sectionlock', 'version')) {
            // The plugin is being uninstalled (Moodle removes its capabilities last): queue nothing (1.3.3).
            return;
        }
        try {
            $context = $event->get_context();
            if ($context && in_array((int)$context->contextlevel, [CONTEXT_SYSTEM, CONTEXT_COURSECAT], true)) {
                \core\task\manager::queue_adhoc_task(new task\sync_overrides_adhoc(), true);
            }
        } catch (\Throwable $e) {
            debugging('local_sectionlock: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Sync a course without ever breaking the operation that triggered the event.
     *
     * @param int $courseid
     */
    protected static function safe_sync(int $courseid): void {
        if (empty($courseid) || $courseid == SITEID) {
            return;
        }
        try {
            override_sync::sync_course($courseid);
        } catch (\Throwable $e) {
            debugging('local_sectionlock: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
