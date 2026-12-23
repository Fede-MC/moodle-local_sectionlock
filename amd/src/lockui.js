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
 * Hides the editing controls of the sections the current user cannot modify.
 *
 * This is only presentation: every edit is also refused on the server.
 * Written as a plain AMD module so the same file works from Moodle 4.0 onwards.
 *
 * @module     local_sectionlock/lockui
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([], function() {

    /** Controls hidden inside a locked section. */
    var HIDE = [
        '.section_action_menu',
        '[data-region="sectionactionsmmenu"]',
        '.cm_action_menu',
        '[data-region="actionmenu"]',
        '[data-inplaceeditablelink]',
        '.quickediticon',
        '[data-action="open-addingcontent"]',
        '[data-action="open-chooser"]',
        '[data-action="newModule"]',
        '.section-modchooser',
        '.section-modchooser-link',
        '.activity-add',
        '[data-for="sectionBulkSelect"]',
        '[data-for="cmBulkSelect"]',
        '[data-action="moveSection"]',
        '[data-action="moveCm"]',
        '.editing_move',
        '[data-drag-type]',
        '.dragicon',
        // "+" lines to add content or a section (Moodle 4.4+), including the dropdown shown
        // when there are several things to add (for example subsections).
        '.divider',
        '[data-region="add-content-divider"]',
        '.add-content',
        '.changenumsections',
        '[data-region="section-addsection"]',
        '[data-action="addSection"]'
    ].join(',');

    /** Elements that core styles show with the "move" cursor while editing. */
    var MOVECURSOR = [
        '.activity-item',
        '.activity',
        '[data-for="cmitem"]',
        '.course-section-header',
        '.draggable',
        '[draggable]'
    ].join(',');

    var LOCKEDCLASS = 'local-sectionlock-locked';
    var HIDDENCLASS = 'local-sectionlock-hidden';
    var DISABLEDCLASS = 'local-sectionlock-disabled';

    /** Elements that belong to the course index drawer. */
    var COURSEINDEX = '#courseindex, .courseindex, [data-region="courseindex"]';

    /** Dialogs (move activity, move section...) are handled separately. */
    var DIALOG = '.modal, [role="dialog"], #destination-selector';

    /**
     * Whether an element is part of the course index drawer.
     *
     * @param {Element} element
     * @return {Boolean}
     */
    var inCourseIndex = function(element) {
        return element.closest(COURSEINDEX) !== null;
    };

    /**
     * Whether an element is part of a dialog.
     *
     * @param {Element} element
     * @return {Boolean}
     */
    var inDialog = function(element) {
        return element.closest(DIALOG) !== null;
    };

    /**
     * Whether an element is on the course page itself (not in the course index or in a dialog).
     *
     * @param {Element} element
     * @return {Boolean}
     */
    var onPage = function(element) {
        return !inCourseIndex(element) && !inDialog(element);
    };

    /**
     * Whether the course page marks its sections with their id.
     *
     * @return {Boolean}
     */
    var hasSectionIds = function() {
        var elements = document.querySelectorAll('[data-for="section"][data-id]');
        for (var i = 0; i < elements.length; i++) {
            if (onPage(elements[i])) {
                return true;
            }
        }
        return false;
    };

    /**
     * Find the elements that represent a section on the course page.
     *
     * @param {Number} id section id
     * @param {Number} num section number
     * @return {Element[]}
     */
    var findSections = function(id, num) {
        // Reactive formats (Moodle 4.0+) identify sections by id, which never changes. Section numbers
        // change when sections are moved, so they are only used for formats without data-id.
        var selectors = ['[data-for="section"][data-id="' + id + '"]'];
        if (!hasSectionIds()) {
            selectors.push('li#section-' + num, '.section#section-' + num);
        }
        var found = [];
        document.querySelectorAll(selectors.join(',')).forEach(function(element) {
            if (onPage(element) && found.indexOf(element) === -1) {
                found.push(element);
            }
        });
        return found;
    };

    /**
     * Stop an element from being dragged.
     *
     * @param {Element} element
     */
    var noDrag = function(element) {
        if (element.getAttribute('draggable') === 'true') {
            element.setAttribute('draggable', 'false');
        }
    };

    /**
     * Apply the locked look to one section element of the course page.
     *
     * @param {Element} section
     * @param {String} label text of the badge
     * @param {String} tooltip text shown when the pointer is over the badge
     */
    var lockSection = function(section, label, tooltip) {
        section.classList.add(LOCKEDCLASS);
        section.querySelectorAll(HIDE).forEach(function(element) {
            if (!element.classList.contains(HIDDENCLASS)) {
                element.classList.add(HIDDENCLASS);
                element.style.setProperty('display', 'none', 'important');
                element.setAttribute('aria-hidden', 'true');
            }
        });
        section.querySelectorAll('[draggable="true"]').forEach(noDrag);
        noDrag(section);
        // Also set here, not only in styles.css, so it works even before the theme cache is refreshed.
        section.style.setProperty('cursor', 'auto', 'important');
        section.querySelectorAll(MOVECURSOR).forEach(function(element) {
            element.style.setProperty('cursor', 'auto', 'important');
        });
        if (!section.querySelector('.local-sectionlock-badge')) {
            var badge = document.createElement('span');
            badge.className = 'local-sectionlock-badge badge bg-secondary badge-secondary ms-2 ml-2';
            if (tooltip) {
                badge.setAttribute('title', tooltip);
            }
            var icon = document.createElement('i');
            icon.className = 'icon fa fa-lock fa-fw';
            icon.setAttribute('aria-hidden', 'true');
            badge.appendChild(icon);
            badge.appendChild(document.createTextNode(label));
            if (tooltip) {
                // Screen readers do not read title attributes reliably.
                var extra = document.createElement('span');
                extra.className = 'sr-only visually-hidden';
                extra.appendChild(document.createTextNode('. ' + tooltip));
                badge.appendChild(extra);
            }
            var header = section.querySelector('[data-for="section_title"], .sectionname, .section-title, h3');
            if (header) {
                header.appendChild(badge);
            } else {
                section.insertBefore(badge, section.firstChild);
            }
        }
    };

    /**
     * Mark a locked section and its activities in the course index so they cannot be dragged.
     *
     * @param {Number} id section id
     */
    var lockIndexSection = function(id) {
        document.querySelectorAll('[data-for="section"][data-id="' + id + '"]').forEach(function(section) {
            if (!inCourseIndex(section)) {
                return;
            }
            section.classList.add(LOCKEDCLASS);
            noDrag(section);
            section.querySelectorAll('[draggable="true"]').forEach(noDrag);
        });
    };

    /**
     * Grey out a link of a move dialog so it cannot be chosen.
     *
     * @param {Element} link
     * @param {String} tooltip
     */
    var disableLink = function(link, tooltip) {
        if (link.classList.contains(DISABLEDCLASS)) {
            return;
        }
        link.classList.add(DISABLEDCLASS, 'disabled', 'text-muted');
        link.setAttribute('aria-disabled', 'true');
        link.setAttribute('tabindex', '-1');
        link.style.setProperty('pointer-events', 'none', 'important');
        // The link ignores the pointer, so the tooltip goes on the row that holds it.
        var row = link.parentElement;
        if (tooltip && row && !row.getAttribute('title')) {
            row.setAttribute('title', tooltip);
        }
    };

    /**
     * In the "Move activity" dialog, grey out the locked sections and the activities inside them.
     *
     * The "Move section" dialog is left as it is: placing a section after a locked one is allowed.
     *
     * @param {Number[]} sectionids locked section ids
     * @param {String} tooltip
     */
    var lockMoveDialogs = function(sectionids, tooltip) {
        document.querySelectorAll('#destination-selector, .move-activity-tree').forEach(function(tree) {
            var isActivityTree = tree.classList.contains('move-activity-tree') ||
                tree.querySelector('[data-for="cmlist"]') !== null;
            if (!isActivityTree) {
                return;
            }
            sectionids.forEach(function(id) {
                tree.querySelectorAll('[data-for="section"][data-id="' + id + '"]').forEach(function(link) {
                    disableLink(link, tooltip);
                    var node = link.closest('[data-for="sectionnode"]');
                    if (!node) {
                        return;
                    }
                    // The arrow that expands the section.
                    var item = link.closest('[data-for="section_item"]') || link.parentElement;
                    item.querySelectorAll('[data-toggle="collapse"], [data-bs-toggle="collapse"]').forEach(function(toggle) {
                        disableLink(toggle, tooltip);
                    });
                });
                tree.querySelectorAll('[data-for="cmlist"][data-id="' + id + '"]').forEach(function(list) {
                    list.querySelectorAll('[data-for="cm"]').forEach(function(link) {
                        // Activities of a subsection are listed in the subsection's own list.
                        var owner = link.closest('[data-for="cmlist"]');
                        if (owner === list) {
                            disableLink(link, tooltip);
                        }
                    });
                });
            });
        });
    };

    /** Kind of element being dragged: 'cm', 'section' or null. */
    var dragging = null;

    /**
     * Whether an element belongs to a locked section, on the page or in the course index.
     *
     * @param {EventTarget} target
     * @return {Boolean}
     */
    var inLocked = function(target) {
        return target && target.closest && target.closest('.' + LOCKEDCLASS) !== null;
    };

    /**
     * Listen to the events that could still move things into or out of a locked section.
     */
    var addListeners = function() {
        document.addEventListener('dragstart', function(event) {
            dragging = null;
            var target = event.target;
            if (inLocked(target)) {
                event.preventDefault();
                event.stopPropagation();
                return;
            }
            if (target && target.closest) {
                dragging = target.closest('[data-for="cmitem"], [data-for="cm"], .activity') ? 'cm' : 'section';
            }
        }, true);
        document.addEventListener('dragend', function() {
            dragging = null;
        }, true);
        // An activity cannot be dropped into a locked section. A section can still be placed after one.
        ['dragenter', 'dragover', 'drop'].forEach(function(type) {
            document.addEventListener(type, function(event) {
                if (dragging === 'cm' && inLocked(event.target)) {
                    event.stopPropagation();
                    if (type === 'drop') {
                        event.preventDefault();
                    }
                }
            }, true);
        });
        // Greyed out choices of the move dialog.
        ['click', 'keydown'].forEach(function(type) {
            document.addEventListener(type, function(event) {
                var target = event.target;
                if (!target || !target.closest || !target.closest('.' + DISABLEDCLASS)) {
                    return;
                }
                if (type === 'keydown' && event.key !== 'Enter' && event.key !== ' ') {
                    return;
                }
                event.preventDefault();
                event.stopPropagation();
            }, true);
        });
    };

    /** Controls that add an activity (activity chooser, "+" between activities, end of section). */
    var ADDACTIVITY = '[data-action="open-chooser"], [data-action="open-addingcontent"]';

    /** Activity menu items to delete or duplicate an activity. */
    var CMACTIONS = '[data-action="cmDelete"], [data-action="cmDuplicate"], .editing_duplicate, ' +
        '.cm-edit-action.editing_delete, .editing_delete[data-action="delete"]';

    /** Section menu items that would delete or copy the activities of the section. */
    var SECTIONACTIONS = '[data-action="deleteSection"], a[href*="duplicatesection="], ' +
        'a[href*="action=section_duplicate"], [data-action="sectionDuplicate"]';

    /** The "Subsection" item of the "+" menu (Moodle 4.4+), shown only when that type is ticked (1.3.4). */
    var SUBSECTIONITEM = '[data-modname="subsection"]';

    /** Controls that change the name, the visibility or the group mode of an activity (1.3.4). */
    var LIMITEDACTIONS = '[data-action="cmShow"], [data-action="cmHide"], [data-action="cmStealth"], ' +
        '[data-action="cmNoGroups"], [data-action="cmVisibleGroups"], [data-action="cmSeparateGroups"], ' +
        '.editing_hide, .editing_show, .editing_makeavailable, .editing_makeunavailable, ' +
        '.editing_groupsnone, .editing_groupsseparate, .editing_groupsvisible, ' +
        '[data-itemtype="activityname"] [data-inplaceeditablelink]';

    /** Sections and activities in the course page. */
    var SECTION = '[data-for="section"], li.section';
    var ACTIVITY = '[data-for="cmitem"], li.activity';

    /**
     * Hide one element (and remember it, so it is done once).
     *
     * @param {Element} element
     */
    var hideElement = function(element) {
        if (!element.classList.contains(HIDDENCLASS)) {
            element.classList.add(HIDDENCLASS);
            element.style.setProperty('display', 'none', 'important');
            element.setAttribute('aria-hidden', 'true');
        }
    };

    /**
     * Activity protection: hide the controls to add, delete and duplicate activities.
     * The server refuses those actions anyway; this only keeps the page clean.
     *
     * @param {Boolean} canadd some activity types can still be created: keep the "+"
     *     (the activity chooser then lists only those types)
     * @param {Boolean} cansubsection subsections can still be added (1.3.4)
     * @param {Number[]} limitedcms activities whose instructions are all that can be changed (1.3.4)
     */
    var protectActivities = function(canadd, cansubsection, limitedcms) {
        if (!cansubsection) {
            document.querySelectorAll(SUBSECTIONITEM).forEach(function(element) {
                if (onPage(element)) {
                    hideElement(element);
                }
            });
        }
        limitedcms.forEach(function(cmid) {
            var id = parseInt(cmid, 10);
            if (!id) {
                return;
            }
            document.querySelectorAll('#module-' + id + ', [data-for="cmitem"][data-id="' + id + '"]').forEach(function(item) {
                item.querySelectorAll(LIMITEDACTIONS).forEach(function(element) {
                    if (onPage(element)) {
                        hideElement(element);
                    }
                });
            });
        });
        if (!canadd) {
            document.querySelectorAll(ADDACTIVITY).forEach(function(element) {
                if (!onPage(element)) {
                    return;
                }
                // In Moodle 4.4+ the chooser sits in a "+" divider: hide the whole divider,
                // but never the one that adds a section.
                var divider = element.closest('.divider');
                if (divider && !divider.querySelector('[data-action="addSection"]')) {
                    hideElement(divider);
                } else {
                    hideElement(element);
                }
            });
        }
        document.querySelectorAll(CMACTIONS).forEach(function(element) {
            if (onPage(element) && !element.closest('[data-action="deleteSection"]')) {
                hideElement(element);
            }
        });
        document.querySelectorAll(SECTIONACTIONS).forEach(function(element) {
            if (!onPage(element)) {
                return;
            }
            var section = element.closest(SECTION);
            // Empty sections can still be deleted or duplicated.
            if (section && section.querySelector(ACTIVITY)) {
                hideElement(element);
            }
        });
    };

    /**
     * Run a function now and again whenever the course page changes.
     *
     * @param {Function} apply
     * @param {Object} options MutationObserver options
     */
    var keepApplied = function(apply, options) {
        var pending = null;
        var observer = new MutationObserver(function() {
            if (pending) {
                return;
            }
            pending = setTimeout(function() {
                pending = null;
                observer.disconnect();
                apply();
                observer.observe(document.body, options);
            }, 50);
        });
        apply();
        observer.observe(document.body, options);
    };

    return {
        /**
         * Activity protection (1.3.0): hide the controls to add, delete and duplicate activities.
         *
         * @param {Boolean} canadd some activity types can still be created (1.3.2)
         * @param {Boolean} cansubsection subsections can still be added (1.3.4; true when not given)
         * @param {Number[]} limitedcms activities whose instructions are all that can be changed (1.3.4)
         */
        protect: function(canadd, cansubsection, limitedcms) {
            var subsection = (cansubsection === undefined) ? true : !!cansubsection;
            var limited = Array.isArray(limitedcms) ? limitedcms : [];
            keepApplied(function() {
                protectActivities(!!canadd, subsection, limited);
            }, {childList: true, subtree: true});
        },

        /**
         * Initialise.
         *
         * @param {Number[]} sectionids locked section ids
         * @param {Number[]} sectionnums their section numbers, same order
         * @param {String} label text of the "locked" badge
         * @param {String} tooltip text shown when the pointer is over the badge
         */
        init: function(sectionids, sectionnums, label, tooltip) {
            tooltip = tooltip || '';
            var apply = function() {
                sectionids.forEach(function(id, index) {
                    findSections(id, sectionnums[index]).forEach(function(section) {
                        lockSection(section, label, tooltip);
                    });
                    lockIndexSection(id);
                });
                lockMoveDialogs(sectionids, tooltip);
            };
            addListeners();
            apply();

            // The course editor re-renders sections after each change, and dialogs are added later: apply again.
            var options = {childList: true, subtree: true, attributes: true, attributeFilter: ['draggable']};
            var pending = null;
            var observer = new MutationObserver(function() {
                if (pending) {
                    return;
                }
                pending = setTimeout(function() {
                    pending = null;
                    observer.disconnect();
                    apply();
                    observer.observe(document.body, options);
                }, 50);
            });
            observer.observe(document.body, options);
        }
    };
});
