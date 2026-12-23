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
 * Last line of defence for changes that reach a locked section by a path the
 * request guard does not know (for example a third-party plugin page).
 *
 * The plugin prevents changes wherever Moodle lets it. This class only acts after
 * the fact: it keeps the last approved state of each locked section, puts it back
 * when someone with a locked role changes it, moves activities that a locked role
 * added to a locked section into a section they can edit, and tells the user.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class safety_net {
    /** @var string[] Section fields kept in the snapshot. */
    public const FIELDS = ['name', 'summary', 'summaryformat', 'visible', 'availability'];

    /** @var bool True while this class changes a course itself, so its own events are ignored. */
    protected static $busy = false;

    /**
     * Whether this class is changing a course right now.
     *
     * @return bool
     */
    public static function is_busy(): bool {
        return self::$busy;
    }

    /**
     * Whether a section is locked for at least one role.
     *
     * @param \stdClass $section
     * @return bool
     */
    public static function section_is_locked(\stdClass $section): bool {
        return (bool)manager::get_locked_roles(manager::resolve_section($section));
    }

    /**
     * Store the current state of a section as its approved state.
     *
     * @param \stdClass $section course_sections record
     * @param bool $overwrite replace an existing snapshot
     */
    public static function snapshot(\stdClass $section, bool $overwrite = true): void {
        global $DB;
        $existing = $DB->get_record('local_sectionlock_snap', ['sectionid' => $section->id]);
        if ($existing && !$overwrite) {
            return;
        }
        $record = (object)[
            'courseid' => (int)$section->course,
            'sectionid' => (int)$section->id,
            'timemodified' => time(),
        ];
        foreach (self::FIELDS as $field) {
            $record->$field = $section->$field ?? null;
        }
        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record('local_sectionlock_snap', $record);
        } else {
            $DB->insert_record('local_sectionlock_snap', $record);
        }
    }

    /**
     * Keep one snapshot per locked section of a course, and none for the others.
     *
     * @param int $courseid
     */
    public static function sync_snapshots(int $courseid): void {
        global $DB;
        $snapshots = $DB->get_records_menu('local_sectionlock_snap', ['courseid' => $courseid], '', 'sectionid, id');
        foreach (manager::get_course_sections($courseid) as $section) {
            if (self::section_is_locked($section)) {
                if (!isset($snapshots[$section->id])) {
                    self::snapshot($section, false);
                }
                unset($snapshots[$section->id]);
            }
        }
        if ($snapshots) {
            $DB->delete_records_list('local_sectionlock_snap', 'id', array_values($snapshots));
        }
    }

    /**
     * A section was updated. Put it back if a locked role changed it, otherwise
     * take the new state as approved.
     *
     * @param int $sectionid
     * @param int $userid who made the change
     */
    public static function section_updated(int $sectionid, int $userid): void {
        global $DB;
        if (self::$busy) {
            return;
        }
        manager::reset_caches();
        $section = manager::get_section($sectionid);
        if (!$section || !self::section_is_locked($section)) {
            return;
        }
        if (!$userid || !manager::is_locked_for_user($section, $userid)) {
            self::snapshot($section);
            return;
        }
        $snapshot = $DB->get_record('local_sectionlock_snap', ['sectionid' => $sectionid]);
        if (!$snapshot) {
            return;
        }
        $changes = [];
        foreach (self::FIELDS as $field) {
            if ((string)($section->$field ?? '') !== (string)($snapshot->$field ?? '')) {
                $changes[$field] = $snapshot->$field;
            }
        }
        if (!$changes) {
            return;
        }

        self::$busy = true;
        try {
            $visible = null;
            if (array_key_exists('visible', $changes)) {
                $visible = (int)$changes['visible'];
                unset($changes['visible']);
            }
            if ($changes) {
                $changes['id'] = $section->id;
                $changes['timemodified'] = time();
                $DB->update_record('course_sections', (object)$changes);
            }
            if ($visible !== null) {
                self::set_section_visibility((int)$section->course, (int)$section->section, $visible);
            }
            rebuild_course_cache((int)$section->course, true);
        } finally {
            self::$busy = false;
            manager::reset_caches();
        }

        $section = manager::get_section($sectionid) ?? $section;
        $a = (object)[
            'message' => manager::get_locked_message(),
            'section' => self::section_name($section),
            'course' => self::course_name((int)$section->course),
        ];
        self::notify(
            $userid,
            (int)$section->course,
            get_string('revertsubject', 'local_sectionlock', $a),
            get_string('revertbody', 'local_sectionlock', $a)
        );
    }

    /**
     * Activities were added to a course by someone. Those that ended up in a
     * section the person cannot edit are moved to one they can edit.
     *
     * @param int $courseid
     * @param int[] $cmids
     * @param int $userid
     * @return int number of activities moved
     */
    public static function relocate(int $courseid, array $cmids, int $userid): int {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        if (!$userid || !$cmids || self::$busy) {
            return 0;
        }
        manager::reset_caches();
        $tomove = [];
        $from = null;
        foreach ($cmids as $cmid) {
            $cm = $DB->get_record('course_modules', ['id' => $cmid, 'course' => $courseid]);
            if (!$cm || !empty($cm->deletioninprogress)) {
                continue;
            }
            $section = manager::get_section((int)$cm->section);
            if ($section && manager::is_locked_for_user($section, $userid)) {
                $tomove[] = $cm;
                $from = $from ?? manager::resolve_section($section);
            }
        }
        if (!$tomove) {
            return 0;
        }

        self::$busy = true;
        try {
            $target = self::find_free_section($courseid, $userid);
            $names = [];
            foreach ($tomove as $cm) {
                self::move_cm($courseid, $cm, $target);
                $names[] = self::cm_name($cm);
            }
            rebuild_course_cache($courseid, true);
        } finally {
            self::$busy = false;
            manager::reset_caches();
        }

        $a = (object)[
            'message' => manager::get_locked_message(),
            'section' => self::section_name($from),
            'target' => self::section_name($target),
            'course' => self::course_name($courseid),
            'activities' => implode(', ', array_map(function ($name) {
                return '«' . $name . '»';
            }, $names)),
        ];
        self::notify(
            $userid,
            $courseid,
            get_string('relocatesubject', 'local_sectionlock', $a),
            get_string('relocatebody', 'local_sectionlock', $a)
        );
        return count($tomove);
    }

    /**
     * First section the user can edit (not the general one if possible), creating one if needed.
     *
     * @param int $courseid
     * @param int $userid
     * @return \stdClass course_sections record
     */
    protected static function find_free_section(int $courseid, int $userid): \stdClass {
        global $DB;
        $general = null;
        foreach (manager::get_course_sections($courseid) as $section) {
            if (!empty($section->component) || manager::is_locked_for_user($section, $userid)) {
                continue;
            }
            if ((int)$section->section === 0) {
                $general = $section;
                continue;
            }
            return $section;
        }
        if ($general) {
            return $general;
        }
        if (class_exists('\core_courseformat\formatactions')) {
            $section = \core_courseformat\formatactions::section($courseid)->create(0, true);
        } else {
            $section = course_create_section($courseid, 0, true);
        }
        manager::reset_caches();
        return $DB->get_record('course_sections', ['id' => $section->id], '*', MUST_EXIST);
    }

    /**
     * Move a course module to the end of a section.
     *
     * @param int $courseid
     * @param \stdClass $cm course_modules record
     * @param \stdClass $section target course_sections record
     */
    protected static function move_cm(int $courseid, \stdClass $cm, \stdClass $section): void {
        if (class_exists('\core_courseformat\formatactions')) {
            $actions = \core_courseformat\formatactions::cm($courseid);
            if (method_exists($actions, 'move_end_section')) {
                $actions->move_end_section((int)$cm->id, (int)$section->id);
                return;
            }
        }
        moveto_module($cm, $section);
    }

    /**
     * Change the visibility of a section and its activities.
     *
     * @param int $courseid
     * @param int $sectionnum
     * @param int $visible
     */
    protected static function set_section_visibility(int $courseid, int $sectionnum, int $visible): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        if (class_exists('\core_courseformat\formatactions')) {
            $actions = \core_courseformat\formatactions::section($courseid);
            if (method_exists($actions, 'set_visibility')) {
                rebuild_course_cache($courseid, true);
                $sectioninfo = get_fast_modinfo($courseid)->get_section_info($sectionnum);
                if ($sectioninfo) {
                    $actions->set_visibility($sectioninfo, (bool)$visible);
                }
                return;
            }
        }
        set_section_visible($courseid, $sectionnum, $visible);
    }

    /**
     * Tell a user what happened, by Moodle notification (web and mobile app) and,
     * when they are the current web user, with a message on their next page.
     *
     * @param int $userid
     * @param int $courseid
     * @param string $subject
     * @param string $body plain text
     */
    public static function notify(int $userid, int $courseid, string $subject, string $body): void {
        global $USER;
        try {
            $message = new \core\message\message();
            $message->component = 'local_sectionlock';
            $message->name = 'changereverted';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $userid;
            $message->subject = $subject;
            $message->fullmessage = $body;
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = text_to_html(s($body), false, false, true);
            $message->smallmessage = $body;
            $message->notification = 1;
            $message->courseid = $courseid;
            $message->contexturl = (new \moodle_url('/course/view.php', ['id' => $courseid]))->out(false);
            $message->contexturlname = self::course_name($courseid);
            message_send($message);
        } catch (\Throwable $e) {
            debugging('local_sectionlock: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        if (!CLI_SCRIPT && !(defined('WS_SERVER') && WS_SERVER) && !empty($USER->id) && (int)$USER->id === $userid) {
            \core\notification::add(s($body), \core\output\notification::NOTIFY_INFO);
        }
    }

    /**
     * Display name of a section.
     *
     * @param \stdClass|null $section
     * @return string
     */
    protected static function section_name(?\stdClass $section): string {
        if (!$section) {
            return '';
        }
        try {
            return format_string(get_section_name((int)$section->course, $section), true);
        } catch (\Throwable $e) {
            return (string)($section->name ?: $section->section);
        }
    }

    /**
     * Display name of a course.
     *
     * @param int $courseid
     * @return string
     */
    protected static function course_name(int $courseid): string {
        $course = get_course($courseid);
        return format_string($course->fullname, true, ['context' => \context_course::instance($courseid)]);
    }

    /**
     * Display name of a course module.
     *
     * @param \stdClass $cm course_modules record
     * @return string
     */
    protected static function cm_name(\stdClass $cm): string {
        global $DB;
        try {
            $modname = $DB->get_field('modules', 'name', ['id' => $cm->module]);
            $name = $DB->get_field($modname, 'name', ['id' => $cm->instance]);
            return format_string((string)$name, true);
        } catch (\Throwable $e) {
            return (string)$cm->id;
        }
    }
}
