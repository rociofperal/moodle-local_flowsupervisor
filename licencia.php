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

use local_flowsupervisor\local\licencia;

admin_externalpage_setup('local_flowsupervisor_licencia');
require_capability('local/flowsupervisor:configure', context_system::instance());

$accion = optional_param('accion', '', PARAM_ALPHA);
if ($accion !== '' && confirm_sesskey()) {
    if ($accion === 'activar') {
        $resultado = licencia::activar(required_param('clave', PARAM_RAW_TRIMMED));
    } else {
        $resultado = licencia::comprobar();
    }
    if ($resultado->ok) {
        $mensaje = (string)($resultado->datos->mensaje ?? '');
        $tipo = in_array((string)($resultado->datos->estado ?? ''), licencia::ESTADOS_VALIDOS, true)
            ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING;
    } else {
        $mensaje = $resultado->error;
        $tipo = \core\output\notification::NOTIFY_ERROR;
    }
    redirect($PAGE->url, $mensaje, null, $tipo);
}

$estado = licencia::estado();
$datos = $estado->datos;
$componente = licencia::COMPONENTE;

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('licencia:titulo', $componente));

if ($estado->desbloqueado) {
    echo $OUTPUT->notification(get_string('licencia:activa', $componente), \core\output\notification::NOTIFY_SUCCESS);
} else {
    echo $OUTPUT->notification(get_string('licencia:inactiva', $componente), \core\output\notification::NOTIFY_WARNING);
}

$fecha = function ($valor) use ($componente): string {
    return (int)$valor > 0 ? userdate((int)$valor) : get_string('licencia:nunca', $componente);
};
$tabla = new html_table();
$tabla->attributes['class'] = 'generaltable';
$textoestado = $datos
    ? s(($datos->mensaje ?? '') . ' (' . ($datos->estado ?? '') . ')')
    : get_string('licencia:sin_datos', $componente);
$tabla->data = [
    [get_string('licencia:estado', $componente), $textoestado],
    [get_string('licencia:campus', $componente), s((string)($datos->sitio_licencia ?? '') ?: '—')],
    [get_string('licencia:pruebas', $componente), s((string)($datos->sitio_pruebas ?? '') ?: '—')],
    [get_string('licencia:empresa', $componente), s((string)($datos->empresa ?? '') ?: '—')],
    [get_string('licencia:comprobada', $componente), $fecha(get_config($componente, 'licencia_comprobada_el'))],
    [get_string('licencia:valido_hasta', $componente), $fecha($datos->valido_hasta ?? 0)],
    [get_string('licencia:error', $componente), s((string)get_config($componente, 'licencia_error') ?: '—')],
];
echo html_writer::table($tabla);

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out(false), 'class' => 'mb-4']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::start_div('d-flex flex-wrap align-items-end gap-2');
echo html_writer::start_div();
echo html_writer::label(get_string('licencia:clave', $componente), 'id_clave', true, ['class' => 'form-label d-block']);
echo html_writer::empty_tag('input', [
    'type' => 'text', 'name' => 'clave', 'id' => 'id_clave', 'class' => 'form-control', 'size' => 40,
    'value' => (string)get_config($componente, 'licencia_clave'), 'autocomplete' => 'off',
]);
echo html_writer::end_div();
echo html_writer::tag(
    'button',
    get_string('licencia:activar', $componente),
    ['type' => 'submit', 'name' => 'accion', 'value' => 'activar', 'class' => 'btn btn-primary']
);
echo html_writer::tag(
    'button',
    get_string('licencia:comprobar', $componente),
    ['type' => 'submit', 'name' => 'accion', 'value' => 'comprobar', 'class' => 'btn btn-secondary']
);
echo html_writer::end_div();
echo html_writer::end_tag('form');

echo html_writer::tag('p', get_string('licencia:texto', $componente), ['class' => 'alert alert-info']);

echo $OUTPUT->footer();
