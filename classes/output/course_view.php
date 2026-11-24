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

namespace local_flowsupervisor\output;

use local_flowsupervisor\local\hours;
use local_flowsupervisor\local\pending;
use local_flowsupervisor\local\report;
use local_flowsupervisor\local\tutor_map;

/**
 * View of a course: its tutors and how the learners are shared among them, open questions,
 * submissions waiting for a grade and learners nobody answers for.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_view implements \renderable, \templatable {
    /** @var \stdClass */
    protected $course;

    /** @var int */
    protected $now;

    /** @var int */
    protected $viewerid;

    /**
     * Constructor.
     *
     * @param \stdClass $course
     * @param int $now
     * @param int $viewerid Who looks: the tutors are links only if they may see their record.
     */
    public function __construct(\stdClass $course, int $now, int $viewerid) {
        $this->course = $course;
        $this->now = $now;
        $this->viewerid = $viewerid;
    }

    /**
     * Data for the template.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        global $DB;
        $id = (int)$this->course->id;
        $semana = report::last_week($this->now);
        $alumnado = tutor_map::course_learners($id);
        $cubiertos = [];
        $tutores = [];
        foreach (tutor_map::course_tutors($id) as $userid) {
            $u = $DB->get_record('user', ['id' => $userid], 'id, username, ' . implode(', ', \core_user\fields::get_name_fields()));
            $suyos = tutor_map::learners($userid, $id);
            $cubiertos += $suyos;
            $grupos = array_map(fn($g) => format_string($g->name), groups_get_all_groups($id, $userid));
            $r = report::index_of($userid, $id, $semana, $this->now);
            $tutores[] = [
                'fullname' => fullname($u),
                'initials' => helper::initials($u),
                'url' => report::can_view_tutor($this->viewerid, $userid, $this->now)
                    ? (new \moodle_url('/local/flowsupervisor/tutor.php', ['id' => $userid]))->out(false) : '',
                'groups' => (int)$this->course->groupmode === SEPARATEGROUPS
                    ? ($grupos ? implode(', ', $grupos) : helper::str('course:nogroup')) : helper::str('course:wholecourse'),
                'learners' => count($suyos),
                'week' => helper::hm(hours::course_seconds($userid, $id, hours::week_start($this->now), $this->now + 1)),
                'index' => helper::index_cell($r),
            ];
        }
        $items = report::course_items($id, $this->now);
        $respuesta = array_filter($items, fn($i) => pending::is_response($i->type));
        $correccion = array_filter($items, fn($i) => !pending::is_response($i->type));
        $vencidos = fn(array $l) => count(array_filter($l, fn($i) => $i->overdue));
        $sin = count(array_diff_key($alumnado, $cubiertos));

        $fechas = userdate((int)$this->course->startdate, get_string('strftimedatefullshort', 'langconfig'));
        if ((int)$this->course->enddate) {
            $fechas .= ' – ' . userdate((int)$this->course->enddate, get_string('strftimedatefullshort', 'langconfig'));
        }
        $opciones = [['value' => 0, 'name' => helper::str('dossier:wholecourse')]];
        foreach (groups_get_all_groups($id) as $g) {
            $opciones[] = ['value' => (int)$g->id, 'name' => format_string($g->name)];
        }
        return [
            'candossier' => has_capability('local/flowsupervisor:exportdossier', \context_course::instance($id), $this->viewerid),
            'dossierurl' => (new \moodle_url('/local/flowsupervisor/dossier.php'))->out(false),
            'courseid' => $id,
            'hasgroups' => count($opciones) > 1,
            'groups' => $opciones,
            'fullname' => format_string($this->course->fullname),
            'dates' => $fechas,
            'courseurl' => (new \moodle_url('/course/view.php', ['id' => $id]))->out(false),
            'kpis' => [
                ['value' => count($alumnado), 'label' => helper::str('course:kpi_learners'), 'light' => 'neutral'],
                ['value' => count($tutores), 'label' => helper::str('course:kpi_tutors'), 'light' => $tutores ? 'neutral' : 'red'],
                ['value' => $sin, 'label' => helper::str('course:kpi_uncovered'), 'light' => $sin ? 'red' : 'green'],
                ['value' => count($respuesta), 'label' => helper::str('course:kpi_questions', $vencidos($respuesta)),
                    'light' => $vencidos($respuesta) ? 'red' : (count($respuesta) ? 'amber' : 'green')],
                ['value' => count($correccion), 'label' => helper::str('course:kpi_grading', $vencidos($correccion)),
                    'light' => $vencidos($correccion) ? 'red' : (count($correccion) ? 'amber' : 'green')],
            ],
            'tutors' => $tutores,
            'hastutors' => (bool)$tutores,
            'weeklabel' => helper::week($semana),
            'items' => array_map(fn($i) => helper::item($i), array_values($items)),
            'hasitems' => (bool)$items,
        ];
    }
}
