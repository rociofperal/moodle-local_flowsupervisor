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

namespace local_flowsupervisor;

use local_flowsupervisor\local\install_guard;
use local_flowsupervisor\local\navigation;
use local_flowsupervisor\local\tutor_map;

/**
 * Hook callbacks of Supervisor Flow.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * Adds "Tutor supervision" to the primary navigation, next to the dashboard, for whoever may see
     * the tutors of the site or of some category (see local\navigation::show_entry()).
     *
     * @param \core\hook\navigation\primary_extend $hook
     * @return void
     */
    public static function primary_extend(\core\hook\navigation\primary_extend $hook): void {
        global $USER;
        if (!install_guard::schema_ready() || !isloggedin() || isguestuser()) {
            return;
        }
        if (!navigation::show_entry((int)$USER->id)) {
            return;
        }
        $primaria = $hook->get_primaryview();
        if ($primaria->find(navigation::NODEKEY, null)) {
            return;
        }
        $nodo = \navigation_node::create(
            get_string('nav:title', 'local_flowsupervisor'),
            new \moodle_url('/local/flowsupervisor/index.php'),
            \navigation_node::TYPE_CUSTOM,
            null,
            navigation::NODEKEY,
            new \pix_icon('i/report', '')
        );
        $despues = null;
        foreach (['mycourses', 'siteadminnode'] as $clave) {
            if ($primaria->find($clave, null)) {
                $despues = $clave;
                break;
            }
        }
        $primaria->add_node($nodo, $despues);
    }

    /**
     * Loads the heartbeat on the pages of people who tutor a running course.
     *
     * @param \core\hook\output\before_footer_html_generation $hook
     * @return void
     */
    public static function before_footer_html_generation(\core\hook\output\before_footer_html_generation $hook): void {
        global $PAGE, $USER;
        if (!install_guard::page_is_safe() || !isloggedin() || isguestuser()) {
            return;
        }
        if (get_config('local_flowsupervisor', 'measure') !== 'heartbeat') {
            return;
        }
        if (!tutor_map::cached_tutor_courses((int)$USER->id, time())) {
            return;
        }
        $PAGE->requires->js_call_amd('local_flowsupervisor/heartbeat', 'init', [
            (int)$PAGE->course->id,
            (int)get_config('local_flowsupervisor', 'heartbeat') ?: 60,
            (int)get_config('local_flowsupervisor', 'inactivity') ?: 15,
        ]);
    }
}
