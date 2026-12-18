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
 * FormaFlow licence page: key, Activate, Check now, and the state of the licence.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_flowsupervisor\local\license;

admin_externalpage_setup('local_flowsupervisor_license');
require_capability('local/flowsupervisor:configure', context_system::instance());

$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey()) {
    if ($action === 'activate') {
        $resultado = license::activate(required_param('key', PARAM_RAW_TRIMMED));
    } else {
        $resultado = license::check();
    }
    if ($resultado->ok) {
        $mensaje = (string)($resultado->datos->mensaje ?? '');
        $tipo = in_array((string)($resultado->datos->estado ?? ''), license::VALID_STATES, true)
            ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING;
    } else {
        $mensaje = $resultado->error;
        $tipo = \core\output\notification::NOTIFY_ERROR;
    }
    redirect($PAGE->url, $mensaje, null, $tipo);
}

$estado = license::status();
$datos = $estado->datos;
$componente = license::COMPONENT;

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('license:title', $componente));

if ($estado->unlocked) {
    echo $OUTPUT->notification(get_string('license:active', $componente), \core\output\notification::NOTIFY_SUCCESS);
} else {
    echo $OUTPUT->notification(get_string('license:inactive', $componente), \core\output\notification::NOTIFY_WARNING);
}

$fecha = function ($valor) use ($componente): string {
    return (int)$valor > 0 ? userdate((int)$valor) : get_string('license:never', $componente);
};
$tabla = new html_table();
$tabla->attributes['class'] = 'generaltable';
$textoestado = $datos
    ? s(($datos->mensaje ?? '') . ' (' . ($datos->estado ?? '') . ')')
    : get_string('license:nodata', $componente);
$tabla->data = [
    [get_string('license:status', $componente), $textoestado],
    [get_string('license:site', $componente), s((string)($datos->sitio_licencia ?? '') ?: '—')],
    [get_string('license:testing', $componente), s((string)($datos->sitio_pruebas ?? '') ?: '—')],
    [get_string('license:company', $componente), s((string)($datos->empresa ?? '') ?: '—')],
    [get_string('license:checked', $componente), $fecha(get_config($componente, 'license_checked'))],
    [get_string('license:validuntil', $componente), $fecha($datos->valido_hasta ?? 0)],
    [get_string('license:error', $componente), s((string)get_config($componente, 'license_error') ?: '—')],
];
echo html_writer::table($tabla);

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out(false), 'class' => 'mb-4']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::start_div('d-flex flex-wrap align-items-end gap-2');
echo html_writer::start_div();
echo html_writer::label(get_string('license:key', $componente), 'id_key', true, ['class' => 'form-label d-block']);
echo html_writer::empty_tag('input', [
    'type' => 'text', 'name' => 'key', 'id' => 'id_key', 'class' => 'form-control', 'size' => 40,
    'value' => (string)get_config($componente, 'license_key'), 'autocomplete' => 'off',
]);
echo html_writer::end_div();
echo html_writer::tag(
    'button',
    get_string('license:activate', $componente),
    ['type' => 'submit', 'name' => 'action', 'value' => 'activate', 'class' => 'btn btn-primary']
);
echo html_writer::tag(
    'button',
    get_string('license:check', $componente),
    ['type' => 'submit', 'name' => 'action', 'value' => 'check', 'class' => 'btn btn-secondary']
);
echo html_writer::end_div();
echo html_writer::end_tag('form');

echo html_writer::tag('p', get_string('license:text', $componente), ['class' => 'alert alert-info']);

echo $OUTPUT->footer();
