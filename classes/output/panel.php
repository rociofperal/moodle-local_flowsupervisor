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

use local_flowsupervisor\local\index;
use local_flowsupervisor\local\report;
use local_flowsupervisor\local\tutor_map;

/**
 * Panel of tutors: headline figures and one row per tutor, for a week and a category.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class panel implements \renderable, \templatable {
    /** @var int */
    protected $now;

    /** @var int */
    protected $weekstart;

    /** @var int[]|null Categories allowed to the viewer, null for all. */
    protected $allowed;

    /** @var int Category chosen, 0 for all the allowed ones. */
    protected $categoryid;

    /**
     * Constructor.
     *
     * @param int $now
     * @param int $weekstart
     * @param int[]|null $allowed
     * @param int $categoryid
     */
    public function __construct(int $now, int $weekstart, ?array $allowed, int $categoryid = 0) {
        $this->now = $now;
        $this->weekstart = $weekstart;
        $this->allowed = $allowed;
        $this->categoryid = $categoryid;
    }

    /**
     * Data for the template.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        \local_flowsupervisor\local\tutor_map::memoise(true);
        try {
            return $this->build($output);
        } finally {
            \local_flowsupervisor\local\tutor_map::memoise(false);
        }
    }

    /**
     * Data for the template, with the answers about courses and learners kept in memory.
     *
     * @param \renderer_base $output
     * @return array
     */
    private function build(\renderer_base $output): array {
        $categorias = $this->categoryid ? [$this->categoryid] : $this->allowed;
        $filas = [];
        $mapa = report::tutors($this->now, $categorias);
        $usuarios = report::users(array_keys($mapa));
        $debajo = 0;
        $vencidasr = 0;
        $vencidasc = 0;
        $respuesta = 0;
        $contestadas = 0;
        $todas = report::rows($mapa, $this->weekstart, $this->now);
        foreach ($mapa as $userid => $cursos) {
            $r = $todas[$userid];
            $u = $usuarios[$userid];
            if ($r->selweek && !(int)$r->selweek->met) {
                $debajo++;
            }
            $vencidasr += $r->overdueresponse;
            $vencidasc += $r->overduegrading;
            $respuesta += $r->avgresponse * $r->answered;
            $contestadas += $r->answered;
            $semana = $r->week;
            $filas[] = [
                'fullname' => fullname($u),
                'username' => $u->username,
                'initials' => helper::initials($u),
                'url' => (new \moodle_url('/local/flowsupervisor/tutor.php', ['id' => $userid, 'week' => $this->weekstart]))->out(false),
                'alsolearner' => $r->alsolearner,
                'courses' => count($r->courses),
                'learners' => $r->learners,
                'load' => $r->load,
                'overratio' => $r->overratio,
                'weekhours' => helper::hm($semana->seconds),
                'weekmin' => helper::hm($semana->minseconds),
                'weeklight' => $semana->met ? 'green' : 'amber',
                'total' => helper::hm($r->total),
                'weeksmet' => $r->weekscount ? helper::str('panel:weeksof', (object)['met' => $r->weeksmet,
                    'count' => $r->weekscount]) : '–',
                'avgresponse' => $r->answered ? helper::hm($r->avgresponse) : '–',
                'open' => $r->open,
                'overdue' => $r->overdue,
                'index' => helper::index_cell($r->index),
                'sortindex' => $r->index->index === null ? -1 : (int)round($r->index->index),
            ];
        }
        usort($filas, fn($a, $b) => [$a['sortindex'], $a['fullname']] <=> [$b['sortindex'], $b['fullname']]);

        $medias = report::overview(array_keys($mapa), $this->now);
        $general = [];
        foreach ($medias as $userid => $m) {
            $partes = [];
            foreach (index::DIMENSIONS as $d) {
                $partes[] = ['score' => helper::score($m->$d), 'light' => helper::light($m->$d)];
            }
            $general[] = [
                'fullname' => fullname($usuarios[$userid]),
                'username' => $usuarios[$userid]->username,
                'url' => (new \moodle_url('/local/flowsupervisor/tutor.php', ['id' => $userid]))->out(false),
                'parts' => $partes,
                'weeks' => $m->weeks,
                'score' => helper::score($m->index),
                'light' => helper::light($m->index),
                'sortindex' => $m->index === null ? -1 : $m->index,
            ];
        }
        usort($general, fn($a, $b) => [$a['sortindex'], $a['fullname']] <=> [$b['sortindex'], $b['fullname']]);
        $explicacion = array_map(fn($d) => ['name' => helper::str('dimension:' . $d),
            'help' => helper::str('dimension:' . $d . '_help')], index::DIMENSIONS);

        $sintutor = array_filter(tutor_map::courses_without_tutor($this->now), fn($c) => $categorias === null
            || in_array((int)$c->category, $categorias, true));
        $minimo = (object)[
            'hours' => helper::hm((int)round((float)get_config('local_flowsupervisor', 'minhours') * HOURSECS)),
            'days' => (int)get_config('local_flowsupervisor', 'mindays'),
        ];
        $kpis = [
            ['value' => count($filas), 'label' => helper::str('panel:kpi_tutors'), 'light' => 'neutral'],
            ['value' => $debajo, 'label' => helper::str('panel:kpi_below', $minimo), 'light' => $debajo ? 'red' : 'green'],
            ['value' => $vencidasr, 'label' => helper::str('panel:kpi_unanswered', (int)get_config(
                'local_flowsupervisor',
                'responsehours'
            ) ?: 48), 'light' => $vencidasr ? 'red' : 'green'],
            ['value' => $vencidasc, 'label' => helper::str('panel:kpi_ungraded', (int)get_config(
                'local_flowsupervisor',
                'gradingdays'
            ) ?: 7), 'light' => $vencidasc ? 'amber' : 'green'],
            ['value' => $contestadas ? helper::hm((int)round($respuesta / $contestadas)) : '–',
                'label' => helper::str('panel:kpi_response'), 'light' => 'neutral'],
            ['value' => count($sintutor), 'label' => helper::str('panel:kpi_notutor'), 'light' => $sintutor ? 'amber' : 'green'],
        ];

        $todas = $this->allowed === null ? 'panel:allcategories' : 'panel:allmycategories';
        $opcionescat = [['value' => 0, 'name' => helper::str($todas), 'selected' => !$this->categoryid]];
        foreach (\core_course_category::make_categories_list() as $id => $nombre) {
            if ($this->allowed === null || in_array((int)$id, $this->allowed, true)) {
                $opcionescat[] = ['value' => $id, 'name' => $nombre, 'selected' => (int)$id === $this->categoryid];
            }
        }
        $semanas = [];
        $w = report::last_week($this->now);
        for ($i = 0; $i < report::WEEKS; $i++) {
            $semanas[] = ['value' => $w, 'name' => helper::week($w), 'selected' => $w === $this->weekstart];
            $w = \local_flowsupervisor\local\hours::week_start($w - 1);
        }

        $exportar = fn(string $formato) => (new \moodle_url('/local/flowsupervisor/export.php', ['format' => $formato,
            'week' => $this->weekstart, 'category' => $this->categoryid]))->out(false);
        return [
            'weeklabel' => helper::week($this->weekstart),
            'exportexcel' => $exportar('excel'),
            'exportcsv' => $exportar('csv'),
            'categories' => $opcionescat,
            'weeks' => $semanas,
            'action' => (new \moodle_url('/local/flowsupervisor/index.php'))->out(false),
            'kpis' => $kpis,
            'rows' => $filas,
            'hasrows' => (bool)$filas,
            'overview' => $general,
            'overviewnote' => helper::str('panel:overview_note', report::WEEKS),
            'partshelp' => $explicacion,
            'ratio' => tutor_map::RATIO,
            'notutor' => array_values(array_map(fn($c) => ['name' => format_string($c->fullname),
                'url' => (new \moodle_url('/local/flowsupervisor/course.php', ['id' => $c->id]))->out(false)], $sintutor)),
            'hasnotutor' => (bool)$sintutor,
        ];
    }
}
