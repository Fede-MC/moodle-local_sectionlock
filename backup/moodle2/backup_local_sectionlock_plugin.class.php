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
 * Backup of section locks.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_local_sectionlock_plugin extends backup_local_plugin {
    /**
     * Store the locks of each section with the section.
     *
     * @return backup_plugin_element
     */
    protected function define_section_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $locks = new backup_nested_element('locks');
        $lock = new backup_nested_element('lock', ['id'], ['roleid', 'roleshortname']);

        $plugin->add_child($wrapper);
        $wrapper->add_child($locks);
        $locks->add_child($lock);

        $lock->set_source_sql(
            'SELECT l.id, l.roleid, r.shortname AS roleshortname
               FROM {local_sectionlock} l
               JOIN {role} r ON r.id = l.roleid
              WHERE l.sectionid = ?',
            [backup::VAR_SECTIONID]
        );
        return $plugin;
    }
}
