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
 * Record of a tutor.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_flowsupervisor\local\hours;
use local_flowsupervisor\local\license;
use local_flowsupervisor\local\report;

$id = required_param('id', PARAM_INT);
$week = optional_param('week', 0, PARAM_INT);

require_login();
$ahora = time();
$tutor = $DB->get_record('user', ['id' => $id, 'deleted' => 0], '*', MUST_EXIST);
if (!report::can_view_tutor((int)$USER->id, $id, $ahora)) {
    if ($id === (int)$USER->id) {
        redirect(new moodle_url('/local/flowsupervisor/my.php'));
    }
    require_capability('local/flowsupervisor:viewall', context_system::instance());
}

$semana = $week ? hours::week_start($week) : report::last_week($ahora);
$semana = min($semana, report::last_week($ahora));

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/flowsupervisor/tutor.php', ['id' => $id, 'week' => $semana]));
$PAGE->set_pagelayout('report');
license::require_unlocked();
$PAGE->set_primary_active_tab(\local_flowsupervisor\local\navigation::NODEKEY);
$PAGE->set_title(get_string('record:title', 'local_flowsupervisor') . ': ' . fullname($tutor));
$PAGE->set_heading(get_string('panel:title', 'local_flowsupervisor'));
$PAGE->navbar->add(get_string('panel:title', 'local_flowsupervisor'), new moodle_url('/local/flowsupervisor/index.php'));
$PAGE->navbar->add(fullname($tutor));

$ficha = new \local_flowsupervisor\output\tutor_record($id, $ahora, $semana);
echo $OUTPUT->header();
$output = $PAGE->get_renderer('core');
echo $output->render_from_template('local_flowsupervisor/tutor', $ficha->export_for_template($output));
echo $OUTPUT->footer();
