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
 * Choose which roles cannot edit which sections of a course.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

$courseid = required_param('courseid', PARAM_INT);
$course = get_course($courseid);
if ($course->id == SITEID) {
    throw new moodle_exception('invalidcourseid');
}
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/sectionlock:manage', $context);

$url = new moodle_url('/local/sectionlock/manage.php', ['courseid' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('managelocks', 'local_sectionlock') . ': ' . format_string(
    $course->shortname,
    true,
    ['context' => $context]
));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

// Roles that can be assigned in a course, with their local names.
$roles = role_fix_names(get_all_roles($context), $context, ROLENAME_ALIAS);
$courseroleids = get_roles_for_contextlevels(CONTEXT_COURSE);
$roles = array_filter($roles, function ($role) use ($courseroleids) {
    return in_array($role->id, $courseroleids);
});

$modinfo = get_fast_modinfo($course);
$sections = [];
foreach ($modinfo->get_section_info_all() as $section) {
    if (!empty($section->component)) {
        // Delegated sections (subsections) follow the section that contains them.
        continue;
    }
    $sections[$section->id] = $section;
}
$section0roles = \local_sectionlock\manager::get_section0_roles();

if (optional_param('savelocks', false, PARAM_BOOL) && confirm_sesskey()) {
    // Checkbox names are lock[<sectionid>_<roleid>].
    $submitted = optional_param_array('lock', [], PARAM_BOOL);
    $locks = [];
    foreach ($submitted as $key => $value) {
        if (!$value || !preg_match('/^(\d+)_(\d+)$/', (string)$key, $matches)) {
            continue;
        }
        [, $sectionid, $roleid] = $matches;
        if (isset($sections[$sectionid]) && isset($roles[$roleid])) {
            $locks[(int)$sectionid][] = (int)$roleid;
        }
    }
    \local_sectionlock\manager::set_course_locks($course->id, $locks);
    \local_sectionlock\override_sync::sync_course($course->id);
    redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

if (optional_param('saveprotect', false, PARAM_BOOL) && confirm_sesskey()) {
    if (\local_sectionlock\protection::get_mode() === \local_sectionlock\protection::MODE_SELECTED) {
        \local_sectionlock\protection::set_course_protected($course->id, optional_param('protect', false, PARAM_BOOL));
    }
    redirect($url, get_string('protectcoursesaved', 'local_sectionlock'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$locks = \local_sectionlock\manager::get_course_locks($course->id);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managelocks', 'local_sectionlock'));
echo html_writer::tag('p', get_string('manageintro', 'local_sectionlock'));
if ($section0roles) {
    $names = [];
    foreach ($section0roles as $roleid) {
        if (isset($roles[$roleid])) {
            $names[] = $roles[$roleid]->localname;
        }
    }
    echo $OUTPUT->notification(
        get_string('section0rolesactive', 'local_sectionlock', implode(', ', $names)),
        \core\output\notification::NOTIFY_INFO
    );
}

$table = new html_table();
$table->attributes['class'] = 'generaltable local-sectionlock-table';
$table->head = [get_string('section')];
foreach ($roles as $role) {
    $table->head[] = s($role->localname);
}
$format = course_get_format($course);
foreach ($sections as $section) {
    // Section names come back already formatted; show them as plain text.
    $sectionname = html_entity_decode(strip_tags($format->get_section_name($section)), ENT_QUOTES, 'UTF-8');
    $row = [html_writer::tag('strong', $section->section) . ' &middot; ' . s($sectionname)];
    foreach ($roles as $role) {
        $fixed = ((int)$section->section === 0 && isset($section0roles[$role->id]));
        $checked = $fixed || isset($locks[$section->id][$role->id]);
        $label = get_string('lockfor', 'local_sectionlock', (object)[
            'section' => $sectionname,
            'role' => $role->localname,
        ]);
        $attributes = [
            'type' => 'checkbox',
            'name' => 'lock[' . $section->id . '_' . $role->id . ']',
            'value' => 1,
            'title' => $label,
            'aria-label' => $label,
        ];
        if ($checked) {
            $attributes['checked'] = 'checked';
        }
        if ($fixed) {
            $attributes['disabled'] = 'disabled';
            $attributes['title'] = get_string('lockedsitewide', 'local_sectionlock');
        }
        $row[] = html_writer::empty_tag('input', $attributes);
    }
    $table->data[] = $row;
}

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'savelocks', 'value' => 1]);
echo html_writer::table($table);
echo html_writer::tag('p', get_string('bypassinfo', 'local_sectionlock'), ['class' => 'text-muted']);
echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary',
    'value' => get_string('savechanges')]);
echo ' ';
echo html_writer::link(
    new moodle_url('/course/view.php', ['id' => $course->id]),
    get_string('cancel'),
    ['class' => 'btn btn-secondary']
);
echo html_writer::end_tag('form');

// Activity protection (1.3.0).
$protectnames = [];
foreach (\local_sectionlock\protection::get_roles() as $roleid) {
    if (isset($roles[$roleid])) {
        $protectnames[] = $roles[$roleid]->localname;
    }
}
$protectnames = implode(', ', $protectnames);
echo $OUTPUT->heading(get_string('protectheading', 'local_sectionlock'), 3, 'mt-5');
$protectmode = \local_sectionlock\protection::get_mode();
if ($protectmode === \local_sectionlock\protection::MODE_OFF) {
    echo html_writer::tag('p', get_string('protectcourseoff', 'local_sectionlock'), ['class' => 'text-muted']);
} else if ($protectmode === \local_sectionlock\protection::MODE_ALL) {
    echo $OUTPUT->notification(
        get_string('protectcourseall', 'local_sectionlock', $protectnames),
        \core\output\notification::NOTIFY_INFO
    );
} else {
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'mb-4']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'saveprotect', 'value' => 1]);
    echo html_writer::start_div('form-check mb-2');
    $attributes = ['type' => 'checkbox', 'name' => 'protect', 'value' => 1, 'id' => 'local_sectionlock_protect',
        'class' => 'form-check-input'];
    if (\local_sectionlock\protection::is_course_protected($course->id)) {
        $attributes['checked'] = 'checked';
    }
    echo html_writer::empty_tag('input', $attributes);
    echo html_writer::tag('label', get_string('protectcourse', 'local_sectionlock'), [
        'for' => 'local_sectionlock_protect',
        'class' => 'form-check-label',
    ]);
    echo html_writer::end_div();
    echo html_writer::tag('p', s(get_string('protectcourse_help', 'local_sectionlock', $protectnames)), ['class' => 'text-muted']);
    echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary',
        'value' => get_string('savechanges')]);
    echo html_writer::end_tag('form');
}
echo $OUTPUT->footer();
