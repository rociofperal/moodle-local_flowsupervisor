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
 * My activity: a tutor sees their own figures, the same ones coordination sees.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_flowsupervisor\local\hours;
use local_flowsupervisor\local\license;
use local_flowsupervisor\local\report;
use local_flowsupervisor\local\tutor_map;

$week = optional_param('week', 0, PARAM_INT);

require_login();
$contexto = context_system::instance();
require_capability('local/flowsupervisor:viewown', $contexto);
if (!get_config('local_flowsupervisor', 'ownactivity')) {
    throw new moodle_exception('my:disabled', 'local_flowsupervisor');
}
$ahora = time();
if (!tutor_map::tutor_courses((int)$USER->id, $ahora)) {
    throw new moodle_exception('my:nottutor', 'local_flowsupervisor');
}

$semana = $week ? hours::week_start($week) : report::last_week($ahora);
$semana = min($semana, report::last_week($ahora));

$PAGE->set_context($contexto);
$PAGE->set_url(new moodle_url('/local/flowsupervisor/my.php', ['week' => $semana]));
$PAGE->set_pagelayout('report');
license::require_unlocked();
$titulo = get_string('my:title', 'local_flowsupervisor');
$PAGE->set_title($titulo);
$PAGE->set_heading($titulo);
$PAGE->navbar->add($titulo);

$ficha = new \local_flowsupervisor\output\tutor_record((int)$USER->id, $ahora, $semana, true);
if (\local_flowsupervisor\local\ai_drafts::mode() !== \local_flowsupervisor\local\ai_drafts::OFF) {
    $PAGE->requires->js_call_amd('local_flowsupervisor/drafts', 'init', [(int)$USER->id, $contexto->id]);
}
echo $OUTPUT->header();
$output = $PAGE->get_renderer('core');
echo $output->render_from_template('local_flowsupervisor/tutor', $ficha->export_for_template($output));
echo $OUTPUT->footer();
