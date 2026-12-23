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
 * Server-side guard: stops course editing requests that target a locked section.
 *
 * Sections have no context of their own in Moodle, so a role override cannot
 * protect them. Instead, every core endpoint that edits a section, or the
 * activities inside it, is inspected right after Moodle's setup (after_config)
 * and the request is stopped before the core script runs.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class guard {
    /** @var string[] Scripts inspected, mapped to the method that inspects them. */
    public const HANDLERS = [
        '/course/editsection.php' => 'check_editsection',
        '/course/modedit.php' => 'check_modedit',
        '/course/mod.php' => 'check_mod',
        '/course/modduplicate.php' => 'check_modduplicate',
        '/course/view.php' => 'check_view',
        '/course/format/update.php' => 'check_format_update',
        '/course/rest.php' => 'check_rest',
        '/course/dndupload.php' => 'check_dndupload',
        '/lib/ajax/service.php' => 'check_ajax_service',
        '/backup/restore.php' => 'check_restore',
    ];

    /** @var string[] courseformat state actions that never change anything. */
    public const READONLY_ACTIONS = [
        'cm_state', 'section_state', 'course_state',
        'section_content_collapsed', 'section_content_expanded',
        'section_index_collapsed', 'section_index_expanded',
        'section_add', 'section_duplicate',
    ];

    /**
     * Entry point, called from the after_config callback/hook.
     */
    public static function check_request(): void {
        global $SCRIPT, $CFG;

        if (CLI_SCRIPT || during_initial_install() || !empty($CFG->upgraderunning) || empty($SCRIPT)) {
            return;
        }
        if (!isset(self::HANDLERS[$SCRIPT]) && !isset(protection_guard::HANDLERS[$SCRIPT])) {
            return;
        }
        if (!isloggedin() || isguestuser()) {
            return;
        }
        if (!get_config('local_sectionlock', 'version')) {
            return;
        }

        if (isset(self::HANDLERS[$SCRIPT])) {
            $method = self::HANDLERS[$SCRIPT];
            try {
                $locked = self::$method();
            } catch (\Throwable $e) {
                // Malformed parameters: let the core script validate and report them.
                debugging('local_sectionlock: ' . $e->getMessage(), DEBUG_DEVELOPER);
                $locked = null;
            }
            if ($locked) {
                self::deny($locked);
            }
        }

        // Activity protection (1.3.0): delete, duplicate, create, import and restore.
        try {
            $protectedcourse = protection_guard::check_script($SCRIPT);
        } catch (\Throwable $e) {
            debugging('local_sectionlock: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return;
        }
        if ($protectedcourse) {
            if (protection_guard::$redirect) {
                // Settings of an activity whose instructions are all that can change (1.3.4).
                redirect(protection_guard::$redirect);
            }
            if (protection_guard::$reason === protection_guard::STOP_LIMITED) {
                self::deny_limited($protectedcourse);
            }
            self::deny_protected($protectedcourse);
        }
    }

    /**
     * Section the user is locked out of, given a section id.
     *
     * @param int|null $sectionid
     * @return \stdClass|null the locked section, or null if allowed
     */
    protected static function locked_section(?int $sectionid): ?\stdClass {
        if (empty($sectionid)) {
            return null;
        }
        $section = manager::get_section($sectionid);
        if ($section && manager::is_locked_for_user($section)) {
            return $section;
        }
        return null;
    }

    /**
     * Section the user is locked out of, given a course and section number.
     *
     * @param int|null $courseid
     * @param int|null $sectionnum
     * @return \stdClass|null
     */
    protected static function locked_section_by_number(?int $courseid, ?int $sectionnum): ?\stdClass {
        if (empty($courseid) || $sectionnum === null || $sectionnum < 0) {
            return null;
        }
        $section = manager::get_section_by_number($courseid, $sectionnum);
        if ($section && manager::is_locked_for_user($section)) {
            return $section;
        }
        return null;
    }

    /**
     * Section the user is locked out of, given a course module id.
     *
     * @param int|null $cmid
     * @return \stdClass|null
     */
    protected static function locked_cm(?int $cmid): ?\stdClass {
        if (empty($cmid)) {
            return null;
        }
        $section = manager::get_cm_section($cmid);
        if ($section && manager::is_locked_for_user($section)) {
            return $section;
        }
        return null;
    }

    /**
     * First non-null value.
     *
     * @param \stdClass|null ...$sections
     * @return \stdClass|null
     */
    protected static function first(?\stdClass ...$sections): ?\stdClass {
        foreach ($sections as $section) {
            if ($section) {
                return $section;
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
     * Read an array of integers request parameter without throwing.
     *
     * @param string $name
     * @return int[]
     */
    protected static function intarrayparam(string $name): array {
        return request::intarray($name);
    }

    /**
     * course/editsection.php: edit, delete or restrict a section.
     *
     * @return \stdClass|null
     */
    protected static function check_editsection(): ?\stdClass {
        return self::locked_section(self::intparam('id'));
    }

    /**
     * course/modedit.php: add or update an activity.
     *
     * @return \stdClass|null
     */
    protected static function check_modedit(): ?\stdClass {
        if ($update = self::intparam('update')) {
            return self::locked_cm($update);
        }
        if (request::has('add')) {
            return self::first(
                self::locked_section(self::intparam('sectionid')),
                self::locked_section_by_number(self::intparam('course'), self::intparam('section'))
            );
        }
        return null;
    }

    /**
     * course/mod.php: legacy activity actions (add, update, delete, duplicate, hide, show, move...).
     *
     * @return \stdClass|null
     */
    protected static function check_mod(): ?\stdClass {
        global $USER;
        if (request::has('add')) {
            return self::first(
                self::locked_section(self::intparam('sectionid')),
                self::locked_section_by_number(self::intparam('id'), self::intparam('section'))
            );
        }
        $checks = [];
        foreach (['update', 'duplicate', 'delete', 'hide', 'show', 'stealth', 'copy', 'moveto'] as $param) {
            $checks[] = self::locked_cm(self::intparam($param));
        }
        $checks[] = self::locked_section(self::intparam('movetosection'));
        if (self::intparam('moveto') || self::intparam('movetosection')) {
            // The activity being moved was stored in the session by a previous "copy" request.
            $checks[] = self::locked_cm(!empty($USER->activitycopy) ? (int)$USER->activitycopy : null);
        }
        if (self::intparam('indent') || self::intparam('groupmode', -1) > -1) {
            $checks[] = self::locked_cm(self::intparam('id'));
        }
        return self::first(...$checks);
    }

    /**
     * course/modduplicate.php (older versions).
     *
     * @return \stdClass|null
     */
    protected static function check_modduplicate(): ?\stdClass {
        return self::locked_cm(self::intparam('cmid'));
    }

    /**
     * course/view.php: legacy section hide/show/move links.
     *
     * @return \stdClass|null
     */
    protected static function check_view(): ?\stdClass {
        global $USER;
        $courseid = self::intparam('id');
        $checks = [];
        if ($courseid) {
            foreach (['hide', 'show'] as $param) {
                if ($num = self::intparam($param)) {
                    $checks[] = self::locked_section_by_number($courseid, $num);
                }
            }
            if (self::intparam('move') && ($num = self::intparam('section')) !== null) {
                $checks[] = self::locked_section_by_number($courseid, $num);
            }
            // Keep the activity overrides in sync when a teacher enters editing mode.
            $edit = request::scalar('edit');
            $editing = ($edit !== null && clean_param($edit, PARAM_BOOL)) || !empty($USER->editing);
            if ($editing && manager::course_has_locks($courseid)) {
                try {
                    override_sync::sync_course($courseid);
                } catch (\Throwable $e) {
                    debugging('local_sectionlock: ' . $e->getMessage(), DEBUG_DEVELOPER);
                }
            }
        }
        return self::first(...$checks);
    }

    /**
     * course/format/update.php: non-JS fallback of the course editor (Moodle 4.4+).
     *
     * @return \stdClass|null
     */
    protected static function check_format_update(): ?\stdClass {
        $ids = self::intarrayparam('ids');
        if (!$ids && ($id = self::intparam('id'))) {
            $ids = [$id];
        }
        $action = request::text('action', PARAM_ALPHANUMEXT);
        return self::check_state_action($action, $ids, self::intparam('targetsectionid'), self::intparam('targetcmid'));
    }

    /**
     * A course editor state action (core_courseformat_update_course and course/format/update.php).
     *
     * @param string $action
     * @param int[] $ids
     * @param int|null $targetsectionid
     * @param int|null $targetcmid
     * @return \stdClass|null
     */
    protected static function check_state_action(
        string $action,
        array $ids,
        ?int $targetsectionid,
        ?int $targetcmid
    ): ?\stdClass {
        if (in_array($action, self::READONLY_ACTIONS)) {
            return null;
        }
        $checks = [];
        if (strpos($action, 'section_') === 0) {
            // Section actions (move, delete, hide, show...) only touch the sections in ids.
            foreach ($ids as $id) {
                $checks[] = self::locked_section((int)$id);
            }
        } else {
            // Activity actions, and any action added in the future: check what is touched and where it goes.
            if (strpos($action, 'cm_') === 0) {
                foreach ($ids as $id) {
                    $checks[] = self::locked_cm((int)$id);
                }
            }
            $checks[] = self::locked_section($targetsectionid);
            $checks[] = self::locked_cm($targetcmid);
        }
        return self::first(...$checks);
    }

    /**
     * course/rest.php: legacy (YUI) drag and drop and editing.
     *
     * @return \stdClass|null
     */
    protected static function check_rest(): ?\stdClass {
        $courseid = self::intparam('courseId');
        $class = request::text('class', PARAM_ALPHA);
        $id = self::intparam('id');
        if ($class === 'section') {
            // Here the id is the section number.
            return self::locked_section_by_number($courseid, $id);
        }
        if ($class === 'resource') {
            $checks = [self::locked_cm($id), self::locked_cm(self::intparam('beforeId'))];
            $sectionnum = self::intparam('sectionId');
            if ($sectionnum !== null) {
                $checks[] = self::locked_section_by_number($courseid, $sectionnum);
            }
            return self::first(...$checks);
        }
        return null;
    }

    /**
     * course/dndupload.php: files dropped onto a section.
     *
     * @return \stdClass|null
     */
    protected static function check_dndupload(): ?\stdClass {
        return self::locked_section_by_number(self::intparam('course'), self::intparam('section'));
    }

    /**
     * lib/ajax/service.php: web service calls made by the course editor.
     *
     * @return \stdClass|null
     */
    protected static function check_ajax_service(): ?\stdClass {
        $requests = self::get_ajax_requests();
        foreach ($requests as $request) {
            if (!is_array($request) || empty($request['methodname'])) {
                continue;
            }
            $args = (isset($request['args']) && is_array($request['args'])) ? $request['args'] : [];
            if ($locked = self::check_external_function((string)$request['methodname'], $args)) {
                return $locked;
            }
        }
        return null;
    }

    /**
     * Decode the batch of requests sent to lib/ajax/service.php.
     *
     * @return array
     */
    protected static function get_ajax_requests(): array {
        return request::ajax_requests();
    }

    /**
     * Restoring a backup over a course ("delete the contents and restore") would
     * wipe its locked sections.
     *
     * @return \stdClass|null
     */
    protected static function check_restore(): ?\stdClass {
        $target = self::intparam('target');
        // The backup classes are not loaded yet: 0 is backup::TARGET_CURRENT_DELETING, 3 is TARGET_EXISTING_DELETING.
        if (!in_array($target, [0, 3], true)) {
            return null;
        }
        return self::first_locked_section(self::intparam('targetid'));
    }

    /**
     * First section of a course the user is locked out of.
     *
     * @param int|null $courseid
     * @return \stdClass|null
     */
    protected static function first_locked_section(?int $courseid): ?\stdClass {
        if (empty($courseid)) {
            return null;
        }
        $locked = manager::get_user_locked_sections($courseid);
        if (!$locked) {
            return null;
        }
        return manager::get_section((int)array_key_first($locked));
    }

    /**
     * Check a web service call before it runs (mobile app, token web services and
     * AJAX), from the override_webservice_execution callback.
     *
     * @param \stdClass $function external function info
     * @param array $params validated parameters, in declaration order
     * @throws locked_exception when the call would change a locked section
     */
    public static function check_webservice($function, array $params): void {
        global $CFG;
        if (during_initial_install() || !empty($CFG->upgraderunning) || !isloggedin() || isguestuser()) {
            return;
        }
        $name = (string)($function->name ?? '');
        $keys = isset($function->parameters_desc->keys) ? array_keys($function->parameters_desc->keys) : [];
        $args = (count($keys) === count($params)) ? array_combine($keys, $params) : [];
        try {
            if ($name === 'core_course_import_course') {
                $locked = !empty($args['deletecontent']) ? self::first_locked_section((int)($args['importto'] ?? 0)) : null;
            } else {
                $locked = self::check_external_function($name, $args);
            }
        } catch (\Throwable $e) {
            debugging('local_sectionlock: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return;
        }
        if ($locked) {
            throw new locked_exception();
        }
        try {
            if ($name === 'core_course_import_course') {
                $protectedcourse = protection::held_by_course((int)($args['importto'] ?? 0));
            } else {
                $protectedcourse = protection_guard::check_external_function($name, $args);
            }
        } catch (\Throwable $e) {
            debugging('local_sectionlock: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return;
        }
        if ($protectedcourse) {
            if (protection_guard::$reason === protection_guard::STOP_LIMITED) {
                throw new protected_exception(protection::get_limited_message());
            }
            throw new protected_exception();
        }
    }

    /**
     * Check one external function call.
     *
     * @param string $methodname
     * @param array $args
     * @return \stdClass|null
     */
    public static function check_external_function(string $methodname, array $args): ?\stdClass {
        $int = function ($key) use ($args): ?int {
            return (isset($args[$key]) && is_scalar($args[$key]) && $args[$key] !== '') ? (int)$args[$key] : null;
        };
        switch ($methodname) {
            case 'core_courseformat_update_course':
                $ids = [];
                if (isset($args['ids']) && is_array($args['ids'])) {
                    $ids = array_map('intval', array_filter($args['ids'], 'is_scalar'));
                }
                $action = clean_param((string)($args['action'] ?? ''), PARAM_ALPHANUMEXT);
                return self::check_state_action($action, $ids, $int('targetsectionid'), $int('targetcmid'));

            case 'core_courseformat_create_module':
                return self::first(
                    self::locked_section_by_number($int('courseid'), $int('targetsectionnum')),
                    self::locked_cm($int('targetcmid'))
                );

            case 'core_courseformat_new_module':
                return self::first(self::locked_section($int('targetsectionid')), self::locked_cm($int('targetcmid')));

            case 'core_course_edit_module':
                return self::locked_cm($int('id'));

            case 'core_course_edit_section':
                return self::locked_section($int('id'));

            case 'core_course_delete_modules':
                $checks = [];
                foreach ((isset($args['cmids']) && is_array($args['cmids'])) ? $args['cmids'] : [] as $cmid) {
                    $checks[] = is_scalar($cmid) ? self::locked_cm((int)$cmid) : null;
                }
                return self::first(...$checks);

            case 'core_update_inplace_editable':
                $component = (string)($args['component'] ?? '');
                $itemtype = (string)($args['itemtype'] ?? '');
                if ($component !== 'core_course' && strpos($component, 'format_') !== 0) {
                    return null;
                }
                if ($itemtype === 'activityname') {
                    return self::locked_cm($int('itemid'));
                }
                if (in_array($itemtype, ['sectionname', 'sectionnamenl'])) {
                    return self::locked_section($int('itemid'));
                }
                return null;
        }
        return null;
    }

    /**
     * Stop a request that would change more than the instructions of an activity (1.3.4).
     *
     * @param int $courseid
     */
    protected static function deny_limited(int $courseid): void {
        $message = s(protection::get_limited_message());
        self::stop($message, 'activitylimited', new \moodle_url('/course/view.php', ['id' => $courseid]));
    }

    /**
     * Stop the request with an explanation, in the shape the caller expects.
     *
     * @param \stdClass $section the locked section
     */
    protected static function deny(\stdClass $section): void {
        // Core JavaScript shows error messages as HTML, so the text is always escaped.
        $message = s(manager::get_locked_message());
        $section = manager::resolve_section($section);
        $url = new \moodle_url('/course/view.php', ['id' => $section->course]);
        if (!empty($section->section)) {
            $url->set_anchor('section-' . $section->section);
        }
        self::stop($message, 'sectionlocked', $url);
    }

    /**
     * Stop a request blocked by the activity protection.
     *
     * @param int $courseid
     */
    protected static function deny_protected(int $courseid): void {
        $message = s(protection::get_message());
        self::stop($message, 'activityprotected', new \moodle_url('/course/view.php', ['id' => $courseid]));
    }

    /**
     * Stop the request with an explanation, in the shape the caller expects.
     *
     * @param string $message already escaped
     * @param string $errorcode
     * @param \moodle_url $url where a normal page request goes back to
     */
    protected static function stop(string $message, string $errorcode, \moodle_url $url): void {
        global $SCRIPT;
        if ($SCRIPT === '/lib/ajax/service.php') {
            $requests = self::get_ajax_requests();
            $exception = [
                'message' => $message,
                'errorcode' => $errorcode,
                'link' => '',
                'moreinfourl' => '',
            ];
            $responses = [];
            foreach (array_keys($requests) as $index) {
                $responses[$index] = ['error' => true, 'exception' => $exception];
            }
            self::send_json(array_values($responses));
        }

        if (defined('AJAX_SCRIPT') && AJAX_SCRIPT) {
            self::send_json(['error' => $message, 'errorcode' => $errorcode]);
        }

        redirect($url, $message, null, \core\output\notification::NOTIFY_INFO);
    }

    /**
     * Send a JSON response and stop.
     *
     * @param array $data
     */
    protected static function send_json(array $data): void {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }
        echo json_encode($data);
        exit;
    }
}
