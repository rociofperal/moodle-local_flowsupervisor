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

namespace local_flowsupervisor\local;

/**
 * Log mode (setting measure = log): the Moodle log events of tutors become beats.
 *
 * Same rules as the browser heartbeat: only people who tutor a running course are measured, an
 * event in a course where they are not a tutor (for example, where they are a learner) is skipped,
 * and site-level events count as platform time (course 0). The last log id read is kept in the
 * setting loglastid; the first run starts from the current end of the log instead of rebuilding
 * the past.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class log_reader {
    /** @var int Log rows read per run. */
    public const LOTE = 20000;

    /**
     * Reads the new log rows.
     *
     * @param int $now
     * @return int Beats recorded.
     */
    public static function run(int $now): int {
        global $DB;
        if (get_config('local_flowsupervisor', 'measure') !== 'log') {
            return 0;
        }
        $ultimo = get_config('local_flowsupervisor', 'loglastid');
        if ($ultimo === false) {
            set_config('loglastid', (int)$DB->get_field_sql('SELECT MAX(id) FROM {logstore_standard_log}'), 'local_flowsupervisor');
            return 0;
        }
        $tutores = tutor_map::all_tutors($now);
        $filas = $DB->get_records_select(
            'logstore_standard_log',
            'id > ? AND userid > 0',
            [(int)$ultimo],
            'id ASC',
            'id, userid, courseid, ip, timecreated',
            0,
            self::LOTE
        );
        $latidos = 0;
        foreach ($filas as $fila) {
            $ultimo = (int)$fila->id;
            $userid = (int)$fila->userid;
            if (!isset($tutores[$userid])) {
                continue;
            }
            $curso = (int)$fila->courseid;
            if ($curso === (int)SITEID) {
                $curso = 0;
            } else if ($curso && !in_array($curso, $tutores[$userid], true)) {
                continue;
            }
            if (hours::beat($userid, $curso, (string)$fila->ip, (int)$fila->timecreated, 'log')) {
                $latidos++;
            }
        }
        set_config('loglastid', (int)$ultimo, 'local_flowsupervisor');
        return $latidos;
    }
}
