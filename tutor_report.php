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
 * Report for a tutor, as a PDF: whoever may see their record, or the tutor themself from "My activity".
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

use local_flowsupervisor\local\hours;
use local_flowsupervisor\local\license;
use local_flowsupervisor\local\report;
use local_flowsupervisor\local\tutor_report;

$id = required_param('id', PARAM_INT);
$week = optional_param('week', 0, PARAM_INT);

require_login();
$ahora = time();
$DB->get_record('user', ['id' => $id, 'deleted' => 0], 'id', MUST_EXIST);
report::require_view_tutor((int)$USER->id, $id, $ahora);
$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/flowsupervisor/tutor_report.php', ['id' => $id]));
license::require_unlocked();

$semana = $week ? hours::week_start($week) : report::last_week($ahora);
$semana = min($semana, report::last_week($ahora));
$r = tutor_report::pdf($id, $semana, $ahora);
send_file($r->content, $r->filename, 0, 0, true, true, 'application/pdf');
