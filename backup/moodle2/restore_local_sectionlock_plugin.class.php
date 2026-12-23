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
 * Restore of section locks, and protection of locked sections during imports.
 *
 * Locks come back with the course when it is restored as a new course or
 * replaces an existing one. When content is merged into an existing course
 * (import, or restore "merge"), the course keeps its own locks and the backup's
 * are ignored; activities that a person with a locked role brings into a
 * locked section are moved to a section they can edit.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_local_sectionlock_plugin extends restore_local_plugin {
    /** @var array restoreid => course module ids that existed before activities were restored */
    protected static $existingcms = [];

    /** @var array restoreid => true once imported activities were checked */
    protected static $checked = [];

    /**
     * Paths handled at section level.
     *
     * @return restore_path_element[]
     */
    protected function define_section_plugin_structure() {
        global $DB;
        $restoreid = $this->get_restoreid();
        if (!array_key_exists($restoreid, self::$existingcms)) {
            // Section tasks run before any activity of the backup is restored.
            self::$existingcms[$restoreid] = $DB->get_fieldset_select(
                'course_modules',
                'id',
                'course = ?',
                [$this->task->get_courseid()]
            );
        }
        return [new restore_path_element('local_sectionlock_lock', $this->get_pathfor('/locks/lock'))];
    }

    /**
     * Whether locks from the backup should be applied to the target course.
     *
     * @return bool
     */
    protected function brings_locks(): bool {
        return in_array($this->task->get_target(), [
            backup::TARGET_NEW_COURSE,
            backup::TARGET_CURRENT_DELETING,
            backup::TARGET_EXISTING_DELETING,
        ]);
    }

    /**
     * Restore one lock of the section.
     *
     * @param array $data
     */
    public function process_local_sectionlock_lock($data) {
        global $DB, $USER;
        if (!$this->brings_locks()) {
            return;
        }
        $data = (object)$data;
        $sectionid = $this->task->get_sectionid();
        if (!$sectionid) {
            return;
        }
        $roleid = $this->get_mappingid('role', $data->roleid);
        if (!$roleid && !empty($data->roleshortname)) {
            $roleid = $DB->get_field('role', 'id', ['shortname' => $data->roleshortname]);
        }
        if (!$roleid || $DB->record_exists('local_sectionlock', ['sectionid' => $sectionid, 'roleid' => $roleid])) {
            return;
        }
        $DB->insert_record('local_sectionlock', (object)[
            'courseid' => $this->task->get_courseid(),
            'sectionid' => $sectionid,
            'roleid' => $roleid,
            'usermodified' => $USER->id ?? 0,
            'timecreated' => time(),
        ]);
        \local_sectionlock\manager::reset_caches();
    }

    /**
     * After the whole course is restored: protect locked sections from merged content.
     */
    public function after_restore_section() {
        global $DB;
        $restoreid = $this->get_restoreid();
        if (!empty(self::$checked[$restoreid])) {
            return;
        }
        self::$checked[$restoreid] = true;
        if ($this->brings_locks() || !isset(self::$existingcms[$restoreid])) {
            return;
        }
        $courseid = (int)$this->task->get_courseid();
        $before = array_flip(self::$existingcms[$restoreid]);
        $new = [];
        foreach ($DB->get_fieldset_select('course_modules', 'id', 'course = ?', [$courseid]) as $cmid) {
            if (!isset($before[$cmid])) {
                $new[] = (int)$cmid;
            }
        }
        if ($new) {
            \local_sectionlock\safety_net::relocate($courseid, $new, (int)$this->task->get_userid());
        }
    }
}
