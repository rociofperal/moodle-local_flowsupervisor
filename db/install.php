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
 * Installation of Supervisor Flow.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Tracking starts now: weeks before the installation are never closed as not met.
 *
 * @return bool
 */
function xmldb_local_flowsupervisor_install() {
    set_config('trackingsince', time(), 'local_flowsupervisor');
    \local_flowsupervisor\local\requirement::apply_defaults();
    \local_flowsupervisor\local\course_hours::ensure_field();
    \local_flowsupervisor\local\ai_drafts::ensure_field();
    return true;
}
