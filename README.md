# Section Lock: role-based section lock for Moodle (local_sectionlock)

Version 1.3.7 · Moodle 4.0 to 5.3 · Licence: GNU GPL v3 or later (see `LICENSE`)

Copyright 2026 Federico Maximiliano Centurion

Section Lock lets a site choose, course by course, which sections a role cannot modify.
Typical use: an institution prepares the "General" section (or any other section) of
every course, and teachers work freely in the rest of the course but cannot change or
remove what the institution placed there.

Teachers never run into the lock by surprise. In editing mode, locked sections show no
editing controls and carry a padlock label ("Read-only section") with an explanation on
hover. If a change is attempted anyway (for example from the Moodle app), the server
refuses it with a clear message that the administrator can customise. Students see
nothing different.

An optional **activity protection** can also stop chosen roles from deleting, duplicating
or creating activities, in all courses or in chosen courses, for sites whose activities
are linked to another system (for example a student information system).

## Features

- **Per-course section locks:** a grid of sections and roles on each course's
  "Section locks" page. A locked role cannot change the section's name, summary,
  visibility, position or restrictions, nor add, edit, move, hide, duplicate or delete the
  activities in it. The section stays visible and the other sections stay editable.
- **Site-wide lock of the general section:** lock section 0 for chosen roles in every course.
- **Enforced on the server, not only hidden:** core editing pages, the course editor
  (Moodle 4.0 to 5.x), drag and drop of files, in-place editing, the web services used by
  the course editor and the Moodle app, and "restore by deleting the contents" are checked
  before Moodle runs them.
- **Inside the activities:** in activities of locked sections the locked roles get
  "Prevent" overrides on a configurable list of capabilities, so inner content (quiz
  questions, book chapters...) cannot be edited by any route. The overrides are tracked
  and reverted exactly when a lock is removed or the plugin is uninstalled.
- **Safety net:** a change that arrives by an unknown route is undone and the user is
  notified (Moodle notification).
- **Activity protection (optional, off by default):** chosen roles (by default the teacher
  roles) cannot delete, duplicate or create activities or change an activity's ID number.
  Some activity types can still be created (for example Forum). For the other types, the
  site can limit teachers to editing only the instructions (description; for Assignment
  also the activity instructions and additional files; for Workshop also the submission
  and assessment instructions).
- **"Activity manager" role:** a role created by the plugin that trusted teachers can hold
  to keep full editing rights, plus an "Activity manager assigner" role that can only
  give or remove it.
- **Backup and restore:** locks travel with course backups and are restored with new or
  replaced courses.

## Requirements

- Moodle 4.0 or later (tested on 4.0, 4.5 and 5.3).
- No other plugins, no external services, no Composer or command line steps.
- Works with PostgreSQL and MySQL/MariaDB through the Moodle database API.

## Installation

1. Site administration > Plugins > Install plugins, upload the ZIP file and follow the
   upgrade screens. Or unzip it into `local/sectionlock` (Moodle 4.0 to 5.0) or
   `public/local/sectionlock` (Moodle 5.1 or later) and visit
   Site administration > Notifications.
2. No other step is needed. The activity protection stays off until you turn it on.

## Configuration

### In each course

Course administration ("More" menu) > **Section locks**. Tick the boxes of the sections
and roles to lock and save. Only users with `local/sectionlock:manage` (by default
managers and administrators) can use this page.

### Site settings

Site administration > Plugins > Local plugins > **Role-based section lock**:

- **Always lock the general section for:** roles that can never modify section 0 in any course.
- **Capabilities prevented in activities:** capabilities that locked roles lose inside the
  activities of locked sections (one per line). Forum posting is not included, so teachers
  can still post announcements.
- **Message for users who cannot edit**, **Label for managed sections** and **Text on hover**:
  the texts teachers see. Leave them empty to use the defaults.
- **Activity protection:** where it applies (off, every course, or only chosen courses),
  which roles it holds, which activity types can still be created, what can be edited in
  the other activities, and the message shown.

### Who is locked

A user who holds a locked role in the course (including "Switch role to") and does not have
`local/sectionlock:bypass`. Managers, administrators and holders of the "Activity manager"
role can always edit. Give "Activity manager" only to trusted teachers: inside activities
of locked sections it grants the listed capabilities whatever other role the person has.

## Capabilities

- `local/sectionlock:manage`: configure the locks of a course (RISK_CONFIG).
- `local/sectionlock:bypass`: ignore every section lock (RISK_CONFIG).
- `local/sectionlock:bypassactivitylock`: keep full rights over activities when the
  activity protection applies (RISK_CONFIG).

## Roles created by the plugin

- **Activity manager** (`activitylockbypass`): holds the two bypass capabilities.
- **Activity manager assigner** (`activitylockassigner`): can only assign the role above.

Existing roles with these short names are never replaced. Both roles and their
assignments are removed when the plugin is uninstalled.

## Privacy

The plugin stores which user configured each lock (`usermodified`) and when. It sends
Moodle notifications when it undoes a change; Moodle stores those as notifications. The
Privacy API is implemented: the data can be exported, and on deletion the reference to the
user is removed (the lock itself belongs to the course and stays). No data leaves the site.

## Uninstalling

Site administration > Plugins > Plugins overview > Role-based section lock > Uninstall
(or `php admin/cli/uninstall_plugins.php --plugins=local_sectionlock --run`). It removes
every permission override it added, its tables, settings and task, and the two roles.

## Known limits

- The safety net restores the name, summary, visibility and restrictions of a section and
  moves new activities out of it; it cannot undo a deletion or a reordering made by an
  unknown route (the core routes are blocked beforehand).
- Third-party course formats or activity types with their own editing pages and web
  services are covered by the permission overrides and the safety net, not by the request
  checks.
- "Only the instructions" does not cover the question bank, the gradebook, user or group
  date overrides, or the pages of third-party activity types.
- When importing or restoring into an existing course ("merge"), the locks of the target
  course are kept and those of the backup are not copied.
- Hiding the controls is only visual: the real protection is on the server.
- The label and the hover text are shown in editing mode only.

## Support

Please report bugs and feature requests in the issue tracker of the plugin's source code
repository (linked from its Moodle Marketplace page).
