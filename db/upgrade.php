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
 * Upgrade steps for local_sectionlock.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_sectionlock_upgrade($oldversion) {
    global $DB, $CFG;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026121601) {
        $table = new xmldb_table('local_sectionlock_snap');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sectionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('summary', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('summaryformat', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('visible', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('availability', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $table->add_index('sectionid', XMLDB_INDEX_UNIQUE, ['sectionid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026121601, 'local', 'sectionlock');
    }

    if ($oldversion < 2026121602) {
        // The default label changed in 1.2.0. If the admin had typed the old default, use the new one.
        $oldlabels = ['Sección gestionada por la institución', 'Section managed by the institution'];
        $current = trim((string)get_config('local_sectionlock', 'badgetext'));
        if (in_array($current, $oldlabels, true)) {
            set_config('badgetext', '', 'local_sectionlock');
        }
        upgrade_plugin_savepoint(true, 2026121602, 'local', 'sectionlock');
    }

    if ($oldversion < 2026121700) {
        // 1.3.0: activity protection.
        $table = new xmldb_table('local_sectionlock_prot');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('courseid', XMLDB_KEY_FOREIGN_UNIQUE, ['courseid'], 'course', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        // The roles "Gestor de actividades" and its assigner (never replaced if they exist).
        \local_sectionlock\protection::ensure_roles();
        upgrade_plugin_savepoint(true, 2026121700, 'local', 'sectionlock');
    }

    if ($oldversion < 2026121900) {
        // 1.3.1: overrides now record which permission the plugin set (prevent or allow).
        $table = new xmldb_table('local_sectionlock_ovr');
        $field = new xmldb_field('permission', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '-1', 'prevpermission');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // The "Activity manager" role now also bypasses section locks, unless an administrator
        // already decided something about that capability for the role.
        \local_sectionlock\protection::ensure_roles();
        $roleid = $DB->get_field('role', 'id', ['shortname' => \local_sectionlock\protection::BYPASS_ROLE]);
        if ($roleid) {
            \local_sectionlock\protection::grant_section_bypass((int)$roleid);
            // Update the role description only if it is still the one the plugin wrote in 1.3.0.
            $olddescriptions = [
                'Can delete, duplicate and create activities and change their ID number while the activity ' .
                    'protection blocks those actions (the protection exists because the activities are linked to ' .
                    'another system). ' .
                    'Given on top of the teacher role, only to the people who need it. ' .
                    'Created by the "Section lock by role" plugin.',
                'Puede borrar, duplicar y crear actividades y cambiar su número de ID aunque esas acciones ' .
                    'estén bloqueadas por la protección de actividades (que existe porque las actividades están ' .
                    'vinculadas a otro sistema). ' .
                    'Se asigna además del rol de profesor, solo a quien corresponda. ' .
                    'Lo crea el plugin «Bloqueo de secciones por rol».',
            ];
            $description = (string)$DB->get_field('role', 'description', ['id' => $roleid]);
            if (in_array(trim($description), $olddescriptions, true)) {
                $DB->set_field('role', 'description', get_string_manager()->get_string(
                    'bypassroledesc',
                    'local_sectionlock',
                    null,
                    $CFG->lang ?? null
                ), ['id' => $roleid]);
            }
        }

        // Editing controls of locked sections are now always hidden: the setting is gone.
        unset_config('hideui', 'local_sectionlock');

        // Give the role its "Allow" overrides in the activities of locked sections.
        \core\task\manager::queue_adhoc_task(new \local_sectionlock\task\sync_overrides_adhoc(), true);

        upgrade_plugin_savepoint(true, 2026121900, 'local', 'sectionlock');
    }

    if ($oldversion < 2026121903) {
        // 1.3.3: the setting "Activity types that can still be created" (1.3.2) showed the
        // wrong boxes, so a value saved from that page is meaningless. Keep only installed
        // activity types (for example a value set from the command line); if none is left,
        // remove the value so that the setting appears again, empty, after the upgrade.
        $config = get_config('local_sectionlock', 'protectallowcreate');
        if ($config !== false && $config !== null) {
            $installed = \core_component::get_plugin_list('mod');
            $keep = [];
            foreach (explode(',', (string)$config) as $modname) {
                $modname = clean_param(trim($modname), PARAM_PLUGIN);
                if ($modname !== '' && isset($installed[$modname])) {
                    $keep[$modname] = $modname;
                }
            }
            if ($keep) {
                set_config('protectallowcreate', implode(',', $keep), 'local_sectionlock');
            } else {
                unset_config('protectallowcreate', 'local_sectionlock');
            }
        }
        upgrade_plugin_savepoint(true, 2026121903, 'local', 'sectionlock');
    }

    return true;
}
