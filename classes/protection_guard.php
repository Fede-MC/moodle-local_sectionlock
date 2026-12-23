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
 * Request checks of the activity protection (delete, duplicate, create, import, restore).
 *
 * Each check returns the id of the course whose protection stops the request, or null.
 * The plugin changes no role permissions: these checks, the web service pre-check and the
 * backstops in protection (delete callback and creation observer) are the whole barrier.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class protection_guard {
    /** @var string[] Scripts inspected, mapped to the method that inspects them. */
    public const HANDLERS = [
        '/course/modedit.php' => 'check_modedit',
        '/course/mod.php' => 'check_mod',
        '/course/modduplicate.php' => 'check_modduplicate',
        '/course/view.php' => 'check_view',
        '/course/editsection.php' => 'check_editsection',
        '/course/format/update.php' => 'check_format_update',
        '/course/dndupload.php' => 'check_dndupload',
        '/lib/ajax/service.php' => 'check_ajax_service',
        '/backup/import.php' => 'check_import',
        '/backup/restore.php' => 'check_restore',
        '/admin/tool/recyclebin/index.php' => 'check_recyclebin',
        '/course/editbulkcompletion.php' => 'check_bulkcompletion',
        '/mod/quiz/edit.php' => 'check_content',
        '/mod/quiz/edit_rest.php' => 'check_content',
        '/mod/book/edit.php' => 'check_content',
        '/mod/book/delete.php' => 'check_content',
        '/mod/book/move.php' => 'check_content',
        '/mod/book/show.php' => 'check_content',
        '/mod/book/tool/importhtml/index.php' => 'check_content',
        '/mod/lesson/edit.php' => 'check_content',
        '/mod/lesson/editpage.php' => 'check_content',
        '/mod/lesson/import.php' => 'check_content',
        '/mod/lesson/lesson.php' => 'check_content',
        '/mod/feedback/edit.php' => 'check_content',
        '/mod/feedback/edit_item.php' => 'check_content',
        '/mod/feedback/import.php' => 'check_content',
        '/mod/feedback/use_templ.php' => 'check_content',
        '/mod/feedback/manage_templates.php' => 'check_content',
        '/mod/data/field.php' => 'check_content',
        '/mod/data/templates.php' => 'check_content',
        '/mod/data/preset.php' => 'check_content',
        '/mod/folder/edit.php' => 'check_content',
        '/mod/glossary/editcategories.php' => 'check_content',
        '/mod/workshop/editform.php' => 'check_content',
    ];

    /**
     * Pages that change the content of an activity (questions, chapters, pages, fields...),
     * closed when editing is limited to the instructions (1.3.4). Each page names the request
     * parameters that identify the activity: [parameter, null] for a course module id,
     * [parameter, module name] for an activity instance id.
     */
    public const CONTENT_PAGES = [
        '/mod/quiz/edit.php' => [['cmid', null]],
        '/mod/quiz/edit_rest.php' => [['quizid', 'quiz']],
        '/mod/book/edit.php' => [['cmid', null]],
        '/mod/book/delete.php' => [['id', null]],
        '/mod/book/move.php' => [['id', null]],
        '/mod/book/show.php' => [['id', null]],
        '/mod/book/tool/importhtml/index.php' => [['id', null]],
        '/mod/lesson/edit.php' => [['id', null]],
        '/mod/lesson/editpage.php' => [['id', null]],
        '/mod/lesson/import.php' => [['id', null]],
        '/mod/lesson/lesson.php' => [['id', null]],
        '/mod/feedback/edit.php' => [['id', null]],
        '/mod/feedback/edit_item.php' => [['cmid', null]],
        '/mod/feedback/import.php' => [['id', null]],
        '/mod/feedback/use_templ.php' => [['id', null]],
        '/mod/feedback/manage_templates.php' => [['id', null]],
        '/mod/data/field.php' => [['id', null], ['d', 'data']],
        '/mod/data/templates.php' => [['id', null], ['d', 'data']],
        '/mod/data/preset.php' => [['id', null], ['d', 'data']],
        '/mod/folder/edit.php' => [['id', null]],
        '/mod/glossary/editcategories.php' => [['id', null]],
        '/mod/workshop/editform.php' => [['cmid', null]],
    ];

    /** The request is stopped by the activity protection (delete, duplicate, create...). */
    public const STOP_PROTECTED = 'protected';
    /** The request would change more than the instructions of an activity (1.3.4). */
    public const STOP_LIMITED = 'limited';

    /** @var string Why the last check stopped the request: one of the STOP_ constants. */
    public static $reason = self::STOP_PROTECTED;

    /** @var \moodle_url|null Where to send the user instead of stopping the request (1.3.4). */
    public static $redirect = null;

    /**
     * Check the current request.
     *
     * @param string $script
     * @return int|null course id when the request is stopped
     */
    public static function check_script(string $script): ?int {
        if (!isset(self::HANDLERS[$script]) || protection::get_mode() === protection::MODE_OFF) {
            return null;
        }
        self::$reason = self::STOP_PROTECTED;
        self::$redirect = null;
        $method = self::HANDLERS[$script];
        return self::$method($script);
    }

    /**
     * Mark the stop as "only the instructions can be changed" (1.3.4).
     *
     * @param int|null $courseid
     * @return int|null the same course id
     */
    protected static function limited(?int $courseid): ?int {
        if ($courseid) {
            self::$reason = self::STOP_LIMITED;
        }
        return $courseid;
    }

    /**
     * Read an array of integers from the request without throwing.
     *
     * @param string $name
     * @return int[]
     */
    protected static function intarrayparam(string $name): array {
        return request::intarray($name);
    }

    /**
     * Pages that change the content of an activity (1.3.4).
     *
     * @param string $script
     * @return int|null
     */
    protected static function check_content(string $script = ''): ?int {
        foreach (self::CONTENT_PAGES[$script] ?? [] as [$param, $modname]) {
            $id = self::intparam($param);
            if (!$id) {
                continue;
            }
            $courseid = $modname === null ? protection::limited_by_cm($id) : protection::limited_by_instance($modname, $id);
            return self::limited($courseid);
        }
        return null;
    }

    /**
     * course/editbulkcompletion.php: change the completion settings of several activities (1.3.4).
     *
     * @return int|null
     */
    protected static function check_bulkcompletion(): ?int {
        foreach (self::intarrayparam('cmid') as $cmid) {
            if ($courseid = protection::limited_by_cm($cmid)) {
                return self::limited($courseid);
            }
        }
        return null;
    }

    /**
     * First non-null value.
     *
     * @param int|null ...$values
     * @return int|null
     */
    protected static function first(?int ...$values): ?int {
        foreach ($values as $value) {
            if ($value) {
                return $value;
            }
        }
        return null;
    }

    /**
     * Read an integer request parameter without throwing.
     *
     * @param string $name
     * @param int|null $default
     * @return int|null
     */
    protected static function intparam(string $name, ?int $default = null): ?int {
        return request::int($name, $default);
    }

    /**
     * Read a text request parameter (such as a module name) without throwing.
     *
     * @param string $name
     * @return string
     */
    protected static function strparam(string $name): string {
        return request::text($name, PARAM_PLUGIN);
    }

    /**
     * Whether a request parameter is present and not empty.
     *
     * @param string $name
     * @return bool
     */
    protected static function hasparam(string $name): bool {
        return request::has($name);
    }

    /**
     * Course id of a section.
     *
     * @param int|null $sectionid
     * @return int|null
     */
    protected static function section_course(?int $sectionid): ?int {
        global $DB;
        if (empty($sectionid)) {
            return null;
        }
        $courseid = $DB->get_field('course_sections', 'course', ['id' => $sectionid]);
        return $courseid ? (int)$courseid : null;
    }

    /**
     * course/modedit.php?add=...: create an activity.
     *
     * @return int|null
     */
    protected static function check_modedit(): ?int {
        if (self::hasparam('update')) {
            // Settings of an existing activity (1.3.4): when only the instructions can be
            // changed, the settings page is replaced by the instructions page.
            $cmid = (int)self::intparam('update');
            $courseid = protection::limited_by_cm($cmid);
            if ($courseid && !data_submitted()) {
                self::$redirect = new \moodle_url('/local/sectionlock/instructions.php', [
                    'cmid' => $cmid,
                    'return' => self::intparam('return', 0) ? 1 : 0,
                ]);
            }
            return self::limited($courseid);
        }
        if (!self::hasparam('add') || protection::is_allowed_module(self::strparam('add'))) {
            return null;
        }
        return self::first(
            protection::held_by_course(self::intparam('course')),
            protection::held_by_course(self::section_course(self::intparam('sectionid')))
        );
    }

    /**
     * course/mod.php: legacy add, delete and duplicate.
     *
     * @return int|null
     */
    protected static function check_mod(): ?int {
        $checks = [];
        if (self::hasparam('add') && !protection::is_allowed_module(self::strparam('add'))) {
            $checks[] = protection::held_by_course(self::intparam('id'));
            $checks[] = protection::held_by_course(self::section_course(self::intparam('sectionid')));
        }
        foreach (['delete', 'duplicate'] as $param) {
            $checks[] = protection::held_by_cm(self::intparam($param));
        }
        if ($courseid = self::first(...$checks)) {
            return $courseid;
        }
        // Visibility and group mode are settings too (1.3.4).
        foreach (['hide', 'show', 'stealth'] as $param) {
            if ($courseid = protection::limited_by_cm(self::intparam($param))) {
                return self::limited($courseid);
            }
        }
        if (self::intparam('groupmode', -1) > -1) {
            return self::limited(protection::limited_by_cm(self::intparam('id')));
        }
        return null;
    }

    /**
     * course/modduplicate.php (older versions).
     *
     * @return int|null
     */
    protected static function check_modduplicate(): ?int {
        return protection::held_by_cm(self::intparam('cmid'));
    }

    /**
     * course/view.php?duplicatesection=1: duplicate a section with its activities.
     *
     * @return int|null
     */
    protected static function check_view(): ?int {
        if (!self::hasparam('duplicatesection')) {
            return null;
        }
        if ($sectionid = self::intparam('sectionid')) {
            return protection::held_by_section($sectionid);
        }
        return protection::held_by_section_number(self::intparam('id'), self::intparam('section'));
    }

    /**
     * course/editsection.php?delete=1: delete a section with its activities.
     *
     * @return int|null
     */
    protected static function check_editsection(): ?int {
        return self::hasparam('delete') ? protection::held_by_section(self::intparam('id')) : null;
    }

    /**
     * course/format/update.php: non-JS fallback of the course editor (Moodle 4.4+).
     *
     * @return int|null
     */
    protected static function check_format_update(): ?int {
        $ids = request::intarray('ids');
        if (!$ids && ($id = self::intparam('id'))) {
            $ids = [$id];
        }
        $action = request::text('action', PARAM_ALPHANUMEXT);
        return self::check_state_action($action, $ids);
    }

    /**
     * A course editor state action.
     *
     * @param string $action
     * @param int[] $ids
     * @return int|null
     */
    protected static function check_state_action(string $action, array $ids): ?int {
        $checks = [];
        if (in_array($action, ['cm_delete', 'cm_duplicate'], true)) {
            foreach ($ids as $id) {
                $checks[] = protection::held_by_cm((int)$id);
            }
        } else if (in_array($action, ['section_delete', 'section_duplicate'], true)) {
            foreach ($ids as $id) {
                $checks[] = protection::held_by_section((int)$id);
            }
        } else if (in_array($action, self::SETTING_ACTIONS, true)) {
            // Visibility and group mode are settings too (1.3.4).
            foreach ($ids as $id) {
                if ($courseid = protection::limited_by_cm((int)$id)) {
                    return self::limited($courseid);
                }
            }
        }
        return self::first(...$checks);
    }

    /** Course editor actions that change a setting of an activity (1.3.4). */
    public const SETTING_ACTIONS = ['cm_hide', 'cm_show', 'cm_stealth', 'cm_nogroups', 'cm_visiblegroups', 'cm_separategroups'];

    /**
     * course/dndupload.php: files dropped onto the course page become new activities.
     *
     * @return int|null
     */
    protected static function check_dndupload(): ?int {
        if (protection::is_allowed_module(self::strparam('module'))) {
            return null;
        }
        return protection::held_by_course(self::intparam('course'));
    }

    /**
     * backup/import.php: import activities from another course.
     *
     * @return int|null
     */
    protected static function check_import(): ?int {
        return protection::held_by_course(self::intparam('id'));
    }

    /**
     * backup/restore.php: restoring into an existing course creates activities in it.
     *
     * @return int|null
     */
    protected static function check_restore(): ?int {
        global $DB;
        $target = self::intparam('target');
        // The backup classes are not loaded yet: 0 and 1 are the current course, 3 and 4 another existing course.
        if (in_array($target, [3, 4], true)) {
            return protection::held_by_course(self::intparam('targetid'));
        }
        if (in_array($target, [0, 1], true) && ($contextid = self::intparam('contextid'))) {
            $context = $DB->get_record('context', ['id' => $contextid, 'contextlevel' => CONTEXT_COURSE]);
            return $context ? protection::held_by_course((int)$context->instanceid) : null;
        }
        return null;
    }

    /**
     * Recycle bin: bringing back a deleted activity creates a new one.
     *
     * @return int|null
     */
    protected static function check_recyclebin(): ?int {
        global $DB;
        $action = request::text('action', PARAM_ALPHA);
        if ($action !== 'restore' || !($contextid = self::intparam('contextid'))) {
            return null;
        }
        $context = $DB->get_record('context', ['id' => $contextid, 'contextlevel' => CONTEXT_COURSE]);
        return $context ? protection::held_by_course((int)$context->instanceid) : null;
    }

    /**
     * lib/ajax/service.php: web service calls made by the course editor.
     *
     * @return int|null
     */
    protected static function check_ajax_service(): ?int {
        $requests = request::ajax_requests();
        foreach ($requests as $request) {
            if (!is_array($request) || empty($request['methodname'])) {
                continue;
            }
            $args = (isset($request['args']) && is_array($request['args'])) ? $request['args'] : [];
            if ($courseid = self::check_external_function((string)$request['methodname'], $args)) {
                return $courseid;
            }
        }
        return null;
    }

    /**
     * Check one external function call (mobile app, web services and AJAX).
     *
     * @param string $methodname
     * @param array $args
     * @return int|null
     */
    public static function check_external_function(string $methodname, array $args): ?int {
        if (protection::get_mode() === protection::MODE_OFF) {
            return null;
        }
        self::$reason = self::STOP_PROTECTED;
        $int = function ($key) use ($args): ?int {
            return (isset($args[$key]) && is_scalar($args[$key]) && $args[$key] !== '') ? (int)$args[$key] : null;
        };
        switch ($methodname) {
            case 'core_update_inplace_editable':
                // The name of an activity (1.3.4).
                if (($args['component'] ?? '') === 'core_course' && ($args['itemtype'] ?? '') === 'activityname') {
                    return self::limited(protection::limited_by_cm($int('itemid')));
                }
                return null;

            case 'core_courseformat_update_course':
                $ids = [];
                if (isset($args['ids']) && is_array($args['ids'])) {
                    $ids = array_map('intval', array_filter($args['ids'], 'is_scalar'));
                }
                $action = clean_param((string)($args['action'] ?? ''), PARAM_ALPHANUMEXT);
                return self::check_state_action($action, $ids);

            case 'core_courseformat_create_module':
                if (protection::is_allowed_module(is_scalar($args['modname'] ?? null) ? (string)$args['modname'] : '')) {
                    return null;
                }
                return protection::held_by_course($int('courseid'));

            case 'core_courseformat_new_module':
                if (protection::is_allowed_module(is_scalar($args['modname'] ?? null) ? (string)$args['modname'] : '')) {
                    return null;
                }
                return self::first(
                    protection::held_by_course($int('courseid')),
                    protection::held_by_course(self::section_course($int('targetsectionid')))
                );

            case 'core_course_edit_module':
                $action = (string)($args['action'] ?? '');
                if (in_array($action, ['delete', 'duplicate'], true)) {
                    return protection::held_by_cm($int('id'));
                }
                if (in_array($action, ['hide', 'show', 'stealth', 'groupsseparate', 'groupsvisible', 'groupsnone'], true)) {
                    // Visibility and group mode are settings too (1.3.4).
                    return self::limited(protection::limited_by_cm($int('id')));
                }
                return null;

            case 'core_course_delete_modules':
                $checks = [];
                foreach ((isset($args['cmids']) && is_array($args['cmids'])) ? $args['cmids'] : [] as $cmid) {
                    $checks[] = is_scalar($cmid) ? protection::held_by_cm((int)$cmid) : null;
                }
                return self::first(...$checks);

            case 'core_course_edit_section':
                return ((string)($args['action'] ?? '') === 'delete') ? protection::held_by_section($int('id')) : null;

            case 'core_course_import_course':
                return protection::held_by_course($int('importto'));

            case 'core_course_duplicate_course':
                // Creates a new course: not affected.
                return null;
        }
        return null;
    }
}
