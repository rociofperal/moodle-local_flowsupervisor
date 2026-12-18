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

use local_flowsupervisor\local\ai_drafts;
use local_flowsupervisor\local\hours;
use local_flowsupervisor\local\pending;
use local_flowsupervisor\local\report;
use local_flowsupervisor\local\requirement;
use local_flowsupervisor\local\tutor_map;

/**
 * Record of a tutor: hours by week against the minimum, the calendar of connections, the breakdown
 * of the index, each course, the oldest pending items and the last sessions. The same record is the
 * page "My activity" when the tutor looks at their own.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tutor_record implements \renderable, \templatable {
    /** @var int */
    protected $userid;

    /** @var int */
    protected $now;

    /** @var int */
    protected $weekstart;

    /** @var bool The tutor looking at their own record. */
    protected $own;

    /**
     * Constructor.
     *
     * @param int $userid
     * @param int $now
     * @param int $weekstart Week of the index.
     * @param bool $own
     */
    public function __construct(int $userid, int $now, int $weekstart, bool $own = false) {
        $this->userid = $userid;
        $this->now = $now;
        $this->weekstart = $weekstart;
        $this->own = $own;
    }

    /**
     * Bars of hours per week: the closed weeks and the current one.
     *
     * @return array
     */
    protected function weeks(): array {
        $semanas = report::closed_weeks($this->userid, hours::week_start($this->now));
        $actual = hours::week_progress($this->userid, $this->now);
        $maximo = max(1, $actual->seconds, $actual->minseconds);
        foreach ($semanas as $s) {
            $maximo = max($maximo, (int)$s->seconds, (int)$s->minseconds);
        }
        $barras = [];
        foreach ($semanas as $s) {
            $barras[] = [
                'label' => helper::week_short((int)$s->weekstart),
                'title' => helper::week((int)$s->weekstart),
                'hours' => helper::hm((int)$s->seconds),
                'height' => (int)round(100 * (int)$s->seconds / $maximo),
                'met' => (bool)(int)$s->met,
                'current' => false,
            ];
        }
        $barras[] = [
            'label' => helper::week_short($actual->weekstart),
            'title' => helper::week($actual->weekstart),
            'hours' => helper::hm($actual->seconds),
            'height' => (int)round(100 * $actual->seconds / $maximo),
            'met' => true,
            'current' => true,
        ];
        return [
            'bars' => $barras,
            'minline' => (int)round(100 * $actual->minseconds / $maximo),
            'minlabel' => helper::str('record:minline', helper::hm($actual->minseconds)),
            'hasmin' => $actual->minseconds > 0,
        ];
    }

    /**
     * Heat map: one column per week, one row per day from Monday to Sunday.
     *
     * @return array
     */
    protected function heat(): array {
        $dias = report::days($this->userid, $this->now);
        $hoy = (int)userdate($this->now, '%Y%m%d', \core_date::get_server_timezone());
        $semana = hours::week_start($this->now) - (report::HEATWEEKS - 1) * WEEKSECS;
        $columnas = [];
        for ($i = 0; $i < report::HEATWEEKS; $i++) {
            $celdas = [];
            $d = new \DateTime('@' . $semana);
            $d->setTimezone(\core_date::get_server_timezone_object());
            for ($j = 0; $j < 7; $j++) {
                $clave = (int)$d->format('Ymd');
                $s = $dias[$clave] ?? 0;
                $nivel = $s <= 0 ? 0 : ($s < 30 * MINSECS ? 1 : ($s < 90 * MINSECS ? 2 : ($s < 3 * HOURSECS ? 3 : 4)));
                $celdas[] = [
                    'level' => $clave > $hoy ? 'future' : (string)$nivel,
                    'title' => helper::date($d->getTimestamp(), helper::str('format:fulldate')) . ': ' . helper::hm($s),
                ];
                $d->modify('+1 day');
            }
            $columnas[] = ['label' => helper::week_short($semana), 'cells' => $celdas];
            $semana = hours::week_end($semana);
        }
        return $columnas;
    }

    /**
     * Data for the template.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        global $DB, $USER;
        $u = $DB->get_record('user', ['id' => $this->userid], '*', MUST_EXIST);
        $cursos = tutor_map::tutor_courses($this->userid, $this->now);
        $actual = hours::week_progress($this->userid, $this->now);
        $minimo = hours::minimum_for($this->userid, $this->now);

        $alumnos = 0;
        $inicio = $this->now;
        $porcurso = [];
        $huecomax = 0;
        $huecocurso = '';
        foreach ($cursos as $id => $c) {
            $suyos = count(tutor_map::learners($this->userid, $id));
            $alumnos += $suyos;
            $inicio = min($inicio, (int)$c->startdate);
            $grupos = array_map(fn($g) => format_string($g->name), groups_get_all_groups($id, $this->userid));
            $r = report::index_of($this->userid, $id, $this->weekstart, $this->now);
            if ($suyos) {
                $hueco = requirement::longest_gap($this->userid, $id, $this->now - 4 * WEEKSECS, $this->now, $this->now);
                if ($hueco > $huecomax) {
                    $huecomax = $hueco;
                    $huecocurso = format_string($c->fullname);
                }
            }
            $porcurso[] = [
                'name' => format_string($c->fullname),
                'groups' => (int)$c->groupmode === SEPARATEGROUPS && $grupos ? implode(', ', $grupos) : '',
                'learners' => $suyos,
                'learnerstext' => helper::count_str('record:learners', $suyos),
                'index' => helper::index_cell($r),
                'width' => $r->index === null ? 0 : (int)round($r->index),
                'url' => (!$this->own && \local_flowsupervisor\local\navigation::can_view_course((int)$USER->id, $c))
                    ? (new \moodle_url('/local/flowsupervisor/course.php', ['id' => $id]))->out(false) : '',
            ];
        }

        $semanas = report::closed_weeks($this->userid, hours::week_start($this->now));
        $cumplidas = count(array_filter($semanas, fn($s) => (int)$s->met));
        $resumen = pending::summary(
            $this->userid,
            hours::week_start($this->now) - report::WEEKS * WEEKSECS,
            $this->now + 1,
            $this->now
        );
        $indice = report::index_of($this->userid, 0, $this->weekstart, $this->now);
        $abiertos = report::open_items($this->userid, $this->now);
        $maxgap = (int)get_config('local_flowsupervisor', 'maxgapdays') ?: 5;

        $kpis = [
            ['value' => helper::hm($actual->seconds), 'label' => helper::str('record:kpi_week', helper::hm($actual->minseconds)),
                'light' => $actual->met ? 'green' : 'amber'],
            ['value' => helper::hm(hours::total_seconds($this->userid, $inicio)), 'label' => helper::str('record:kpi_total'),
                'light' => 'neutral'],
            ['value' => $semanas ? helper::str('panel:weeksof', (object)['met' => $cumplidas, 'count' => count($semanas)]) : '–',
                'label' => helper::str('record:kpi_weeks'),
                'light' => !$semanas ? 'neutral' : ($cumplidas === count($semanas) ? 'green' : ($cumplidas * 2 >= count($semanas)
                    ? 'amber' : 'red'))],
            ['value' => helper::count_str('record:days', $huecomax), 'label' => $huecocurso ? helper::str('record:kpi_gap', $huecocurso)
                : helper::str('record:kpi_gapnone'), 'light' => $huecomax >= $maxgap ? 'red' : ($huecomax >= 3 ? 'amber' : 'green')],
            ['value' => $resumen->response->closed ? helper::hm($resumen->response->avgseconds) : '–',
                'label' => helper::str('record:kpi_response'), 'light' => 'neutral'],
        ];

        $sesiones = array_map(fn($s) => [
            'start' => userdate((int)$s->timestart, get_string('strftimedatetimeshort', 'langconfig')),
            'duration' => helper::hm((int)$s->seconds),
            'ip' => s($s->ip),
            'source' => helper::str('source:' . $s->source),
        ], report::sessions($this->userid));
        $marcas = array_map(fn($f) => ['text' => helper::str('record:flag', (object)[
            'when' => userdate((int)$f->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            'ip1' => s($f->ip1),
            'ip2' => s($f->ip2),
        ])], report::flags($this->userid, $this->now));

        $otras = [];
        $w = report::last_week($this->now);
        for ($i = 0; $i < report::WEEKS; $i++) {
            $otras[] = ['value' => $w, 'name' => helper::week($w), 'selected' => $w === $this->weekstart];
            $w = hours::week_start($w - 1);
        }

        return [
            'own' => $this->own,
            'fullname' => fullname($u),
            'username' => $u->username,
            'initials' => helper::initials($u),
            'subtitle' => helper::str(count($cursos) === 1 ? 'record:subtitle1' : 'record:subtitle', (object)[
                'courses' => count($cursos),
                'learners' => $alumnos,
                'minimum' => helper::str('record:minimum', (object)['hours' => helper::hm($minimo->minseconds),
                    'days' => $minimo->mindays]),
            ]),
            'overratio' => $alumnos > tutor_map::RATIO,
            'ratio' => tutor_map::RATIO,
            'index' => helper::index_cell($indice),
            'weeklabel' => helper::week($this->weekstart),
            'weeks' => $otras,
            'action' => (new \moodle_url($this->own ? '/local/flowsupervisor/my.php' : '/local/flowsupervisor/tutor.php'))->out(false),
            'userid' => $this->userid,
            'reporturl' => (new \moodle_url('/local/flowsupervisor/tutor_report.php', ['id' => $this->userid,
                'week' => $this->weekstart]))->out(false),
            'exporturl' => (new \moodle_url('/local/flowsupervisor/export.php', ['format' => 'csv',
                'tutor' => $this->userid]))->out(false),
            'backurl' => $this->own ? '' : (new \moodle_url('/local/flowsupervisor/index.php', ['week' => $this->weekstart]))->out(false),
            'kpis' => $kpis,
            'chart' => $this->weeks(),
            'heat' => $this->heat(),
            'breakdown' => helper::breakdown($indice),
            'courses' => $porcurso,
            'hascourses' => (bool)$porcurso,
            'items' => array_map(fn($i) => $this->with_draft(helper::item($i, true), $i), array_slice($abiertos, 0, 10)),
            'hasitems' => (bool)$abiertos,
            'moreitems' => count($abiertos) > 10 ? helper::str('record:moreitems', count($abiertos) - 10) : '',
            'sessions' => array_values($sesiones),
            'hassessions' => (bool)$sesiones,
            'flags' => array_values($marcas),
            'hasflags' => (bool)$marcas,
            'workersurl' => (new \moodle_url('/local/flowsupervisor/workers.php'))->out(false),
        ] + $this->inactive();
    }

    /**
     * Adds the "Propose a reply" button to an item of the tutor's own record, where they may ask for
     * an AI draft.
     *
     * @param array $fila Item as exported.
     * @param \stdClass $item Pending item.
     * @return array
     */
    protected function with_draft(array $fila, \stdClass $item): array {
        if (
            $this->own && in_array($item->type, ai_drafts::KINDS, true)
            && ai_drafts::can_draft($this->userid, (int)$item->courseid)
        ) {
            $fila['draft'] = ['kind' => $item->type, 'itemid' => (int)$item->id, 'courseid' => 0,
                'label' => helper::str('ai:propose')];
        }
        return $fila;
    }

    /**
     * Learners of the tutor who have stopped coming in, only in their own record and only where AI
     * drafts are on in some course.
     *
     * @return array
     */
    protected function inactive(): array {
        global $DB;
        $vacio = ['showinactive' => false, 'inactive' => [], 'hasinactive' => false, 'inactivehelp' => ''];
        if (!$this->own || ai_drafts::mode() === ai_drafts::OFF || !ai_drafts::ai_available()) {
            return $vacio;
        }
        $permitido = [];
        $filas = [];
        foreach (array_slice(ai_drafts::inactive_learners($this->userid, $this->now), 0, 20) as $i) {
            $permitido[$i->courseid] ??= ai_drafts::can_draft($this->userid, $i->courseid);
            $u = $DB->get_record('user', ['id' => $i->learnerid], 'id, ' . implode(', ', \core_user\fields::get_name_fields()));
            $fila = [
                'name' => $u ? fullname($u) : '?',
                'url' => (new \moodle_url('/user/view.php', ['id' => $i->learnerid, 'course' => $i->courseid]))->out(false),
                'course' => format_string((string)$DB->get_field('course', 'fullname', ['id' => $i->courseid])),
                'days' => helper::str('ai:inactivedays', $i->days),
            ];
            if ($permitido[$i->courseid]) {
                $fila['draft'] = ['kind' => ai_drafts::INACTIVE, 'itemid' => $i->learnerid, 'courseid' => $i->courseid,
                    'label' => helper::str('ai:proposemessage')];
            }
            $filas[] = $fila;
        }
        $dias = max(1, (int)get_config('local_flowsupervisor', 'inactivedays') ?: 7);
        return ['showinactive' => true, 'inactive' => $filas, 'hasinactive' => (bool)$filas,
            'inactivehelp' => helper::str('ai:inactive_help', $dias)];
    }
}
