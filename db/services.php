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
 * Web service functions of Supervisor Flow.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_flowsupervisor_heartbeat' => [
        'classname' => 'local_flowsupervisor\external\heartbeat',
        'description' => 'Heartbeat of a tutor who has the platform open and in use.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_flowsupervisor_draft_generate' => [
        'classname' => 'local_flowsupervisor\external\draft_generate',
        'description' => 'AI reply draft for a pending item or an inactive learner of the tutor.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_flowsupervisor_draft_send' => [
        'classname' => 'local_flowsupervisor\external\draft_send',
        'description' => 'Sends an AI reply draft, as the tutor edited it, from the tutor\'s account.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
];
