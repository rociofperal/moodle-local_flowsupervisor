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

namespace local_flowsupervisor\task;

/**
 * Weekly check of the FormaFlow licence.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class comprobar_licencia extends \core\task\scheduled_task {
    /**
     * Name shown in the scheduled tasks list.
     *
     * @return string
     */
    public function get_name() {
        return get_string('tarea:comprobar_licencia', 'local_flowsupervisor');
    }

    /**
     * Renews the signed proof. A failure is recorded and changes nothing: the plugin keeps its
     * current state until the stored proof expires.
     *
     * @return void
     */
    public function execute() {
        $resultado = \local_flowsupervisor\local\licencia::comprobar();
        mtrace($resultado->ok ? 'Licencia: ' . ($resultado->datos->estado ?? '') : 'Licencia: ' . $resultado->error);
    }
}
