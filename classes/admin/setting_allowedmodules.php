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

namespace local_sectionlock\admin;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/adminlib.php');

/**
 * Setting "Activity types that can still be created" (1.3.3).
 *
 * The ticked boxes are the installed activity types, with their names in the user's
 * language. The list is only built when the setting is shown, searched or saved.
 *
 * In 1.3.2 the list loader was passed to admin_setting_configmulticheckbox as an array
 * callable; Moodle takes any array as the list itself, so the page showed the class and
 * method names instead of the activity types.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_allowedmodules extends \admin_setting_configmulticheckbox {
    /**
     * Constructor.
     *
     * @param string $name setting name, such as "local_sectionlock/protectallowcreate"
     * @param \lang_string|string $visiblename
     * @param \lang_string|string $description
     */
    public function __construct($name, $visiblename, $description) {
        parent::__construct($name, $visiblename, $description, [], null);
    }

    /**
     * Build the list of installed activity types.
     *
     * @return bool true when the list is ready
     */
    public function load_choices() {
        if (is_array($this->choices)) {
            return true;
        }
        $this->choices = \local_sectionlock\protection::module_choices();
        return true;
    }
}
