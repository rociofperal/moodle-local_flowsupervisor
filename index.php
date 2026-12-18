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
 * Panel of tutors, for the whole site or for the categories a coordinator may see.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_flowsupervisor\local\hours;
use local_flowsupervisor\local\license;
use local_flowsupervisor\local\report;

$categoryid = optional_param('category', 0, PARAM_INT);
$week = optional_param('week', 0, PARAM_INT);

require_login();
$permitidas = report::allowed_categories((int)$USER->id);
if ($permitidas === []) {
    require_capability('local/flowsupervisor:viewall', context_system::instance());
}
if ($categoryid && $permitidas !== null && !in_array($categoryid, $permitidas, true)) {
    $categoryid = 0;
}

$ahora = time();
$semana = $week ? hours::week_start($week) : report::last_week($ahora);
$semana = min($semana, report::last_week($ahora));

$url = new moodle_url('/local/flowsupervisor/index.php', ['category' => $categoryid, 'week' => $semana]);
if ($permitidas === null) {
    admin_externalpage_setup('local_flowsupervisor_panel', '', null, $url);
} else {
    $PAGE->set_context(context_system::instance());
    $PAGE->set_url($url);
    $PAGE->set_pagelayout('report');
}
license::require_unlocked();
$PAGE->set_primary_active_tab(\local_flowsupervisor\local\navigation::NODEKEY);
$titulo = get_string('panel:title', 'local_flowsupervisor');
$PAGE->set_title($titulo);
$PAGE->set_heading($titulo);

$panel = new \local_flowsupervisor\output\panel($ahora, $semana, $permitidas, $categoryid);
echo $OUTPUT->header();
$output = $PAGE->get_renderer('core');
echo $output->render_from_template('local_flowsupervisor/panel', $panel->export_for_template($output));
echo $OUTPUT->footer();
