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
 * Event observers of Supervisor Flow: pending items to answer or grade.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\mod_forum\event\discussion_created',
        'callback' => '\local_flowsupervisor\observer::discussion_created',
    ],
    [
        'eventname' => '\mod_forum\event\post_created',
        'callback' => '\local_flowsupervisor\observer::post_created',
    ],
    [
        'eventname' => '\core\event\message_sent',
        'callback' => '\local_flowsupervisor\observer::message_sent',
    ],
    [
        'eventname' => '\mod_assign\event\assessable_submitted',
        'callback' => '\local_flowsupervisor\observer::assessable_submitted',
    ],
    [
        'eventname' => '\mod_assign\event\submission_graded',
        'callback' => '\local_flowsupervisor\observer::submission_graded',
    ],
    [
        'eventname' => '\mod_quiz\event\attempt_submitted',
        'callback' => '\local_flowsupervisor\observer::attempt_finished',
    ],
    [
        'eventname' => '\mod_quiz\event\question_manually_graded',
        'callback' => '\local_flowsupervisor\observer::question_manually_graded',
    ],
    [
        'eventname' => '\mod_quiz\event\attempt_graded',
        'callback' => '\local_flowsupervisor\observer::attempt_finished',
    ],
];
