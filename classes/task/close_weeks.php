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
 * Every day: closes the finished weeks of every tutor against the weekly minimum and saves the
 * weekly snapshot of the quality index.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class close_weeks extends \core\task\scheduled_task {
    /**
     * Name of the task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:closeweeks', 'local_flowsupervisor');
    }

    /**
     * Runs the task.
     *
     * @return void
     */
    public function execute(): void {
        $cerradas = \local_flowsupervisor\local\hours::close_finished_weeks(time());
        mtrace("  $cerradas weeks closed");
        $filas = \local_flowsupervisor\local\index::snapshot_finished_weeks(time());
        mtrace("  $filas index snapshots saved");
    }
}
