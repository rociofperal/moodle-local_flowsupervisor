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
 * CSV and Excel exports: the panel of tutors (export.php?format=excel&week=&category=) and the weekly
 * history of one tutor (export.php?format=csv&tutor=).
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_flowsupervisor\local\export;
use local_flowsupervisor\local\hours;
use local_flowsupervisor\local\licencia;
use local_flowsupervisor\local\report;

$format = optional_param('format', 'csv', PARAM_ALPHA);
$categoryid = optional_param('category', 0, PARAM_INT);
$week = optional_param('week', 0, PARAM_INT);
$tutorid = optional_param('tutor', 0, PARAM_INT);

if (!in_array($format, ['csv', 'excel'], true)) {
    $format = 'csv';
}

require_login();
$ahora = time();
$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/flowsupervisor/export.php', ['format' => $format]));

if ($tutorid) {
    // The history of one tutor: whoever may see their record, or the tutor themself.
    $tutor = $DB->get_record('user', ['id' => $tutorid, 'deleted' => 0], '*', MUST_EXIST);
    report::require_view_tutor((int)$USER->id, $tutorid, $ahora);
    licencia::exigir();
    $nombre = clean_filename(get_string('export:filetutor', 'local_flowsupervisor', $tutor->username));
    \core\dataformat::download_data($nombre, $format, export::tutor_columns(), export::tutor_rows($tutorid, $ahora));
    exit;
}

// The panel: the same rules as index.php.
$permitidas = report::allowed_categories((int)$USER->id);
if ($permitidas === []) {
    require_capability('local/flowsupervisor:viewall', context_system::instance());
}
if ($categoryid && $permitidas !== null && !in_array($categoryid, $permitidas, true)) {
    $categoryid = 0;
}
licencia::exigir();
$semana = $week ? hours::week_start($week) : report::last_week($ahora);
$semana = min($semana, report::last_week($ahora));
$categorias = $categoryid ? [$categoryid] : $permitidas;

$nombre = clean_filename(get_string('export:filepanel', 'local_flowsupervisor', userdate(
    $semana,
    '%Y-%m-%d',
    core_date::get_server_timezone()
)));
\core\dataformat::download_data($nombre, $format, export::panel_columns(), export::panel_rows($ahora, $semana, $categorias));
