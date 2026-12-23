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
 * Thrown when a web service call would change a section the user cannot edit.
 *
 * The message is the one configured by the site administrator, so the mobile app
 * and the course editor show it as is.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class locked_exception extends \moodle_exception {
    /**
     * Constructor.
     */
    public function __construct() {
        parent::__construct('sectionlocked', 'local_sectionlock', '', s(manager::get_locked_message()));
    }
}
