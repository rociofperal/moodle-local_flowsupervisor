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
 * Tutoring view of a course.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_flowsupervisor\local\license;

$id = required_param('id', PARAM_INT);
$curso = get_course($id);

// Who supervises the category reaches the course from the record of a tutor without being enrolled.
$contexto = context_course::instance($id);
if (can_access_course($curso)) {
    require_login($curso);
} else {
    require_login();
    $PAGE->set_course($curso);
}
if (!\local_flowsupervisor\local\navigation::can_view_course((int)$USER->id, $curso)) {
    throw new required_capability_exception($contexto, 'local/flowsupervisor:viewcourse', 'nopermissions', '');
}

$PAGE->set_url(new moodle_url('/local/flowsupervisor/course.php', ['id' => $id]));
$PAGE->set_pagelayout('report');
license::require_unlocked();
$titulo = get_string('course:title', 'local_flowsupervisor');
$PAGE->set_title($titulo . ': ' . format_string($curso->fullname));
$PAGE->set_heading(format_string($curso->fullname));
$PAGE->navbar->add($titulo);

$vista = new \local_flowsupervisor\output\course_view($curso, time(), (int)$USER->id);
echo $OUTPUT->header();
$output = $PAGE->get_renderer('core');
echo $output->render_from_template('local_flowsupervisor/course', $vista->export_for_template($output));
echo $OUTPUT->footer();
