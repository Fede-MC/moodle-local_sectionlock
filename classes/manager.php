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
 * Storage and lookup of section locks.
 *
 * A lock is a (course section, role) pair: users holding that role in the course
 * cannot modify that section or the activities inside it.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manager {
    /** Default list of capabilities prevented inside activities of a locked section. */
    public const DEFAULT_CAPABILITIES = "moodle/course:manageactivities\n" .
        "moodle/course:activityvisibility\n" .
        "moodle/role:override\n" .
        "moodle/role:safeoverride\n" .
        "moodle/filter:manage\n" .
        "mod/book:edit\n" .
        "mod/data:managetemplates\n" .
        "mod/feedback:edititems\n" .
        "mod/folder:managefiles\n" .
        "mod/glossary:managecategories\n" .
        "mod/lesson:edit\n" .
        "mod/quiz:manage\n" .
        "mod/wiki:managewiki";

    /** @var array Per-request cache of course locks: courseid => [sectionid => [roleid => roleid]]. */
    protected static $locks = [];

    /** @var array Per-request cache of course sections: courseid => [sectionid => record]. */
    protected static $sections = [];

    /** @var array Per-request cache of decisions: "courseid:sectionid:userid" => bool. */
    protected static $decisions = [];

    /**
     * Clear the per-request caches.
     */
    public static function reset_caches(): void {
        self::$locks = [];
        self::$sections = [];
        self::$decisions = [];
    }

    /**
     * Locks configured for a course (not including the site-wide general section rule).
     *
     * @param int $courseid
     * @return array sectionid => [roleid => roleid]
     */
    public static function get_course_locks(int $courseid): array {
        global $DB;
        if (!array_key_exists($courseid, self::$locks)) {
            $locks = [];
            $records = $DB->get_records('local_sectionlock', ['courseid' => $courseid], '', 'id, sectionid, roleid');
            foreach ($records as $record) {
                $locks[(int)$record->sectionid][(int)$record->roleid] = (int)$record->roleid;
            }
            self::$locks[$courseid] = $locks;
        }
        return self::$locks[$courseid];
    }

    /**
     * Replace the locks of a course.
     *
     * @param int $courseid
     * @param array $locks sectionid => array of roleids
     */
    public static function set_course_locks(int $courseid, array $locks): void {
        global $DB, $USER;
        $validsections = $DB->get_records_menu('course_sections', ['course' => $courseid], '', 'id, section');
        $validroles = $DB->get_records_menu('role', null, '', 'id, shortname');

        $wanted = [];
        foreach ($locks as $sectionid => $roleids) {
            if (!isset($validsections[$sectionid])) {
                continue;
            }
            foreach ((array)$roleids as $roleid) {
                if (isset($validroles[$roleid])) {
                    $wanted[$sectionid . ':' . $roleid] = [(int)$sectionid, (int)$roleid];
                }
            }
        }

        $transaction = $DB->start_delegated_transaction();
        $existing = $DB->get_records('local_sectionlock', ['courseid' => $courseid]);
        foreach ($existing as $record) {
            $key = $record->sectionid . ':' . $record->roleid;
            if (isset($wanted[$key])) {
                unset($wanted[$key]);
            } else {
                $DB->delete_records('local_sectionlock', ['id' => $record->id]);
            }
        }
        $now = time();
        foreach ($wanted as [$sectionid, $roleid]) {
            $DB->insert_record('local_sectionlock', (object)[
                'courseid' => $courseid,
                'sectionid' => $sectionid,
                'roleid' => $roleid,
                'usermodified' => $USER->id ?? 0,
                'timecreated' => $now,
            ]);
        }
        $transaction->allow_commit();
        self::reset_caches();
    }

    /**
     * Roles that can never edit the general section (section 0) of any course.
     *
     * @return int[] roleid => roleid
     */
    public static function get_section0_roles(): array {
        $config = get_config('local_sectionlock', 'section0roles');
        $roles = [];
        if (!empty($config)) {
            foreach (explode(',', $config) as $roleid) {
                $roleid = (int)$roleid;
                if ($roleid > 0) {
                    $roles[$roleid] = $roleid;
                }
            }
        }
        return $roles;
    }

    /**
     * Whether anything could be locked in this course.
     *
     * @param int $courseid
     * @return bool
     */
    public static function course_has_locks(int $courseid): bool {
        return !empty(self::get_course_locks($courseid)) || !empty(self::get_section0_roles());
    }

    /**
     * Capabilities that are prevented inside the activities of a locked section.
     * Only capabilities that exist on this site are returned.
     *
     * @return string[]
     */
    public static function get_capabilities(): array {
        $config = get_config('local_sectionlock', 'capabilities');
        if ($config === false || $config === null) {
            $config = self::DEFAULT_CAPABILITIES;
        }
        $caps = [];
        foreach (preg_split('/[\s,]+/', (string)$config) as $cap) {
            $cap = trim($cap);
            if ($cap !== '' && get_capability_info($cap)) {
                $caps[$cap] = $cap;
            }
        }
        return array_values($caps);
    }

    /**
     * All sections of a course, keyed by id.
     *
     * @param int $courseid
     * @return \stdClass[]
     */
    public static function get_course_sections(int $courseid): array {
        global $DB;
        if (!array_key_exists($courseid, self::$sections)) {
            self::$sections[$courseid] = $DB->get_records('course_sections', ['course' => $courseid], 'section ASC');
        }
        return self::$sections[$courseid];
    }

    /**
     * Get a section record by id.
     *
     * @param int $sectionid
     * @return \stdClass|null
     */
    public static function get_section(int $sectionid): ?\stdClass {
        global $DB;
        foreach (self::$sections as $sections) {
            if (isset($sections[$sectionid])) {
                return $sections[$sectionid];
            }
        }
        $courseid = $DB->get_field('course_sections', 'course', ['id' => $sectionid]);
        if (!$courseid) {
            return null;
        }
        $sections = self::get_course_sections((int)$courseid);
        return $sections[$sectionid] ?? null;
    }

    /**
     * Get a section record by course and section number.
     *
     * @param int $courseid
     * @param int $sectionnum
     * @return \stdClass|null
     */
    public static function get_section_by_number(int $courseid, int $sectionnum): ?\stdClass {
        foreach (self::get_course_sections($courseid) as $section) {
            if ((int)$section->section === $sectionnum) {
                return $section;
            }
        }
        return null;
    }

    /**
     * Get the section that contains a course module.
     *
     * @param int $cmid
     * @return \stdClass|null
     */
    public static function get_cm_section(int $cmid): ?\stdClass {
        global $DB;
        $sectionid = $DB->get_field('course_modules', 'section', ['id' => $cmid]);
        if (!$sectionid) {
            return null;
        }
        return self::get_section((int)$sectionid);
    }

    /**
     * Sections can be delegated to a module (subsections, Moodle 4.5+). Those inherit
     * the lock of the section that holds the module, so walk up to the real section.
     *
     * @param \stdClass $section
     * @return \stdClass
     */
    public static function resolve_section(\stdClass $section): \stdClass {
        global $DB;
        $depth = 0;
        while (
            !empty($section->component) && !empty($section->itemid) && strpos($section->component, 'mod_') === 0
                && $depth < 10
        ) {
            $modname = substr($section->component, 4);
            $sql = "SELECT cm.section
                      FROM {course_modules} cm
                      JOIN {modules} m ON m.id = cm.module
                     WHERE m.name = :modname AND cm.instance = :instance AND cm.course = :courseid";
            $parentid = $DB->get_field_sql($sql, [
                'modname' => $modname,
                'instance' => $section->itemid,
                'courseid' => $section->course,
            ]);
            if (!$parentid) {
                break;
            }
            $parent = self::get_section((int)$parentid);
            if (!$parent || $parent->id == $section->id) {
                break;
            }
            $section = $parent;
            $depth++;
        }
        return $section;
    }

    /**
     * Roles locked out of a section (already resolved with {@see resolve_section()}).
     *
     * @param \stdClass $section
     * @return int[] roleid => roleid
     */
    public static function get_locked_roles(\stdClass $section): array {
        $locks = self::get_course_locks((int)$section->course);
        $roles = $locks[(int)$section->id] ?? [];
        if ((int)$section->section === 0) {
            $roles += self::get_section0_roles();
        }
        return $roles;
    }

    /**
     * Whether a user is locked out of a section.
     *
     * @param \stdClass $section course_sections record (delegated sections are resolved here)
     * @param int|null $userid defaults to the current user
     * @return bool
     */
    public static function is_locked_for_user(\stdClass $section, ?int $userid = null): bool {
        global $USER;
        $userid = $userid ?? (int)$USER->id;
        if (empty($userid) || isguestuser($userid)) {
            return false;
        }
        $section = self::resolve_section($section);
        $key = $section->course . ':' . $section->id . ':' . $userid;
        if (array_key_exists($key, self::$decisions)) {
            return self::$decisions[$key];
        }

        $decision = false;
        $lockedroles = self::get_locked_roles($section);
        if ($lockedroles) {
            $context = \context_course::instance((int)$section->course, IGNORE_MISSING);
            if ($context && !has_capability('local/sectionlock:bypass', $context, $userid)) {
                $decision = (bool)array_intersect_key(self::get_user_roleids($context, $userid), $lockedroles);
            }
        }
        self::$decisions[$key] = $decision;
        return $decision;
    }

    /**
     * Role ids a user holds in a course context (including inherited ones and "Switch role to").
     *
     * @param \context_course $context
     * @param int $userid
     * @return int[] roleid => roleid
     */
    public static function get_user_roleids(\context_course $context, int $userid): array {
        global $USER;
        if ($userid == $USER->id && !empty($USER->access['rsw'])) {
            foreach ($USER->access['rsw'] as $path => $roleid) {
                if ($path === $context->path || strpos($context->path . '/', $path . '/') === 0) {
                    return [(int)$roleid => (int)$roleid];
                }
            }
        }
        $roleids = [];
        foreach (get_user_roles($context, $userid, true) as $ra) {
            $roleids[(int)$ra->roleid] = (int)$ra->roleid;
        }
        return $roleids;
    }

    /**
     * Sections of a course the user is locked out of.
     *
     * @param int $courseid
     * @param int|null $userid
     * @return array sectionid => section number
     */
    public static function get_user_locked_sections(int $courseid, ?int $userid = null): array {
        if (!self::course_has_locks($courseid)) {
            return [];
        }
        $result = [];
        foreach (self::get_course_sections($courseid) as $section) {
            if (self::is_locked_for_user($section, $userid)) {
                $result[(int)$section->id] = (int)$section->section;
            }
        }
        return $result;
    }

    /**
     * Message shown to someone who tries to change a section they cannot edit.
     *
     * @return string plain text
     */
    public static function get_locked_message(): string {
        $message = trim((string)get_config('local_sectionlock', 'lockedmessage'));
        if ($message === '') {
            $message = get_string('lockedmessagedefault', 'local_sectionlock');
        }
        return $message;
    }

    /**
     * Label shown next to sections a user cannot edit.
     *
     * @return string plain text
     */
    public static function get_badge_text(): string {
        $text = trim((string)get_config('local_sectionlock', 'badgetext'));
        if ($text === '') {
            $text = get_string('lockedbadge', 'local_sectionlock');
        }
        return $text;
    }

    /**
     * Text shown when the pointer is over the label of a section a user cannot edit.
     *
     * @return string plain text
     */
    public static function get_tooltip_text(): string {
        $text = trim((string)get_config('local_sectionlock', 'tooltiptext'));
        if ($text === '') {
            $text = get_string('lockedtooltip', 'local_sectionlock');
        }
        return $text;
    }

    /**
     * Remove all data linked to a course.
     *
     * @param int $courseid
     */
    public static function delete_course_data(int $courseid): void {
        global $DB;
        $DB->delete_records('local_sectionlock', ['courseid' => $courseid]);
        $DB->delete_records('local_sectionlock_ovr', ['courseid' => $courseid]);
        $DB->delete_records('local_sectionlock_snap', ['courseid' => $courseid]);
        self::reset_caches();
    }
}
