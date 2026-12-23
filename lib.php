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
 * Library callbacks for local_sectionlock.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Legacy after_config callback (Moodle 4.0 to 4.3; 4.4+ uses db/hooks.php).
 */
function local_sectionlock_after_config() {
    \local_sectionlock\hook_callbacks::after_config();
}

/**
 * Legacy before_footer callback (Moodle 4.0 to 4.3; 4.4+ uses db/hooks.php).
 */
function local_sectionlock_before_footer() {
    \local_sectionlock\hook_callbacks::before_footer();
}

/**
 * Add the "Section locks" link to the course administration menu.
 *
 * @param navigation_node $navigation
 * @param stdClass $course
 * @param context $context
 */
function local_sectionlock_extend_navigation_course($navigation, $course, $context) {
    if ($course->id == SITEID || !has_capability('local/sectionlock:manage', $context)) {
        return;
    }
    $url = new moodle_url('/local/sectionlock/manage.php', ['courseid' => $course->id]);
    $navigation->add(
        get_string('managelocks', 'local_sectionlock'),
        $url,
        navigation_node::TYPE_SETTING,
        null,
        'local_sectionlock',
        new pix_icon('i/lock', '')
    );
}

/**
 * Called when the plugin settings that affect overrides change.
 */
function local_sectionlock_settings_updated() {
    \core\task\manager::queue_adhoc_task(new \local_sectionlock\task\sync_overrides_adhoc(), true);
}

/**
 * Stop web service calls (mobile app, token web services, AJAX) that would change
 * a section the user cannot edit, before they run.
 *
 * @param stdClass $function external function info
 * @param array $params validated parameters
 * @return bool false, so the real function runs when the call is allowed
 */
function local_sectionlock_override_webservice_execution($function, $params) {
    \local_sectionlock\guard::check_webservice($function, (array)$params);
    // Activity protection (1.3.2): the activity chooser lists only the types a protected user can create.
    if (
        !empty($function->name) && $function->name === 'core_course_get_course_content_items'
        && \local_sectionlock\protection::get_mode() !== \local_sectionlock\protection::MODE_OFF
    ) {
        $params = array_values((array)$params);
        $courseid = (int)($params[0] ?? 0);
        if ($courseid && \local_sectionlock\protection::is_protected_user($courseid)) {
            $result = call_user_func_array([$function->classname, $function->methodname], $params);
            return \local_sectionlock\protection::filter_content_items($courseid, (array)$result);
        }
    }
    return false;
}

/**
 * Activity protection: last barrier before an activity is deleted.
 *
 * @param stdClass $cm
 */
function local_sectionlock_pre_course_module_delete($cm) {
    \local_sectionlock\protection::pre_course_module_delete($cm);
}

/**
 * Activity protection: freeze the ID number in the activity settings form.
 *
 * @param moodleform_mod $formwrapper
 * @param MoodleQuickForm $mform
 */
function local_sectionlock_coursemodule_definition_after_data($formwrapper, $mform) {
    try {
        \local_sectionlock\protection::definition_after_data($formwrapper, $mform);
    } catch (\Throwable $e) {
        debugging('local_sectionlock: ' . $e->getMessage(), DEBUG_DEVELOPER);
    }
}

/**
 * Activity protection: refuse a changed ID number.
 *
 * @param moodleform_mod $formwrapper
 * @param array $data
 * @return array
 */
function local_sectionlock_coursemodule_validation($formwrapper, $data) {
    return \local_sectionlock\protection::validation($formwrapper, $data);
}
