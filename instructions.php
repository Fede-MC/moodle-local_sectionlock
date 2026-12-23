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
 * Edit only the instructions of an activity (1.3.4).
 *
 * When the activity protection limits editing to the instructions, the settings page of an
 * activity whose type the user cannot create sends the user here. Only the instruction fields
 * are written; every other setting stays as it is.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->libdir . '/formslib.php');

$cmid = required_param('cmid', PARAM_INT);
$return = optional_param('return', 0, PARAM_BOOL);

$cm = get_coursemodule_from_id('', $cmid, 0, true, MUST_EXIST);
$course = get_course($cm->course);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('moodle/course:manageactivities', $context);

$settingsurl = new moodle_url('/course/modedit.php', ['update' => $cm->id, 'return' => $return ? 1 : 0]);
if (!\local_sectionlock\protection::limited_by_cm((int)$cm->id)) {
    // Not limited (any more): the normal settings page.
    redirect($settingsurl);
}
$section = \local_sectionlock\manager::get_section((int)$cm->section);
if ($section && \local_sectionlock\manager::is_locked_for_user($section)) {
    throw new \local_sectionlock\locked_exception();
}

$url = new moodle_url('/local/sectionlock/instructions.php', ['cmid' => $cm->id, 'return' => $return ? 1 : 0]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_title(get_string('instructionsonly', 'local_sectionlock'));
$PAGE->set_heading(format_string($course->fullname));

$returnurl = $return ? new moodle_url('/mod/' . $cm->modname . '/view.php', ['id' => $cm->id])
    : course_get_url($course, $cm->sectionnum);

$fields = \local_sectionlock\protection::instruction_fields($cm->modname);
$component = 'mod_' . $cm->modname;
$editoroptions = [
    'maxfiles' => EDITOR_UNLIMITED_FILES,
    'maxbytes' => $course->maxbytes,
    'noclean' => true,
    'subdirs' => true,
    'context' => $context,
];
$fileoptions = [
    'subdirs' => 0,
    'maxbytes' => $course->maxbytes,
    'maxfiles' => EDITOR_UNLIMITED_FILES,
    'accepted_types' => '*',
];

$instance = $DB->get_record($cm->modname, ['id' => $cm->instance], '*', MUST_EXIST);
$data = new stdClass();
foreach ($fields as $definition) {
    if ($definition['type'] === 'editor') {
        $field = $definition['field'];
        $data->$field = $instance->$field;
        $data->{$field . 'format'} = $instance->{$field . 'format'};
        $data = file_prepare_standard_editor($data, $field, $editoroptions, $context, $component, $definition['filearea'], 0);
    } else {
        $draftid = file_get_submitted_draft_itemid($definition['filearea'] . '_filemanager');
        file_prepare_draft_area($draftid, $context->id, $component, $definition['filearea'], 0, $fileoptions);
        $data->{$definition['filearea'] . '_filemanager'} = $draftid;
    }
}

$form = new \local_sectionlock\form\instructions_form($url, [
    'fields' => $fields,
    'editoroptions' => $editoroptions,
    'fileoptions' => $fileoptions,
    'cmname' => $cm->name,
    'cmid' => $cm->id,
    'return' => $return ? 1 : 0,
]);
$form->set_data($data);

if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($fields && ($submitted = $form->get_data())) {
    $record = (object)['id' => $instance->id];
    foreach ($fields as $definition) {
        if ($definition['type'] === 'editor') {
            $field = $definition['field'];
            $submitted = file_postupdate_standard_editor(
                $submitted,
                $field,
                $editoroptions,
                $context,
                $component,
                $definition['filearea'],
                0
            );
            $record->$field = $submitted->$field;
            $record->{$field . 'format'} = $submitted->{$field . 'format'};
        } else {
            file_save_draft_area_files(
                $submitted->{$definition['filearea'] . '_filemanager'},
                $context->id,
                $component,
                $definition['filearea'],
                0,
                $fileoptions
            );
        }
    }
    if (property_exists($instance, 'timemodified')) {
        $record->timemodified = time();
    }
    $DB->update_record($cm->modname, $record);
    rebuild_course_cache($course->id, true);
    try {
        // Calendar events of the activity may show its description.
        course_module_update_calendar_events($cm->modname, $DB->get_record($cm->modname, ['id' => $instance->id]), $cm);
    } catch (\Throwable $e) {
        debugging('local_sectionlock: ' . $e->getMessage(), DEBUG_DEVELOPER);
    }
    \core\event\course_module_updated::create_from_cm($cm, $context)->trigger();
    redirect($returnurl, get_string('instructionssaved', 'local_sectionlock'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('instructionsonly', 'local_sectionlock'));
if ($fields) {
    $form->display();
} else {
    echo $OUTPUT->notification(get_string('instructionsnone', 'local_sectionlock'), \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->continue_button($returnurl);
}
echo $OUTPUT->footer();
