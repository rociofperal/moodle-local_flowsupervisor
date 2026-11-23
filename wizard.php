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
 * Set-up wizard of Supervisor Flow.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_flowsupervisor\local\requirement;

admin_externalpage_setup('local_flowsupervisor_wizard');
$c = 'local_flowsupervisor';
$plantilla = optional_param('preset', '', PARAM_ALPHA);

$form = new \local_flowsupervisor\form\wizard($PAGE->url);
$valores = [];
foreach (array_keys(requirement::DEFAULTS) as $clave) {
    $valores[$clave] = get_config($c, $clave);
}
if ($plantilla !== '' && isset(requirement::PRESETS[$plantilla])) {
    $valores = requirement::PRESETS[$plantilla] + $valores;
}
$form->set_data($valores);

if ($datos = $form->get_data()) {
    foreach (array_keys(requirement::DEFAULTS) as $clave) {
        if (isset($datos->$clave)) {
            set_config($clave, $datos->$clave, $c);
        }
    }
    redirect($PAGE->url, get_string('wizard:saved', $c), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('wizard:title', $c));
echo html_writer::tag('p', get_string('wizard:intro', $c));

// Templates: they fill the form; nothing is saved until "Save".
$botones = '';
foreach (array_keys(requirement::PRESETS) as $clave) {
    $botones .= html_writer::div(
        html_writer::link(
            new moodle_url($PAGE->url, ['preset' => $clave]),
            get_string('wizard:preset_' . $clave, $c),
            ['class' => 'btn btn-secondary mb-1']
        ) . html_writer::div(get_string('wizard:preset_' . $clave . '_desc', $c), 'small text-muted'),
        'mb-3'
    );
}
echo html_writer::div(
    html_writer::tag('strong', get_string('wizard:presets', $c)) . html_writer::tag('p', get_string('wizard:presets_help', $c))
        . $botones,
    'alert alert-light border mb-4'
);
if ($plantilla !== '' && isset(requirement::PRESETS[$plantilla])) {
    echo $OUTPUT->notification(
        get_string('wizard:preset_loaded', $c, get_string('wizard:preset_' . $plantilla, $c)) . ' '
            . get_string('wizard:preset_' . $plantilla . '_desc', $c),
        'info'
    );
}

// What the saved rules mean, with examples.
$ejemplos = [];
if (get_config($c, 'rule_fixed')) {
    $ejemplos[] = get_string('wizard:example_fixed', $c, format_float((float)get_config($c, 'minhours'), 1));
}
if (get_config($c, 'rule_percent')) {
    $pct = (float)get_config($c, 'percent');
    $ejemplos[] = get_string('wizard:example_percent', $c, (object)[
        'pct' => format_float($pct, 1),
        'largo' => format_float(300 * $pct / 100 / 10, 2),
        'corto' => format_float(30 * $pct / 100 / 2, 2),
    ]);
}
if (get_config($c, 'rule_perlearner')) {
    $min = (float)get_config($c, 'learnerminutes');
    $ejemplos[] = get_string('wizard:example_perlearner', $c, (object)[
        'min' => format_float($min, 1),
        'diez' => format_float($min * 10 / 60, 2),
        'treinta' => format_float($min * 30 / 60, 2),
    ]);
}
if ($ejemplos) {
    echo html_writer::div(
        html_writer::tag('strong', get_string('wizard:now', $c)) . html_writer::alist($ejemplos),
        'alert alert-info'
    );
}

// Running courses that cannot be evaluated by percentage.
$pendientes = requirement::courses_without_hours(time());
if ($pendientes) {
    $tabla = new html_table();
    $tabla->head = [get_string('course'), get_string('wizard:reason', $c), ''];
    foreach ($pendientes as $curso) {
        $tabla->data[] = [
            format_string($curso->fullname),
            get_string('wizard:reason_' . $curso->reason, $c),
            html_writer::link(new moodle_url('/course/edit.php', ['id' => $curso->id]), get_string('wizard:fix', $c)),
        ];
    }
    echo $OUTPUT->notification(get_string('wizard:withouthours', $c, count($pendientes)), 'warning');
    echo html_writer::table($tabla);
}

$form->display();
echo $OUTPUT->footer();
