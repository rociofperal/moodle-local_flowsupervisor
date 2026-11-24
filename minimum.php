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
 * Exceptions to the weekly minimum: a category or a tutor (for example part-time) with their own
 * hours and days per week.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_flowsupervisor\local\hours;
use local_flowsupervisor\local\tutor_map;

admin_externalpage_setup('local_flowsupervisor_minimum');
$c = 'local_flowsupervisor';

$borrar = optional_param('delete', '', PARAM_ALPHA);
if ($borrar !== '' && in_array($borrar, ['category', 'user'], true)) {
    require_sesskey();
    hours::delete_minimum($borrar, required_param('instanceid', PARAM_INT));
    redirect($PAGE->url, get_string('minimum:deleted', $c), null, \core\output\notification::NOTIFY_SUCCESS);
}

$tutores = [];
$ids = array_keys(tutor_map::all_tutors(time()));
if ($ids) {
    $usuarios = $DB->get_records_list('user', 'id', $ids, '', 'id, ' . implode(', ', \core_user\fields::get_name_fields()));
    foreach ($usuarios as $u) {
        $tutores[$u->id] = fullname($u);
    }
    core_collator::asort($tutores);
}
$form = new \local_flowsupervisor\form\minimum($PAGE->url, ['tutors' => $tutores]);
if ($datos = $form->get_data()) {
    $instancia = $datos->scope === 'category' ? (int)$datos->categoryid : (int)$datos->userid;
    hours::set_minimum($datos->scope, $instancia, (float)$datos->hours, (int)$datos->days);
    redirect($PAGE->url, get_string('minimum:saved', $c), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('minimum:title', $c));
echo html_writer::tag('p', get_string('minimum:intro', $c, (object)[
    'hours' => format_float((float)get_config($c, 'minhours'), -1),
    'days' => (int)get_config($c, 'mindays'),
]));

$lista = hours::list_minimums();
if ($lista) {
    $tabla = new html_table();
    $tabla->head = [get_string('minimum:scope', $c), get_string('name'), get_string('minimum:hours', $c),
        get_string('minimum:days', $c), ''];
    foreach ($lista as $f) {
        $url = new moodle_url($PAGE->url, ['delete' => $f->scope, 'instanceid' => $f->instanceid, 'sesskey' => sesskey()]);
        $tabla->data[] = [
            get_string('minimum:scope_' . $f->scope, $c),
            s($f->name),
            format_float($f->minseconds / HOURSECS, -1),
            $f->mindays,
            html_writer::link($url, get_string('delete'), ['class' => 'btn btn-sm btn-outline-danger']),
        ];
    }
    echo html_writer::table($tabla);
} else {
    echo $OUTPUT->notification(get_string('minimum:none', $c), \core\output\notification::NOTIFY_INFO);
}

$form->display();
echo $OUTPUT->footer();
