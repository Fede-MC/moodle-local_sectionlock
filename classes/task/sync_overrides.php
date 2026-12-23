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

namespace local_sectionlock\task;

/**
 * Hourly safety net: re-sync the activity overrides of every locked course.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_overrides extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('tasksyncoverrides', 'local_sectionlock');
    }

    /**
     * Run the task.
     */
    public function execute() {
        $now = time();
        $lastfull = (int)get_config('local_sectionlock', 'lastfullsync');
        $last = (int)get_config('local_sectionlock', 'lastsync');
        if ($now - $lastfull >= DAYSECS || $last <= 0) {
            // Once a day, every course: repairs anything changed by hand in the permissions.
            \local_sectionlock\override_sync::sync_all(new \text_progress_trace());
            set_config('lastfullsync', $now, 'local_sectionlock');
        } else {
            // Other hours, only the courses changed since the last run (with a margin).
            \local_sectionlock\override_sync::sync_all(new \text_progress_trace(), $last - HOURSECS);
        }
        set_config('lastsync', $now, 'local_sectionlock');
    }
}
