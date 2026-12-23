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

namespace local_sectionlock\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Form to edit only the instructions of an activity (1.3.4).
 *
 * Custom data: fields (from protection::instruction_fields()), editoroptions, fileoptions,
 * cmname and cmid.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class instructions_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $custom = $this->_customdata;

        $mform->addElement('static', 'activityname', get_string('name'), format_string($custom['cmname']));
        $mform->addElement('static', 'limitednotice', '', get_string('instructionsonlyintro', 'local_sectionlock'));

        foreach ($custom['fields'] as $definition) {
            if ($definition['type'] === 'editor') {
                $mform->addElement(
                    'editor',
                    $definition['field'] . '_editor',
                    $definition['label'],
                    ['rows' => 12],
                    $custom['editoroptions']
                );
                $mform->setType($definition['field'] . '_editor', PARAM_RAW);
            } else {
                $mform->addElement(
                    'filemanager',
                    $definition['filearea'] . '_filemanager',
                    $definition['label'],
                    null,
                    $custom['fileoptions']
                );
            }
        }

        $mform->addElement('hidden', 'cmid', $custom['cmid']);
        $mform->setType('cmid', PARAM_INT);
        $mform->addElement('hidden', 'return', $custom['return']);
        $mform->setType('return', PARAM_INT);

        $this->add_action_buttons(true, get_string('savechanges'));
    }
}
