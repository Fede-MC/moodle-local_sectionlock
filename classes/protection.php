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
 * Activity protection (1.3.0): some roles cannot delete, duplicate or create activities,
 * nor change an activity's ID number, while they can still edit the activity's content.
 *
 * Nothing is changed in the role permissions. Every action is stopped on the server, before
 * Moodle runs it: by the request guard (web pages and the course editor), by the web service
 * check (mobile app, web services and AJAX) and, as a last barrier, by the
 * pre_course_module_delete callback and the course_module_created observer. The ID number
 * field is frozen in the activity settings form. People who must keep full rights get the
 * local/sectionlock:bypassactivitylock capability (for example through the role the plugin
 * creates for that), at site, category or course level. Since 1.3.1 that role also bypasses
 * the section locks.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class protection {
    /** Protection is off. */
    public const MODE_OFF = 0;
    /** Protection applies to every course of the site. */
    public const MODE_ALL = 1;
    /** Protection applies only to the courses where it was turned on. */
    public const MODE_SELECTED = 2;

    /** Protected roles can still edit everything in the activities (as before 1.3.4). */
    public const EDIT_ALL = 0;
    /** Protected roles can only edit the instructions of activities of the types they cannot create (1.3.4). */
    public const EDIT_INSTRUCTIONS = 1;

    /** Role archetypes protected by default. */
    public const DEFAULT_ARCHETYPES = ['editingteacher', 'teacher'];

    /** @var array Per-request cache: courseid => bool. */
    protected static $courses = [];

    /** @var array Per-request cache: "courseid:userid" => bool. */
    protected static $decisions = [];

    /**
     * Clear the per-request caches.
     */
    public static function reset_caches(): void {
        self::$courses = [];
        self::$decisions = [];
    }

    /**
     * Current mode.
     *
     * @return int one of the MODE_ constants
     */
    public static function get_mode(): int {
        $mode = (int)get_config('local_sectionlock', 'protectmode');
        return in_array($mode, [self::MODE_ALL, self::MODE_SELECTED], true) ? $mode : self::MODE_OFF;
    }

    /**
     * Roles the protection applies to.
     *
     * @return int[] roleid => roleid
     */
    public static function get_roles(): array {
        global $DB;
        $config = get_config('local_sectionlock', 'protectroles');
        $roles = [];
        if ($config === false || $config === null) {
            // Not saved yet: the default roles.
            foreach (self::DEFAULT_ARCHETYPES as $archetype) {
                foreach ($DB->get_fieldset_select('role', 'id', 'archetype = ?', [$archetype]) as $roleid) {
                    $roles[(int)$roleid] = (int)$roleid;
                }
            }
            return $roles;
        }
        foreach (explode(',', (string)$config) as $roleid) {
            $roleid = (int)$roleid;
            if ($roleid > 0) {
                $roles[$roleid] = $roleid;
            }
        }
        return $roles;
    }

    /**
     * Activity types that protected roles can still create (1.3.2). Empty by default.
     *
     * Only installed activity types count (since 1.3.3), so a saved value that is not an
     * activity type, or a type that was uninstalled, is ignored.
     *
     * @return string[] module names, such as "forum"
     */
    public static function get_allowed_modules(): array {
        $config = (string)get_config('local_sectionlock', 'protectallowcreate');
        $installed = \core_component::get_plugin_list('mod');
        $modules = [];
        foreach (explode(',', $config) as $modname) {
            $modname = clean_param(trim($modname), PARAM_PLUGIN);
            if ($modname !== '' && isset($installed[$modname])) {
                $modules[$modname] = $modname;
            }
        }
        return array_values($modules);
    }

    /**
     * Whether protected roles can still create activities of this type.
     *
     * @param string|null $modname module name, such as "forum"
     * @return bool
     */
    public static function is_allowed_module(?string $modname): bool {
        $modname = clean_param((string)$modname, PARAM_PLUGIN);
        return $modname !== '' && in_array($modname, self::get_allowed_modules(), true);
    }

    /**
     * Choices of the "activities that can still be created" setting: installed activity types,
     * with their names in the user's language (used by {@see admin\setting_allowedmodules}).
     * Types that teachers never add themselves (such as the question bank of Moodle 5.0+)
     * are left out.
     *
     * @return array module name => localised name
     */
    public static function module_choices(): array {
        global $DB;
        $choices = [];
        foreach ($DB->get_records('modules', null, 'name', 'id, name') as $module) {
            $name = $module->name;
            if (!\core_component::get_component_directory('mod_' . $name)) {
                continue;
            }
            if (defined('FEATURE_CAN_DISPLAY') && !plugin_supports('mod', $name, FEATURE_CAN_DISPLAY, true)) {
                continue;
            }
            $choices[$name] = get_string_manager()->string_exists('modulename', 'mod_' . $name)
                ? get_string('modulename', 'mod_' . $name) : $name;
        }
        \core_collator::asort($choices);
        return $choices;
    }

    /**
     * Remove from the activity chooser the activity types a protected user cannot create
     * (core_course_get_course_content_items, used by the "+" of the course page).
     *
     * @param int $courseid
     * @param array $result result of the real web service function
     * @return array
     */
    public static function filter_content_items(int $courseid, array $result): array {
        if (!self::is_protected_user($courseid) || empty($result['content_items'])) {
            return $result;
        }
        $allowed = self::get_allowed_modules();
        $items = [];
        foreach ($result['content_items'] as $item) {
            $component = (string)(is_array($item) ? ($item['componentname'] ?? '') : ($item->componentname ?? ''));
            if (strpos($component, 'mod_') === 0 && in_array(substr($component, 4), $allowed, true)) {
                $items[] = $item;
            }
        }
        $result['content_items'] = $items;
        return $result;
    }

    /**
     * What protected roles can edit in the activities of the types they cannot create (1.3.4).
     *
     * @return int EDIT_ALL or EDIT_INSTRUCTIONS (the default)
     */
    public static function get_edit_mode(): int {
        $mode = get_config('local_sectionlock', 'protectedit');
        if ($mode === false || $mode === null || $mode === '') {
            return self::EDIT_INSTRUCTIONS;
        }
        return ((int)$mode === self::EDIT_ALL) ? self::EDIT_ALL : self::EDIT_INSTRUCTIONS;
    }

    /**
     * Whether the current user can only edit the instructions of an activity (1.3.4): the
     * protection holds them in the course, the activity type is not one they can create, and
     * the site setting limits editing to the instructions.
     *
     * @param int|null $cmid
     * @return int|null the course id when limited, null otherwise
     */
    public static function limited_by_cm(?int $cmid): ?int {
        global $DB;
        if (empty($cmid) || self::get_mode() === self::MODE_OFF || self::get_edit_mode() !== self::EDIT_INSTRUCTIONS) {
            return null;
        }
        $cm = $DB->get_record_sql(
            'SELECT cm.course, m.name FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module WHERE cm.id = ?',
            [$cmid]
        );
        if (!$cm || self::is_allowed_module((string)$cm->name) || !self::is_protected_user((int)$cm->course)) {
            return null;
        }
        // In a locked section nothing can be changed anyway: the section lock answers, as before.
        $section = manager::get_cm_section($cmid);
        if ($section && manager::is_locked_for_user($section)) {
            return null;
        }
        return (int)$cm->course;
    }

    /**
     * Same as {@see limited_by_cm()} given the instance of an activity.
     *
     * @param string $modname
     * @param int|null $instanceid
     * @return int|null
     */
    public static function limited_by_instance(string $modname, ?int $instanceid): ?int {
        global $DB;
        if (empty($instanceid) || self::get_mode() === self::MODE_OFF || self::get_edit_mode() !== self::EDIT_INSTRUCTIONS) {
            return null;
        }
        $cmid = $DB->get_field_sql(
            'SELECT cm.id FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module WHERE m.name = ? AND cm.instance = ?',
            [$modname, $instanceid]
        );
        return $cmid ? self::limited_by_cm((int)$cmid) : null;
    }

    /**
     * The instructions ("consigna") of an activity type: the fields a protected role can still
     * edit when editing is limited to the instructions (1.3.4). Every type has its description;
     * Assignment adds the activity instructions and the additional files, and Workshop the
     * instructions for submission and for assessment. Only fields that exist in this Moodle
     * version are returned.
     *
     * @param string $modname
     * @return array[] each with: field (or null for files only), filearea, type (editor or files), label
     */
    public static function instruction_fields(string $modname): array {
        global $DB;
        $modname = clean_param($modname, PARAM_PLUGIN);
        if ($modname === '' || !\core_component::get_component_directory('mod_' . $modname)) {
            return [];
        }
        $columns = $DB->get_columns($modname);
        $fields = [];
        if (isset($columns['intro'], $columns['introformat']) && plugin_supports('mod', $modname, FEATURE_MOD_INTRO, true)) {
            $fields[] = ['field' => 'intro', 'filearea' => 'intro', 'type' => 'editor',
                'label' => get_string('moduleintro')];
        }
        $extra = [
            'assign' => [
                ['field' => 'activity', 'filearea' => 'activityattachment', 'type' => 'editor',
                    'label' => ['activityeditor', 'mod_assign']],
                ['field' => null, 'filearea' => 'introattachment', 'type' => 'files',
                    'label' => ['introattachments', 'mod_assign']],
            ],
            'workshop' => [
                ['field' => 'instructauthors', 'filearea' => 'instructauthors', 'type' => 'editor',
                    'label' => ['instructauthors', 'mod_workshop']],
                ['field' => 'instructreviewers', 'filearea' => 'instructreviewers', 'type' => 'editor',
                    'label' => ['instructreviewers', 'mod_workshop']],
            ],
        ];
        foreach ($extra[$modname] ?? [] as $definition) {
            $field = $definition['field'];
            if ($field !== null && !isset($columns[$field], $columns[$field . 'format'])) {
                continue;
            }
            $definition['label'] = get_string($definition['label'][0], $definition['label'][1]);
            $fields[] = $definition;
        }
        return $fields;
    }

    /**
     * Message shown to someone who tries to change more than the instructions (1.3.4).
     *
     * @return string plain text
     */
    public static function get_limited_message(): string {
        return get_string('protectlimitedmessage', 'local_sectionlock');
    }

    /**
     * Whether the activities of a course are protected.
     *
     * @param int $courseid
     * @return bool
     */
    public static function is_course_protected(int $courseid): bool {
        global $DB;
        if ($courseid <= 0 || $courseid == SITEID) {
            return false;
        }
        $mode = self::get_mode();
        if ($mode === self::MODE_OFF) {
            return false;
        }
        if ($mode === self::MODE_ALL) {
            return true;
        }
        if (!array_key_exists($courseid, self::$courses)) {
            self::$courses[$courseid] = $DB->record_exists('local_sectionlock_prot', ['courseid' => $courseid]);
        }
        return self::$courses[$courseid];
    }

    /**
     * Turn the protection of one course on or off (used in the "selected courses" mode).
     *
     * @param int $courseid
     * @param bool $protected
     */
    public static function set_course_protected(int $courseid, bool $protected): void {
        global $DB;
        if ($protected) {
            if (!$DB->record_exists('local_sectionlock_prot', ['courseid' => $courseid])) {
                $DB->insert_record('local_sectionlock_prot', (object)[
                    'courseid' => $courseid,
                    'timecreated' => time(),
                ]);
            }
        } else {
            $DB->delete_records('local_sectionlock_prot', ['courseid' => $courseid]);
        }
        self::reset_caches();
    }

    /**
     * Whether a user is held by the protection in a course.
     *
     * @param int $courseid
     * @param int|null $userid defaults to the current user
     * @return bool
     */
    public static function is_protected_user(int $courseid, ?int $userid = null): bool {
        global $USER;
        $userid = $userid ?? (int)$USER->id;
        if (empty($userid) || isguestuser($userid) || !self::is_course_protected($courseid)) {
            return false;
        }
        $key = $courseid . ':' . $userid;
        if (array_key_exists($key, self::$decisions)) {
            return self::$decisions[$key];
        }
        $decision = false;
        $roles = self::get_roles();
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        if ($roles && $context && !has_capability('local/sectionlock:bypassactivitylock', $context, $userid)) {
            $decision = (bool)array_intersect_key(manager::get_user_roleids($context, $userid), $roles);
        }
        self::$decisions[$key] = $decision;
        return $decision;
    }

    /**
     * Whether the current user is held by the protection for a course module.
     *
     * @param int|null $cmid
     * @return int|null the course id when held, null otherwise
     */
    public static function held_by_cm(?int $cmid): ?int {
        global $DB;
        if (empty($cmid)) {
            return null;
        }
        $courseid = (int)$DB->get_field('course_modules', 'course', ['id' => $cmid]);
        return ($courseid && self::is_protected_user($courseid)) ? $courseid : null;
    }

    /**
     * Whether the current user is held by the protection for a section that holds activities.
     * Deleting or duplicating an empty section is allowed.
     *
     * @param int|null $sectionid
     * @return int|null the course id when held, null otherwise
     */
    public static function held_by_section(?int $sectionid): ?int {
        global $DB;
        if (empty($sectionid)) {
            return null;
        }
        $courseid = (int)$DB->get_field('course_sections', 'course', ['id' => $sectionid]);
        if (!$courseid || !self::is_protected_user($courseid)) {
            return null;
        }
        $hascms = $DB->record_exists_select(
            'course_modules',
            'section = :section AND deletioninprogress = 0',
            ['section' => $sectionid]
        );
        return $hascms ? $courseid : null;
    }

    /**
     * Same as {@see held_by_section()} given a course and a section number.
     *
     * @param int|null $courseid
     * @param int|null $sectionnum
     * @return int|null
     */
    public static function held_by_section_number(?int $courseid, ?int $sectionnum): ?int {
        global $DB;
        if (empty($courseid) || $sectionnum === null || $sectionnum < 0) {
            return null;
        }
        $sectionid = $DB->get_field('course_sections', 'id', ['course' => $courseid, 'section' => $sectionnum]);
        return $sectionid ? self::held_by_section((int)$sectionid) : null;
    }

    /**
     * Whether the current user is held by the protection in a course.
     *
     * @param int|null $courseid
     * @return int|null the course id when held, null otherwise
     */
    public static function held_by_course(?int $courseid): ?int {
        return (!empty($courseid) && self::is_protected_user((int)$courseid)) ? (int)$courseid : null;
    }

    /**
     * Message shown to someone who tries a blocked action.
     *
     * @return string plain text
     */
    public static function get_message(): string {
        $message = trim((string)get_config('local_sectionlock', 'protectmessage'));
        if ($message === '') {
            $message = get_string('protectmessagedefault', 'local_sectionlock');
        }
        return $message;
    }

    /**
     * Remove the data of a deleted course.
     *
     * @param int $courseid
     */
    public static function delete_course_data(int $courseid): void {
        global $DB;
        $DB->delete_records('local_sectionlock_prot', ['courseid' => $courseid]);
        self::reset_caches();
    }

    /** Short name of the role that keeps full rights over activities ("Gestor de actividades"). */
    public const BYPASS_ROLE = 'activitylockbypass';

    /** Short name of the role that can only give or take away the BYPASS_ROLE. */
    public const ASSIGNER_ROLE = 'activitylockassigner';

    /** @var bool Set while the plugin itself removes an activity it must undo. */
    protected static $undoing = false;

    /**
     * Create the two roles of the activity protection if they do not exist yet.
     * An existing role is never changed.
     *
     * - BYPASS_ROLE allows local/sectionlock:bypassactivitylock and (since 1.3.1)
     *   local/sectionlock:bypass. It is given on top of the teacher role, at course, category
     *   or site level, to the people who keep full rights over activities and locked sections.
     *   Inside the activities of locked sections, {@see override_sync} gives this role back the
     *   capabilities that the locked roles lose there.
     * - ASSIGNER_ROLE only allows moodle/role:assign, and may assign BYPASS_ROLE and no
     *   other role. It lets someone give that role to others without being a manager.
     *
     * @return int[] [bypass role id, assigner role id]
     */
    public static function ensure_roles(): array {
        global $DB;
        $syscontextid = \context_system::instance()->id;
        $levels = [CONTEXT_SYSTEM, CONTEXT_COURSECAT, CONTEXT_COURSE];

        $bypassid = (int)$DB->get_field('role', 'id', ['shortname' => self::BYPASS_ROLE]);
        $newbypass = false;
        if (!$bypassid) {
            // Make sure the capability exists before it is given to the role.
            update_capabilities('local_sectionlock');
            $bypassid = (int)create_role(
                self::site_string('bypassrolename'),
                self::BYPASS_ROLE,
                self::site_string('bypassroledesc')
            );
            set_role_contextlevels($bypassid, $levels);
            assign_capability('local/sectionlock:bypassactivitylock', CAP_ALLOW, $bypassid, $syscontextid, true);
            self::grant_section_bypass($bypassid);
            $newbypass = true;
        }

        $assignerid = (int)$DB->get_field('role', 'id', ['shortname' => self::ASSIGNER_ROLE]);
        $newassigner = false;
        if (!$assignerid) {
            $assignerid = (int)create_role(
                self::site_string('assignerrolename'),
                self::ASSIGNER_ROLE,
                self::site_string('assignerroledesc')
            );
            set_role_contextlevels($assignerid, $levels);
            assign_capability('moodle/role:assign', CAP_ALLOW, $assignerid, $syscontextid, true);
            core_role_set_assign_allowed($assignerid, $bypassid);
            $newassigner = true;
        }

        // Managers can give both roles (site administrators always can).
        $managerids = $DB->get_fieldset_select('role', 'id', 'archetype = ?', ['manager']);
        foreach ($managerids as $managerid) {
            foreach ([[$newbypass, $bypassid], [$newassigner, $assignerid]] as [$isnew, $roleid]) {
                if ($isnew && !$DB->record_exists('role_allow_assign', ['roleid' => $managerid, 'allowassign' => $roleid])) {
                    core_role_set_assign_allowed($managerid, $roleid);
                }
            }
        }
        return [$bypassid, $assignerid];
    }

    /**
     * Give a role the "Bypass section locks" capability in its definition, unless the role
     * definition already says something about it (an administrator's choice is kept).
     *
     * @param int $roleid
     * @return bool true if the capability was added
     */
    public static function grant_section_bypass(int $roleid): bool {
        global $DB;
        $syscontextid = \context_system::instance()->id;
        $conditions = [
            'roleid' => $roleid,
            'contextid' => $syscontextid,
            'capability' => 'local/sectionlock:bypass',
        ];
        if ($DB->record_exists('role_capabilities', $conditions)) {
            return false;
        }
        update_capabilities('local_sectionlock');
        assign_capability('local/sectionlock:bypass', CAP_ALLOW, $roleid, $syscontextid, true);
        return true;
    }

    /**
     * The "Activity manager" role, when its definition lets it bypass section locks.
     *
     * Only then does the plugin give it back, inside the activities of locked sections, the
     * capabilities taken from the locked roles. An administrator who removes the bypass from
     * the role definition goes back to the 1.3.0 behaviour.
     *
     * @return int|null role id
     */
    public static function get_activity_manager_roleid(): ?int {
        global $DB;
        $roleid = (int)$DB->get_field('role', 'id', ['shortname' => self::BYPASS_ROLE]);
        if (!$roleid) {
            return null;
        }
        $permission = $DB->get_field('role_capabilities', 'permission', [
            'roleid' => $roleid,
            'contextid' => \context_system::instance()->id,
            'capability' => 'local/sectionlock:bypass',
        ]);
        return ($permission !== false && (int)$permission === CAP_ALLOW) ? $roleid : null;
    }

    /**
     * A string of this plugin in the site's default language (role names are stored once).
     *
     * @param string $identifier
     * @return string
     */
    protected static function site_string(string $identifier): string {
        global $CFG;
        return get_string_manager()->get_string($identifier, 'local_sectionlock', null, $CFG->lang ?? null);
    }

    /**
     * Last barrier before an activity is deleted (pre_course_module_delete callback).
     * The request guard and the web service check stop deleting first, with a message;
     * this only acts if some other path reaches the deletion.
     *
     * @param \stdClass $cm course_modules record
     * @throws protected_exception
     */
    public static function pre_course_module_delete($cm): void {
        global $DB;
        if (self::$undoing || empty($cm->course) || !self::is_protected_user((int)$cm->course)) {
            return;
        }
        if (!empty($cm->deletioninprogress)) {
            // Deletion queued for the background task: bring the activity back.
            $DB->set_field('course_modules', 'deletioninprogress', 0, ['id' => $cm->id]);
            rebuild_course_cache((int)$cm->course, true);
        }
        throw new protected_exception();
    }

    /**
     * Last barrier after an activity is created: if someone held by the protection managed
     * to create one by a path the plugin does not know, it is removed straight away.
     *
     * @param int $courseid
     * @param int $cmid
     * @param int $userid who created it
     */
    public static function course_module_created(int $courseid, int $cmid, int $userid): void {
        global $CFG, $DB;
        if (!$userid || !self::is_protected_user($courseid, $userid)) {
            return;
        }
        $modname = $DB->get_field_sql(
            'SELECT m.name FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module WHERE cm.id = ?',
            [$cmid]
        );
        if ($modname && self::is_allowed_module((string)$modname)) {
            // An activity type that protected roles can still create (1.3.2).
            return;
        }
        require_once($CFG->dirroot . '/course/lib.php');
        self::$undoing = true;
        try {
            course_delete_module($cmid);
        } finally {
            self::$undoing = false;
        }
    }

    /**
     * Freeze the ID number in the activity settings form (coursemodule_definition_after_data).
     *
     * @param \moodleform_mod $formwrapper
     * @param \MoodleQuickForm $mform
     */
    public static function definition_after_data($formwrapper, $mform): void {
        $cm = $formwrapper->get_coursemodule();
        $course = $formwrapper->get_course();
        if (empty($cm) || empty($course->id) || !$mform->elementExists('cmidnumber')) {
            return;
        }
        if (!self::is_protected_user((int)$course->id)) {
            return;
        }
        $mform->setConstant('cmidnumber', (string)$cm->idnumber);
        $mform->hardFreeze('cmidnumber');
        $element = $mform->getElement('cmidnumber');
        $element->setLabel(get_string('idnumbermod') . ' ' .
            \html_writer::span(s(get_string('idnumberprotected', 'local_sectionlock')), 'text-muted small d-block'));
    }

    /**
     * Refuse a changed ID number (coursemodule_validation).
     *
     * @param \moodleform_mod $formwrapper
     * @param array $data
     * @return array errors
     */
    public static function validation($formwrapper, $data): array {
        $cm = $formwrapper->get_coursemodule();
        $course = $formwrapper->get_course();
        if (empty($cm) || empty($course->id) || !array_key_exists('cmidnumber', (array)$data)) {
            return [];
        }
        if (!self::is_protected_user((int)$course->id)) {
            return [];
        }
        if (trim((string)$data['cmidnumber']) !== trim((string)$cm->idnumber)) {
            return ['cmidnumber' => s(get_string('idnumberprotected', 'local_sectionlock'))];
        }
        return [];
    }
}
