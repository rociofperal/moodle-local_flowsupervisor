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

namespace local_flowsupervisor\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_flowsupervisor\local\hours;
use local_flowsupervisor\local\tutor_map;

/**
 * Heartbeat from the tutor's browser.
 *
 * Only people who tutor a running course are measured. A beat on a page of a course where the
 * person is not a tutor (for example, a course where they are a learner) is not recorded; a beat
 * on a platform page counts as platform time (course 0). Data keeps being recorded without a
 * licence, so that the history has no gaps.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class heartbeat extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course of the page, or the site id for platform pages'),
        ]);
    }

    /**
     * Records the beat.
     *
     * @param int $courseid
     * @return array
     */
    public static function execute(int $courseid): array {
        global $USER;
        ['courseid' => $courseid] = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        self::validate_context(\context_system::instance());

        if (get_config('local_flowsupervisor', 'measure') !== 'heartbeat' || !isloggedin() || isguestuser()) {
            return ['counted' => false];
        }
        $ahora = time();
        $cursos = tutor_map::cached_tutor_courses((int)$USER->id, $ahora);
        if (!$cursos) {
            return ['counted' => false];
        }
        $curso = ($courseid === (int)SITEID || $courseid <= 0) ? 0 : $courseid;
        if ($curso && !in_array($curso, $cursos, true)) {
            return ['counted' => false];
        }
        return ['counted' => hours::beat((int)$USER->id, $curso, (string)getremoteaddr(), $ahora)];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'counted' => new external_value(PARAM_BOOL, 'Whether the beat was recorded'),
        ]);
    }
}
