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
 * Admin settings for local_sectionlock.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_sectionlock', new lang_string('pluginname', 'local_sectionlock'));
    $ADMIN->add('localplugins', $settings);

    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_heading(
            'local_sectionlock/intro',
            '',
            new lang_string('settingsintro', 'local_sectionlock')
        ));

        $setting = new admin_setting_pickroles(
            'local_sectionlock/section0roles',
            new lang_string('section0roles', 'local_sectionlock'),
            new lang_string('section0roles_desc', 'local_sectionlock'),
            []
        );
        $setting->set_updatedcallback('local_sectionlock_settings_updated');
        $settings->add($setting);

        $setting = new admin_setting_configtextarea(
            'local_sectionlock/capabilities',
            new lang_string('capabilities', 'local_sectionlock'),
            new lang_string('capabilities_desc', 'local_sectionlock'),
            \local_sectionlock\manager::DEFAULT_CAPABILITIES,
            PARAM_RAW,
            60,
            14
        );
        $setting->set_updatedcallback('local_sectionlock_settings_updated');
        $settings->add($setting);

        $settings->add(new admin_setting_configtextarea(
            'local_sectionlock/lockedmessage',
            new lang_string('lockedmessage', 'local_sectionlock'),
            new lang_string('lockedmessage_desc', 'local_sectionlock'),
            '',
            PARAM_TEXT,
            60,
            3
        ));

        $settings->add(new admin_setting_configtext(
            'local_sectionlock/badgetext',
            new lang_string('badgetext', 'local_sectionlock'),
            new lang_string('badgetext_desc', 'local_sectionlock'),
            '',
            PARAM_TEXT
        ));

        $settings->add(new admin_setting_configtext(
            'local_sectionlock/tooltiptext',
            new lang_string('tooltiptext', 'local_sectionlock'),
            new lang_string('tooltiptext_desc', 'local_sectionlock'),
            '',
            PARAM_TEXT
        ));

        // Activity protection (1.3.0).
        $settings->add(new admin_setting_heading(
            'local_sectionlock/protectheading',
            new lang_string('protectheading', 'local_sectionlock'),
            new lang_string('protectheading_desc', 'local_sectionlock')
        ));

        $settings->add(new admin_setting_configselect(
            'local_sectionlock/protectmode',
            new lang_string('protectmode', 'local_sectionlock'),
            new lang_string('protectmode_desc', 'local_sectionlock'),
            \local_sectionlock\protection::MODE_OFF,
            [
                \local_sectionlock\protection::MODE_OFF => new lang_string('protectmode_off', 'local_sectionlock'),
                \local_sectionlock\protection::MODE_ALL => new lang_string('protectmode_all', 'local_sectionlock'),
                \local_sectionlock\protection::MODE_SELECTED => new lang_string('protectmode_selected', 'local_sectionlock'),
            ]
        ));

        $settings->add(new admin_setting_pickroles(
            'local_sectionlock/protectroles',
            new lang_string('protectroles', 'local_sectionlock'),
            new lang_string('protectroles_desc', 'local_sectionlock'),
            \local_sectionlock\protection::DEFAULT_ARCHETYPES
        ));

        // Activity types that can still be created (1.3.2; list of types fixed in 1.3.3).
        $settings->add(new \local_sectionlock\admin\setting_allowedmodules(
            'local_sectionlock/protectallowcreate',
            new lang_string('protectallowcreate', 'local_sectionlock'),
            new lang_string('protectallowcreate_desc', 'local_sectionlock')
        ));

        // What protected roles can edit in the activities of the other types (1.3.4).
        $settings->add(new admin_setting_configselect(
            'local_sectionlock/protectedit',
            new lang_string('protectedit', 'local_sectionlock'),
            new lang_string('protectedit_desc', 'local_sectionlock'),
            \local_sectionlock\protection::EDIT_INSTRUCTIONS,
            [
                \local_sectionlock\protection::EDIT_INSTRUCTIONS =>
                    new lang_string('protectedit_instructions', 'local_sectionlock'),
                \local_sectionlock\protection::EDIT_ALL => new lang_string('protectedit_all', 'local_sectionlock'),
            ]
        ));

        $settings->add(new admin_setting_configtextarea(
            'local_sectionlock/protectmessage',
            new lang_string('protectmessage', 'local_sectionlock'),
            new lang_string('protectmessage_desc', 'local_sectionlock'),
            '',
            PARAM_TEXT,
            60,
            3
        ));
    }
}
