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
 * Every ten minutes: closes idle sessions, in log mode reads the new log rows, and deletes the rows
 * older than the retention years (retentionyears, 4 by default).
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class maintenance extends \core\task\scheduled_task {
    /**
     * Name of the task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:maintenance', 'local_flowsupervisor');
    }

    /**
     * Runs the task.
     *
     * @return void
     */
    public function execute(): void {
        $ahora = time();
        \local_flowsupervisor\local\log_reader::run($ahora);
        \local_flowsupervisor\local\hours::close_idle_sessions($ahora);
        \local_flowsupervisor\local\retention::run($ahora);
    }
}
