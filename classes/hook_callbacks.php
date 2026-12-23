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
 * Callbacks for the Moodle hooks API (4.4+) and for the legacy lib.php callbacks.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Inspect the request right after Moodle's setup.
     *
     * @param mixed $hook \core\hook\after_config, unused
     */
    public static function after_config($hook = null): void {
        guard::check_request();
    }

    /**
     * Hide editing controls of locked sections on the course page (always on since 1.3.1).
     *
     * @param mixed $hook \core\hook\output\before_footer_html_generation, unused
     */
    public static function before_footer($hook = null): void {
        global $PAGE, $CFG;
        if (during_initial_install() || !empty($CFG->upgraderunning) || !get_config('local_sectionlock', 'version')) {
            return;
        }
        try {
            $course = $PAGE->course;
            if (empty($course->id) || $course->id == SITEID || !$PAGE->user_is_editing()) {
                return;
            }
            $pagetype = (string)$PAGE->pagetype;
            if (strpos($pagetype, 'course-view') !== 0 && strpos($pagetype, 'course-section') !== 0) {
                return;
            }
            $locked = manager::get_user_locked_sections((int)$course->id);
            if ($locked) {
                $PAGE->requires->js_call_amd('local_sectionlock/lockui', 'init', [
                    array_keys($locked),
                    array_values($locked),
                    manager::get_badge_text(),
                    manager::get_tooltip_text(),
                ]);
            }
            // Activity protection (1.3.0): hide the controls to add, delete and duplicate activities.
            if (protection::is_protected_user((int)$course->id)) {
                $allowed = protection::get_allowed_modules();
                // Activities whose instructions are all that can be changed (1.3.4).
                $limited = [];
                if (protection::get_edit_mode() === protection::EDIT_INSTRUCTIONS) {
                    foreach (get_fast_modinfo($course)->get_cms() as $cm) {
                        if (!in_array($cm->modname, $allowed, true)) {
                            $limited[] = (int)$cm->id;
                        }
                    }
                }
                $PAGE->requires->js_call_amd('local_sectionlock/lockui', 'protect', [
                    !empty($allowed),
                    in_array('subsection', $allowed, true),
                    $limited,
                ]);
            }
        } catch (\Throwable $e) {
            debugging('local_sectionlock: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
