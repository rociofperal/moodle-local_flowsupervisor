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
 * Upgrade steps of Supervisor Flow.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade steps.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_flowsupervisor_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026112500) {
        // Phase 3: connection hours.
        $fichero = __DIR__ . '/install.xml';
        foreach (['session', 'day', 'week', 'minimum', 'flag'] as $nombre) {
            if (!$dbman->table_exists('local_flowsupervisor_' . $nombre)) {
                $dbman->install_one_table_from_xmldb_file($fichero, 'local_flowsupervisor_' . $nombre);
            }
        }
        if (get_config('local_flowsupervisor', 'trackingsince') === false) {
            set_config('trackingsince', time(), 'local_flowsupervisor');
        }
        upgrade_plugin_savepoint(true, 2026112500, 'local', 'flowsupervisor');
    }

    if ($oldversion < 2026112600) {
        // Dedication rules of the set-up wizard: end of each control period and result per course.
        $tabla = new xmldb_table('local_flowsupervisor_week');
        $campo = new xmldb_field('periodend', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'weekstart');
        if (!$dbman->field_exists($tabla, $campo)) {
            $dbman->add_field($tabla, $campo);
        }
        if (!$dbman->table_exists('local_flowsupervisor_periodcourse')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_flowsupervisor_periodcourse');
        }
        \local_flowsupervisor\local\requirement::apply_defaults();
        \local_flowsupervisor\local\course_hours::ensure_field();
        upgrade_plugin_savepoint(true, 2026112600, 'local', 'flowsupervisor');
    }

    if ($oldversion < 2026112700) {
        // Phase 4: pending items to answer or grade.
        if (!$dbman->table_exists('local_flowsupervisor_pending')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_flowsupervisor_pending');
        }
        upgrade_plugin_savepoint(true, 2026112700, 'local', 'flowsupervisor');
    }

    if ($oldversion < 2026112800) {
        // Phase 5: weekly snapshot of the quality index.
        if (!$dbman->table_exists('local_flowsupervisor_index')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_flowsupervisor_index');
        }
        upgrade_plugin_savepoint(true, 2026112800, 'local', 'flowsupervisor');
    }

    if ($oldversion < 2026113000) {
        // Phase 7: alerts sent.
        if (!$dbman->table_exists('local_flowsupervisor_alert')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_flowsupervisor_alert');
        }
        upgrade_plugin_savepoint(true, 2026113000, 'local', 'flowsupervisor');
    }

    if ($oldversion < 2026121400) {
        // 0.10.5: the course settings section is called "Tutor supervision", not "Supervisor Flow".
        \local_flowsupervisor\local\course_hours::rename_category();
        upgrade_plugin_savepoint(true, 2026121400, 'local', 'flowsupervisor');
    }

    if ($oldversion < 2026121800) {
        // 1.0: the licence settings have English names. The stored key and proof are kept.
        $nombres = ['licencia_clave' => 'license_key', 'licencia_datos' => 'license_data',
            'licencia_firma' => 'license_signature', 'licencia_error' => 'license_error',
            'licencia_comprobada_el' => 'license_checked'];
        foreach ($nombres as $antiguo => $nuevo) {
            $valor = get_config('local_flowsupervisor', $antiguo);
            if ($valor !== false && get_config('local_flowsupervisor', $nuevo) === false) {
                set_config($nuevo, $valor, 'local_flowsupervisor');
            }
            unset_config($antiguo, 'local_flowsupervisor');
        }
        \local_flowsupervisor\local\license::forget();
        // 1.0: AI reply drafts of the tutor.
        if (!$dbman->table_exists('local_flowsupervisor_aidraft')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_flowsupervisor_aidraft');
        }
        \local_flowsupervisor\local\ai_drafts::ensure_field();
        upgrade_plugin_savepoint(true, 2026121800, 'local', 'flowsupervisor');
    }

    return true;
}
