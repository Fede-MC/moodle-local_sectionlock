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
 * Keeps capability overrides in the activities of locked sections.
 *
 * Activities do have a context, so for every activity inside a locked section the
 * locked roles get a "Prevent" override on the configured capabilities. That makes
 * Moodle itself hide the editing menu of those activities and refuse to edit them
 * (settings, delete, hide, move, and editing inside the activity such as quiz questions
 * or book chapters). Every override created is recorded so it can be reverted exactly.
 *
 * Since 1.3.1 the "Activity manager" role (see {@see protection::get_activity_manager_roleid()})
 * gets an "Allow" override in those same activities, on the configured capabilities that the
 * locked roles of the section normally have. Moodle grants a capability when any of a user's
 * roles allows it, so a teacher who also holds that role (in the course, the category or the
 * whole site) keeps editing the activities of locked sections, while the other teachers stay
 * locked. The role never gets more than what the locked teacher roles have.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class override_sync {
    /**
     * Bring the overrides of one course in line with its locks.
     *
     * @param int $courseid
     */
    public static function sync_course(int $courseid): void {
        global $DB;

        manager::reset_caches();
        safety_net::sync_snapshots($courseid);
        $tracked = $DB->get_records('local_sectionlock_ovr', ['courseid' => $courseid]);
        if (!$tracked && !manager::course_has_locks($courseid)) {
            return;
        }

        $desired = self::compute_desired($courseid);
        $trackedkeys = [];
        foreach ($tracked as $record) {
            $key = self::key((int)$record->cmid, (int)$record->roleid, $record->capability);
            if (isset($trackedkeys[$key])) {
                $DB->delete_records('local_sectionlock_ovr', ['id' => $record->id]);
                continue;
            }
            $trackedkeys[$key] = $record;
        }

        foreach ($trackedkeys as $key => $record) {
            if (!isset($desired[$key])) {
                self::revert($record);
            } else if ((int)$record->permission !== $desired[$key][3]) {
                // Same activity, role and capability, but the plugin now wants the other permission.
                self::revert($record);
                unset($trackedkeys[$key]);
            } else {
                self::ensure($record);
            }
        }
        foreach ($desired as $key => [$cmid, $roleid, $capability, $permission]) {
            if (!isset($trackedkeys[$key])) {
                self::apply($courseid, $cmid, $roleid, $capability, $permission);
            }
        }
    }

    /**
     * Sync every course that has (or had) locks.
     *
     * @param \progress_trace|null $trace
     * @param int $changedsince if set, only courses whose content changed since this time
     *     (the event observers already keep the others in line)
     */
    public static function sync_all(?\progress_trace $trace = null, int $changedsince = 0): void {
        global $DB;
        if ($changedsince > 0) {
            // A course's cacherev is moved to the current time whenever its sections or activities change.
            $courseids = $DB->get_fieldset_select(
                'course',
                'id',
                'id <> :siteid AND cacherev >= :since',
                ['siteid' => SITEID, 'since' => $changedsince]
            );
            if (!manager::get_section0_roles()) {
                $withlocks = array_unique(array_merge(
                    $DB->get_fieldset_sql('SELECT DISTINCT courseid FROM {local_sectionlock}'),
                    $DB->get_fieldset_sql('SELECT DISTINCT courseid FROM {local_sectionlock_ovr}')
                ));
                $courseids = array_intersect($courseids, $withlocks);
            }
        } else if (manager::get_section0_roles()) {
            $courseids = $DB->get_fieldset_select('course', 'id', 'id <> :siteid', ['siteid' => SITEID]);
        } else {
            $courseids = array_unique(array_merge(
                $DB->get_fieldset_sql('SELECT DISTINCT courseid FROM {local_sectionlock}'),
                $DB->get_fieldset_sql('SELECT DISTINCT courseid FROM {local_sectionlock_ovr}')
            ));
        }
        foreach ($courseids as $courseid) {
            try {
                self::sync_course((int)$courseid);
            } catch (\Throwable $e) {
                if ($trace) {
                    $trace->output("Course {$courseid}: " . $e->getMessage());
                }
            }
        }
        if ($trace) {
            $trace->output('Courses checked: ' . count($courseids));
        }
    }

    /**
     * Overrides that should exist in a course.
     *
     * @param int $courseid
     * @return array key => [cmid, roleid, capability, permission]
     */
    public static function compute_desired(int $courseid): array {
        global $DB;
        $capabilities = manager::get_capabilities();
        if (!$capabilities) {
            return [];
        }
        $sections = manager::get_course_sections($courseid);
        $rolesbysection = [];
        foreach ($sections as $section) {
            $resolved = manager::resolve_section($section);
            $roles = manager::get_locked_roles($resolved);
            if ($roles) {
                $rolesbysection[(int)$section->id] = $roles;
            }
        }
        if (!$rolesbysection) {
            return [];
        }

        $allowbysection = self::compute_manager_allows($courseid, $rolesbysection, $capabilities);
        $managerroleid = protection::get_activity_manager_roleid();

        $desired = [];
        $cms = $DB->get_records('course_modules', ['course' => $courseid], '', 'id, section, deletioninprogress');
        foreach ($cms as $cm) {
            $cmid = (int)$cm->id;
            $sectionid = (int)$cm->section;
            if (!empty($cm->deletioninprogress) || empty($rolesbysection[$sectionid])) {
                continue;
            }
            foreach ($rolesbysection[$sectionid] as $roleid) {
                foreach ($capabilities as $capability) {
                    $desired[self::key($cmid, $roleid, $capability)] = [$cmid, $roleid, $capability, CAP_PREVENT];
                }
            }
            foreach ($allowbysection[$sectionid] ?? [] as $capability) {
                $desired[self::key($cmid, $managerroleid, $capability)] = [$cmid, $managerroleid, $capability, CAP_ALLOW];
            }
        }
        return $desired;
    }

    /**
     * Capabilities the "Activity manager" role gets back in the activities of each locked section:
     * the configured capabilities that at least one locked role of that section has in the course.
     *
     * @param int $courseid
     * @param array $rolesbysection sectionid => [roleid => roleid]
     * @param string[] $capabilities configured capabilities
     * @return array sectionid => [capability => capability]
     */
    protected static function compute_manager_allows(int $courseid, array $rolesbysection, array $capabilities): array {
        $managerroleid = protection::get_activity_manager_roleid();
        $coursecontext = \context_course::instance($courseid, IGNORE_MISSING);
        if (!$managerroleid || !$coursecontext) {
            return [];
        }
        $rolecaps = [];
        $result = [];
        foreach ($rolesbysection as $sectionid => $roles) {
            if (isset($roles[$managerroleid])) {
                // The role itself was locked out of this section on purpose.
                continue;
            }
            $allow = [];
            foreach ($roles as $roleid) {
                if (!isset($rolecaps[$roleid])) {
                    $rolecaps[$roleid] = role_context_capabilities($roleid, $coursecontext);
                }
                foreach ($capabilities as $capability) {
                    if (isset($rolecaps[$roleid][$capability]) && (int)$rolecaps[$roleid][$capability] === CAP_ALLOW) {
                        $allow[$capability] = $capability;
                    }
                }
            }
            if ($allow) {
                $result[$sectionid] = $allow;
            }
        }
        return $result;
    }

    /**
     * After a restore, recognise overrides that this plugin created in the original course.
     *
     * A backup carries the activity overrides, so a restored copy of a locked activity
     * arrives with "Prevent" on every configured capability. When a role has exactly
     * that full set, it is adopted as ours so that the next sync keeps or removes it
     * like any other.
     *
     * @param int $courseid
     */
    public static function adopt_restored(int $courseid): void {
        global $DB;
        $capabilities = manager::get_capabilities();
        if (!$capabilities) {
            return;
        }
        [$capsql, $capparams] = $DB->get_in_or_equal($capabilities, SQL_PARAMS_NAMED, 'cap');
        $sql = "SELECT rc.id, cm.id AS cmid, rc.roleid, rc.capability
                  FROM {course_modules} cm
                  JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :level
                  JOIN {role_capabilities} rc ON rc.contextid = ctx.id
                 WHERE cm.course = :courseid AND rc.permission = :prevent AND rc.capability {$capsql}";
        $params = $capparams + ['level' => CONTEXT_MODULE, 'courseid' => $courseid, 'prevent' => CAP_PREVENT];
        $found = [];
        foreach ($DB->get_records_sql($sql, $params) as $record) {
            $found[$record->cmid . ':' . $record->roleid][$record->capability] = true;
        }
        $tracked = [];
        foreach ($DB->get_records('local_sectionlock_ovr', ['courseid' => $courseid], '', 'id, cmid, roleid, capability') as $r) {
            $tracked[self::key((int)$r->cmid, (int)$r->roleid, $r->capability)] = true;
        }
        $now = time();
        $lockedcms = [];
        foreach ($found as $cmrole => $caps) {
            if (count($caps) !== count($capabilities)) {
                continue;
            }
            [$cmid, $roleid] = array_map('intval', explode(':', $cmrole));
            foreach ($capabilities as $capability) {
                if (isset($tracked[self::key($cmid, $roleid, $capability)])) {
                    continue;
                }
                $DB->insert_record('local_sectionlock_ovr', (object)[
                    'courseid' => $courseid,
                    'cmid' => $cmid,
                    'roleid' => $roleid,
                    'capability' => $capability,
                    'prevpermission' => null,
                    'permission' => CAP_PREVENT,
                    'timecreated' => $now,
                ]);
                $tracked[self::key($cmid, $roleid, $capability)] = true;
            }
            $lockedcms[$cmid] = true;
        }

        // The "Activity manager" role's "Allow" overrides in those same activities (1.3.1).
        $managerroleid = protection::get_activity_manager_roleid();
        if (!$managerroleid || empty($lockedcms)) {
            return;
        }
        $sql = "SELECT rc.id, cm.id AS cmid, rc.capability
                  FROM {course_modules} cm
                  JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :level
                  JOIN {role_capabilities} rc ON rc.contextid = ctx.id
                 WHERE cm.course = :courseid AND rc.roleid = :roleid AND rc.permission = :allow
                       AND rc.capability {$capsql}";
        $params = $capparams + ['level' => CONTEXT_MODULE, 'courseid' => $courseid, 'roleid' => $managerroleid,
            'allow' => CAP_ALLOW];
        foreach ($DB->get_records_sql($sql, $params) as $record) {
            $cmid = (int)$record->cmid;
            if (empty($lockedcms[$cmid]) || isset($tracked[self::key($cmid, $managerroleid, $record->capability)])) {
                continue;
            }
            $DB->insert_record('local_sectionlock_ovr', (object)[
                'courseid' => $courseid,
                'cmid' => $cmid,
                'roleid' => $managerroleid,
                'capability' => $record->capability,
                'prevpermission' => null,
                'permission' => CAP_ALLOW,
                'timecreated' => $now,
            ]);
        }
    }

    /**
     * Revert every override created by the plugin (used on uninstall).
     */
    public static function revert_all(): void {
        global $DB;
        $records = $DB->get_recordset('local_sectionlock_ovr');
        foreach ($records as $record) {
            self::revert($record);
        }
        $records->close();
    }

    /**
     * Key of an override.
     *
     * @param int $cmid
     * @param int $roleid
     * @param string $capability
     * @return string
     */
    protected static function key(int $cmid, int $roleid, string $capability): string {
        return $cmid . ':' . $roleid . ':' . $capability;
    }

    /**
     * Create one override and record it.
     *
     * @param int $courseid
     * @param int $cmid
     * @param int $roleid
     * @param string $capability
     * @param int $permission CAP_PREVENT for a locked role, CAP_ALLOW for the "Activity manager" role
     */
    protected static function apply(int $courseid, int $cmid, int $roleid, string $capability, int $permission): void {
        global $DB;
        $context = \context_module::instance($cmid, IGNORE_MISSING);
        if (!$context) {
            return;
        }
        $existing = $DB->get_record(
            'role_capabilities',
            ['contextid' => $context->id, 'roleid' => $roleid, 'capability' => $capability]
        );
        $previous = $existing ? (int)$existing->permission : null;
        if ($permission === CAP_ALLOW && $previous !== null && $previous !== CAP_ALLOW) {
            // Someone set "Prevent" or "Prohibit" for this role in this activity on purpose: keep it.
            return;
        }
        if ($previous !== $permission) {
            assign_capability($capability, $permission, $roleid, $context->id, true);
        }
        $DB->insert_record('local_sectionlock_ovr', (object)[
            'courseid' => $courseid,
            'cmid' => $cmid,
            'roleid' => $roleid,
            'capability' => $capability,
            'prevpermission' => $previous,
            'permission' => $permission,
            'timecreated' => time(),
        ]);
    }

    /**
     * Make sure a recorded override is still in place.
     *
     * @param \stdClass $record
     */
    protected static function ensure(\stdClass $record): void {
        global $DB;
        $context = \context_module::instance((int)$record->cmid, IGNORE_MISSING);
        if (!$context) {
            $DB->delete_records('local_sectionlock_ovr', ['id' => $record->id]);
            return;
        }
        $permission = (int)$record->permission;
        $current = $DB->get_field(
            'role_capabilities',
            'permission',
            ['contextid' => $context->id, 'roleid' => $record->roleid, 'capability' => $record->capability]
        );
        if ($current !== false && (int)$current === $permission) {
            return;
        }
        if ($permission === CAP_ALLOW && $current !== false) {
            // Someone changed the "Activity manager" override by hand: respect it and forget ours.
            $DB->delete_records('local_sectionlock_ovr', ['id' => $record->id]);
            return;
        }
        assign_capability($record->capability, $permission, (int)$record->roleid, $context->id, true);
    }

    /**
     * Undo one recorded override, restoring what was there before.
     *
     * @param \stdClass $record
     */
    protected static function revert(\stdClass $record): void {
        global $DB;
        $permission = isset($record->permission) ? (int)$record->permission : CAP_PREVENT;
        $context = \context_module::instance((int)$record->cmid, IGNORE_MISSING);
        if ($context) {
            $current = $DB->get_field(
                'role_capabilities',
                'permission',
                ['contextid' => $context->id, 'roleid' => $record->roleid, 'capability' => $record->capability]
            );
            // Only touch it if it is still the override the plugin set.
            if ($current !== false && (int)$current === $permission) {
                if ($record->prevpermission === null) {
                    unassign_capability($record->capability, (int)$record->roleid, $context->id);
                } else if ((int)$record->prevpermission !== $permission) {
                    assign_capability(
                        $record->capability,
                        (int)$record->prevpermission,
                        (int)$record->roleid,
                        $context->id,
                        true
                    );
                }
            }
        }
        $DB->delete_records('local_sectionlock_ovr', ['id' => $record->id]);
    }
}
