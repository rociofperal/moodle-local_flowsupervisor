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

use local_flowsupervisor\output\helper;

/**
 * Rows of the CSV and Excel exports (phase 8): the panel of tutors and the weekly history of one
 * tutor. The figures come from the same functions as the screens, so they are the same.
 *
 * Every time is given twice: as decimal hours, a number a spreadsheet can add up, and as the text
 * the screen shows ("7 h 20").
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class export {
    /** @var int Closed weeks in the history of a tutor. */
    public const HISTORY = 52;

    /**
     * Seconds as decimal hours, rounded to hundredths.
     *
     * @param int $segundos
     * @return float
     */
    public static function hours(int $segundos): float {
        return round(max(0, $segundos) / HOURSECS, 2);
    }

    /**
     * A date as YYYY-MM-DD in the timezone of the site, which a spreadsheet reads as a date.
     *
     * @param int $t
     * @return string
     */
    public static function iso(int $t): string {
        $d = new \DateTime('@' . $t);
        $d->setTimezone(\core_date::get_server_timezone_object());
        return $d->format('Y-m-d');
    }

    /**
     * A score as a whole number, or an empty cell without data.
     *
     * @param float|null $score
     * @return int|string
     */
    public static function score(?float $score) {
        return $score === null ? '' : (int)round($score);
    }

    /**
     * Yes or no in the language of the person.
     *
     * @param bool $valor
     * @return string
     */
    protected static function yesno(bool $valor): string {
        return get_string($valor ? 'yes' : 'no');
    }

    /**
     * Index, light and the four dimensions of a result.
     *
     * @param \stdClass $r As index::compose().
     * @return array
     */
    protected static function index_cells(\stdClass $r): array {
        $celdas = [
            'index' => self::score($r->index),
            'light' => helper::str('light:' . helper::light($r->index)),
        ];
        foreach (index::DIMENSIONS as $d) {
            $celdas[$d] = self::score($r->$d);
        }
        return $celdas;
    }

    /**
     * Headers of the index and its dimensions.
     *
     * @return array
     */
    protected static function index_columns(): array {
        $columnas = [
            'index' => helper::str('panel:col_index'),
            'light' => helper::str('export:light'),
        ];
        foreach (index::DIMENSIONS as $d) {
            $columnas[$d] = helper::str('dimension:' . $d);
        }
        return $columnas;
    }

    /**
     * Headers of the panel export.
     *
     * @return array key => header
     */
    public static function panel_columns(): array {
        return [
            'fullname' => helper::str('panel:col_tutor'),
            'username' => helper::str('export:username'),
            'courses' => helper::str('panel:col_courses'),
            'learners' => helper::str('panel:col_learners'),
            'load' => helper::str('export:load'),
            'weekhours' => helper::str('export:weekhours'),
            'weekhourstext' => helper::str('panel:col_thisweek'),
            'weekmin' => helper::str('export:weekmin'),
            'weekmintext' => helper::str('export:weekmintext'),
            'weekmet' => helper::str('export:weekmet'),
            'totalhours' => helper::str('export:totalhours'),
            'totaltext' => helper::str('panel:col_total'),
            'weeksmet' => helper::str('panel:col_weeksmet'),
            'weekscount' => helper::str('export:weekscount'),
            'avgresponse' => helper::str('export:avgresponse'),
            'avgresponsetext' => helper::str('panel:col_response'),
            'open' => helper::str('panel:col_pending'),
            'overdue' => helper::str('panel:overdue'),
        ] + self::index_columns();
    }

    /**
     * Rows of the panel export, in the order of the panel: lowest index first.
     *
     * @param int $now
     * @param int $weekstart Week of the index.
     * @param int[]|null $categorias null for all.
     * @return array[]
     */
    public static function panel_rows(int $now, int $weekstart, ?array $categorias): array {
        $mapa = report::tutors($now, $categorias);
        $usuarios = report::users(array_keys($mapa));
        $filas = [];
        $todas = report::rows($mapa, $weekstart, $now);
        foreach ($mapa as $userid => $cursos) {
            $r = $todas[$userid];
            $u = $usuarios[$userid];
            $filas[] = [
                'fullname' => fullname($u),
                'username' => $u->username,
                'courses' => count($r->courses),
                'learners' => $r->learners,
                'load' => $r->load,
                'weekhours' => self::hours($r->week->seconds),
                'weekhourstext' => helper::hm($r->week->seconds),
                'weekmin' => self::hours($r->week->minseconds),
                'weekmintext' => helper::hm($r->week->minseconds),
                'weekmet' => self::yesno((bool)$r->week->met),
                'totalhours' => self::hours($r->total),
                'totaltext' => helper::hm($r->total),
                'weeksmet' => $r->weeksmet,
                'weekscount' => $r->weekscount,
                'avgresponse' => $r->answered ? self::hours($r->avgresponse) : '',
                'avgresponsetext' => $r->answered ? helper::hm($r->avgresponse) : '',
                'open' => $r->open,
                'overdue' => $r->overdue,
            ] + self::index_cells($r->index);
        }
        usort($filas, fn($a, $b) => [$a['index'] === '' ? -1 : $a['index'], $a['fullname']]
            <=> [$b['index'] === '' ? -1 : $b['index'], $b['fullname']]);
        return $filas;
    }

    /**
     * Headers of the history of a tutor.
     *
     * @return array key => header
     */
    public static function tutor_columns(): array {
        return [
            'week' => helper::str('panel:week'),
            'weekstart' => helper::str('export:weekstart'),
            'hours' => helper::str('export:hours'),
            'hourstext' => helper::str('export:hourstext'),
            'days' => helper::str('export:days'),
            'minhours' => helper::str('export:weekmin'),
            'mintext' => helper::str('export:weekmintext'),
            'mindays' => helper::str('export:mindays'),
            'met' => helper::str('export:met'),
        ] + self::index_columns();
    }

    /**
     * The closed weeks of a tutor, newest first, each with the index of that week.
     *
     * @param int $userid
     * @param int $now
     * @return array[]
     */
    public static function tutor_rows(int $userid, int $now): array {
        $filas = [];
        $semanas = array_reverse(report::closed_weeks($userid, hours::week_start($now), self::HISTORY));
        foreach ($semanas as $s) {
            $w = (int)$s->weekstart;
            $filas[] = [
                'week' => helper::week($w),
                'weekstart' => self::iso($w),
                'hours' => self::hours((int)$s->seconds),
                'hourstext' => helper::hm((int)$s->seconds),
                'days' => (int)$s->days,
                'minhours' => self::hours((int)$s->minseconds),
                'mintext' => helper::hm((int)$s->minseconds),
                'mindays' => (int)$s->mindays,
                'met' => self::yesno((bool)(int)$s->met),
            ] + self::index_cells(report::index_of($userid, 0, $w, $now));
        }
        return $filas;
    }
}
