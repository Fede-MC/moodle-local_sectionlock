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
 * English strings for local_sectionlock.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['activityprotected'] = '{$a}';
$string['assignerroledesc'] = 'Can only give or take away the "Activity manager" role. Grants nothing else. Created by the "Section lock by role" plugin.';
$string['assignerrolename'] = 'Activity manager assigner';
$string['badgetext'] = 'Label for managed sections';
$string['badgetext_desc'] = 'Text teachers see next to the sections they cannot edit. Leave empty to use "Read-only section".';
$string['bypassinfo'] = 'Users with the "Bypass section locks" capability (by default, managers, site administrators and the "Activity manager" role) can always edit every section.';
$string['bypassroledesc'] = 'Given on top of the teacher role, only to the people who must edit everything: it can be assigned once for the whole site or a category, or in one course. In the courses where the person is a teacher, it lets them edit locked sections and the activities inside them, and delete, duplicate and create activities and change their ID number while the activity protection blocks those actions. It gives nothing in courses where the person has no teacher role, except inside activities of locked sections of a course they can enter some other way (for example as a guest). Created by the "Section lock by role" plugin.';
$string['bypassrolename'] = 'Activity manager';
$string['capabilities'] = 'Capabilities prevented in activities';
$string['capabilities_desc'] = 'In every activity of a managed section, locked roles get a "Prevent" override on these capabilities (one per line). This removes the activity editing menu and blocks editing its inner content (for example quiz questions or book chapters), also from the mobile app. The "Activity manager" role gets an "Allow" override in the same activities on the capabilities from this list that the locked roles normally have, so teachers who also hold that role keep editing. Capabilities that do not exist on this site are ignored. Forum posting is not included, so teachers can still post in the announcements forum.';
$string['idnumberprotected'] = 'Cannot be changed: the activity is linked to another system.';
$string['instructionsnone'] = 'This activity has no instructions to edit.';
$string['instructionsonly'] = 'Edit the instructions';
$string['instructionsonlyintro'] = 'Only the instructions of this activity can be changed. The name and the other settings are managed by the institution.';
$string['instructionssaved'] = 'Instructions saved.';
$string['lockedbadge'] = 'Read-only section';
$string['lockedmessage'] = 'Message for users who cannot edit';
$string['lockedmessage_desc'] = 'Shown when someone with a locked role tries to change a managed section, on the web and in the mobile app, and at the top of the notice when a change is undone. Leave empty to use: "This section is managed by the campus team. If you need a change, please contact support."';
$string['lockedmessagedefault'] = 'This section is managed by the campus team. If you need a change, please contact support.';
$string['lockedsitewide'] = 'Managed in every course from site administration';
$string['lockedtooltip'] = 'Managed by the institution, cannot be edited';
$string['lockfor'] = 'Lock "{$a->section}" for {$a->role}';
$string['manageintro'] = 'Tick a box so users with that role cannot modify the section: its name, summary, visibility, position, restrictions and the activities in it (add, edit, move, hide, duplicate or delete). They can still see the section, and the other sections stay editable.';
$string['managelocks'] = 'Section locks';
$string['messageprovider:changereverted'] = 'Notices when a change to a managed section is not applied';
$string['pluginname'] = 'Role-based section lock';
$string['privacy:metadata:core_message'] = 'The plugin sends notices when it undoes a change to a locked section; Moodle stores them as notifications.';
$string['privacy:metadata:local_sectionlock'] = 'Section locks configured in courses.';
$string['privacy:metadata:local_sectionlock:courseid'] = 'The course.';
$string['privacy:metadata:local_sectionlock:roleid'] = 'The locked role.';
$string['privacy:metadata:local_sectionlock:sectionid'] = 'The locked section.';
$string['privacy:metadata:local_sectionlock:timecreated'] = 'When the lock was created.';
$string['privacy:metadata:local_sectionlock:usermodified'] = 'The user who configured the lock.';
$string['protectallowcreate'] = 'Activity types that can still be created';
$string['protectallowcreate_desc'] = 'The protected roles can still create activities of the ticked types, for example Forum. Deleting, duplicating and changing the ID number stay blocked for every type, and section locks still apply. With nothing ticked (the default), they cannot create any activity. Only these types appear in their activity chooser. Activities of these types can be edited in full; those of the other types, as set in "What they can edit in the other activities". To let them add subsections (Moodle 4.4 or later), tick Subsection.';
$string['protectcourse'] = 'Protect the activities of this course';
$string['protectcourse_help'] = 'When ticked, {$a} cannot delete, duplicate or create activities in this course (except the types the site administrator allows), nor change an activity\'s ID number. They can still edit the content of the activities.';
$string['protectcourseall'] = 'The activity protection is on in every course of the site for: {$a}.';
$string['protectcourseoff'] = 'The activity protection is off on this site. Turn it on in Site administration > Plugins > Local plugins > Role-based section lock.';
$string['protectcoursesaved'] = 'Activity protection saved.';
$string['protectedit'] = 'What they can edit in the other activities';
$string['protectedit_all'] = 'Everything (settings and content)';
$string['protectedit_desc'] = 'Applies to the activities of the types that are not ticked in "Activity types that can still be created". With "Only the instructions" they can change the description (for Assignment, also the activity instructions and the additional files; for Workshop, also the instructions for submission and for assessment), but not the name, the other settings, the visibility or the content (questions, chapters, pages, fields). With "Everything" they can edit everything, as up to version 1.3.3. Activities of the ticked types can always be edited in full.';
$string['protectedit_instructions'] = 'Only the instructions';
$string['protectheading'] = 'Activity protection';
$string['protectheading_desc'] = 'Stops some roles from deleting, duplicating or creating activities (except the types ticked below), and from changing an activity\'s ID number, for example because the activities are linked to another system. They can still edit the content and the other settings of each activity. People with the "Activity manager" role (or the local/sectionlock:bypassactivitylock capability) keep full rights; that role also lets them edit locked sections. The "Activity manager assigner" role can only give or take away the "Activity manager" role.';
$string['protectlimitedmessage'] = 'In this activity you can only change the instructions. The other settings and the content are managed by the institution.';
$string['protectmessage'] = 'Activity protection message';
$string['protectmessage_desc'] = 'Shown when someone tries to delete, duplicate or create a protected activity. Leave empty to use the default message.';
$string['protectmessagedefault'] = 'The activities of this course are linked to another system: they cannot be deleted or duplicated, and new ones cannot be created. If you need a change, please contact support.';
$string['protectmode'] = 'Apply the protection';
$string['protectmode_all'] = 'In every course';
$string['protectmode_desc'] = '"Only in chosen courses" adds a checkbox to the "Section locks" page of each course.';
$string['protectmode_off'] = 'Off';
$string['protectmode_selected'] = 'Only in chosen courses';
$string['protectroles'] = 'Roles with protected activities';
$string['protectroles_desc'] = 'People with any of these roles in the course cannot delete, duplicate or create activities (except the types ticked in "Activity types that can still be created"), nor change their ID number.';
$string['relocatebody'] = '{$a->message}

So we placed {$a->activities} in the section "{$a->target}" of the course "{$a->course}" instead of "{$a->section}". From there you can move them to any section you can edit.';
$string['relocatesubject'] = 'Your activities were placed in "{$a->target}"';
$string['revertbody'] = '{$a->message}

The change you made to "{$a->section}" in the course "{$a->course}" was not applied, and the section is back as it was.';
$string['revertsubject'] = 'Your change to "{$a->section}" was not applied';
$string['section0roles'] = 'Always lock the general section for';
$string['section0roles_desc'] = 'Users with these roles can never modify the first section (section 0, usually "General") of any course on the site, in addition to the locks configured in each course.';
$string['section0rolesactive'] = 'Site setting: the general section (section 0) is managed in every course for: {$a}.';
$string['sectionlock:bypass'] = 'Bypass section locks';
$string['sectionlock:bypassactivitylock'] = 'Ignore the activity protection';
$string['sectionlock:manage'] = 'Configure section locks';
$string['sectionlocked'] = '{$a}';
$string['settingsintro'] = 'Locks are configured in each course from course administration ("Section locks"). The settings below apply to the whole site.';
$string['tasksyncoverrides'] = 'Synchronise permission overrides of locked sections';
$string['tooltiptext'] = 'Text on hover';
$string['tooltiptext_desc'] = 'Text shown when a teacher points at the label and at the greyed out sections of the "Move activity" dialog. Leave empty to use "Managed by the institution, cannot be edited".';
