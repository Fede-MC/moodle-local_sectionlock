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
 * Event observers for local_sectionlock.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\core\event\course_module_created',
        'callback' => '\local_sectionlock\observer::course_module_created',
        'internal' => false,
    ],
    [
        'eventname' => '\core\event\course_module_updated',
        'callback' => '\local_sectionlock\observer::course_changed',
        'internal' => false,
    ],
    [
        'eventname' => '\core\event\course_module_deleted',
        'callback' => '\local_sectionlock\observer::course_changed',
        'internal' => false,
    ],
    [
        'eventname' => '\core\event\course_content_deleted',
        'callback' => '\local_sectionlock\observer::course_changed',
        'internal' => false,
    ],
    [
        'eventname' => '\core\event\course_section_updated',
        'callback' => '\local_sectionlock\observer::course_section_updated',
        'internal' => false,
    ],
    [
        'eventname' => '\core\event\course_restored',
        'callback' => '\local_sectionlock\observer::course_restored',
        'internal' => false,
    ],
    [
        'eventname' => '\core\event\course_section_deleted',
        'callback' => '\local_sectionlock\observer::course_section_deleted',
        'internal' => false,
    ],
    [
        'eventname' => '\core\event\course_deleted',
        'callback' => '\local_sectionlock\observer::course_deleted',
        'internal' => false,
    ],
    [
        'eventname' => '\core\event\capability_assigned',
        'callback' => '\local_sectionlock\observer::role_capability_changed',
        'internal' => false,
    ],
    [
        'eventname' => '\core\event\capability_unassigned',
        'callback' => '\local_sectionlock\observer::role_capability_changed',
        'internal' => false,
    ],
    [
        'eventname' => '\core\event\role_deleted',
        'callback' => '\local_sectionlock\observer::role_deleted',
        'internal' => false,
    ],
];
