<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Links to the screens: the tutoring view in each course, the panel in each category for
 * coordination, and "My activity" in the profile of each tutor.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Tutoring view in the course menu.
 *
 * @param navigation_node $navigation
 * @param stdClass $course
 * @param context $context
 * @return void
 */
function local_flowsupervisor_extend_navigation_course($navigation, $course, $context) {
    if (!\local_flowsupervisor\local\install_guard::page_is_safe()) {
        return;
    }
    if ((int)$course->id === SITEID || !has_capability('local/flowsupervisor:viewcourse', $context)) {
        return;
    }
    $navigation->add(
        get_string('course:title', 'local_flowsupervisor'),
        new moodle_url('/local/flowsupervisor/course.php', ['id' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_flowsupervisor_course',
        new pix_icon('i/report', '')
    );
}

/**
 * Panel of the category for coordination.
 *
 * @param navigation_node $navigation
 * @param context_coursecat $context
 * @return void
 */
function local_flowsupervisor_extend_navigation_category_settings($navigation, $context) {
    if (!\local_flowsupervisor\local\install_guard::page_is_safe()) {
        return;
    }
    if (!has_capability('local/flowsupervisor:viewcategory', $context)) {
        return;
    }
    $navigation->add(
        get_string('panel:title', 'local_flowsupervisor'),
        new moodle_url('/local/flowsupervisor/index.php', ['category' => $context->instanceid]),
        navigation_node::TYPE_SETTING,
        null,
        'local_flowsupervisor_panel',
        new pix_icon('i/report', '')
    );
}

/**
 * "My activity" in the profile of a tutor, when the centre has it on.
 *
 * @param \core_user\output\myprofile\tree $tree
 * @param stdClass $user
 * @param bool $iscurrentuser
 * @param stdClass|null $course
 * @return void
 */
function local_flowsupervisor_myprofile_navigation(\core_user\output\myprofile\tree $tree, $user, $iscurrentuser, $course) {
    if (!$iscurrentuser || !\local_flowsupervisor\local\install_guard::page_is_safe()) {
        return;
    }
    if (
        !get_config('local_flowsupervisor', 'ownactivity')
            || !has_capability('local/flowsupervisor:viewown', context_system::instance())
    ) {
        return;
    }
    if (!\local_flowsupervisor\local\tutor_map::cached_tutor_courses((int)$user->id, time())) {
        return;
    }
    $tree->add_node(new \core_user\output\myprofile\node(
        'miscellaneous',
        'local_flowsupervisor_my',
        get_string('my:title', 'local_flowsupervisor'),
        null,
        new moodle_url('/local/flowsupervisor/my.php')
    ));
}
