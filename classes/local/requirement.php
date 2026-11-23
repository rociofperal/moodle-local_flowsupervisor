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
 * Dedication rules chosen in the set-up wizard, and what they ask of a tutor in a period.
 *
 * What a tutor must reach in a period is the sum of:
 *  - fixed hours per week (rule_fixed), from the site setting or the category or tutor exception;
 *  - for each course they tutor, a percentage of the course hours (rule_percent), spread evenly over
 *    the course dates, counting only the part of the period inside them;
 *  - for each course, minutes per learner and week (rule_perlearner).
 * Weekly values are scaled by the length of the period (a month asks for 30/7 weeks of them).
 * Frequency: a minimum of distinct days with a connection per week (scaled the same way) and an
 * optional maximum of working days in a row without entering a course with learners (maxgapdays).
 * A period is met when the counted time reaches the total, the days reach the minimum and no course
 * goes over the maximum gap. Each course also gets its own result: its time against what it asks.
 * Platform pages (course 0) count towards the total only if countplatform is on.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class requirement {
    /**
     * Defaults of every rule setting, applied on install and upgrade where a value is missing.
     *
     * @var array<string, string>
     */
    public const DEFAULTS = [
        'rule_fixed' => '1',
        'minhours' => '5',
        'rule_percent' => '0',
        'percent' => '15',
        'rule_perlearner' => '0',
        'learnerminutes' => '3',
        'period' => 'week',
        'mindays' => '3',
        'maxgapdays' => '0',
        'countplatform' => '1',
    ];

    /**
     * Templates of the wizard, decided by FormaFlow on 23 November 2026. Each one fills every rule
     * setting, so loading it never mixes with earlier answers.
     *  - certificados: 30 minutes per learner and week. Royal Decree 34/2008, article 13, set a minimum
     *    dedication of the tutor of 10 hours a week for every 20 learners in e-learning; it was repealed
     *    by Royal Decree 659/2023, but the same criterion remains in regional rules and calls (for
     *    example Extremadura, Decree 184/2025). Each centre checks its own region.
     *  - fundae: FUNDAE sets no minimum connection time for tutors; FormaFlow recommends a connection
     *    on at least 2 days a week and 25 % of the course hours.
     *  - privada: no rule applies; FormaFlow recommends 2 hours a week on at least 1 day.
     *
     * @var array<string, array<string, string>>
     */
    public const PRESETS = [
        'certificados' => [
            'rule_fixed' => '0', 'minhours' => '0', 'rule_percent' => '0', 'percent' => '0',
            'rule_perlearner' => '1', 'learnerminutes' => '30', 'period' => 'week', 'mindays' => '0',
            'maxgapdays' => '0', 'countplatform' => '1',
        ],
        'fundae' => [
            'rule_fixed' => '0', 'minhours' => '0', 'rule_percent' => '1', 'percent' => '25',
            'rule_perlearner' => '0', 'learnerminutes' => '0', 'period' => 'week', 'mindays' => '2',
            'maxgapdays' => '0', 'countplatform' => '1',
        ],
        'privada' => [
            'rule_fixed' => '1', 'minhours' => '2', 'rule_percent' => '0', 'percent' => '0',
            'rule_perlearner' => '0', 'learnerminutes' => '0', 'period' => 'week', 'mindays' => '1',
            'maxgapdays' => '0', 'countplatform' => '1',
        ],
    ];

    /**
     * Sets the defaults of the rules that have no value yet.
     *
     * @return void
     */
    public static function apply_defaults(): void {
        foreach (self::DEFAULTS as $clave => $valor) {
            if (get_config('local_flowsupervisor', $clave) === false) {
                set_config($clave, $valor, 'local_flowsupervisor');
            }
        }
    }

    /**
     * A rule setting.
     *
     * @param string $clave
     * @return string
     */
    private static function cfg(string $clave): string {
        $valor = get_config('local_flowsupervisor', $clave);
        return $valor === false ? self::DEFAULTS[$clave] : (string)$valor;
    }

    /**
     * Start and end (exclusive) of the control period that contains a time.
     *
     * @param int $t
     * @return array{0:int,1:int}
     */
    public static function period_bounds(int $t): array {
        if (self::cfg('period') === 'month') {
            $d = new \DateTime('@' . $t);
            $d->setTimezone(\core_date::get_server_timezone_object());
            $d->setDate((int)$d->format('Y'), (int)$d->format('n'), 1)->setTime(0, 0, 0);
            $inicio = $d->getTimestamp();
            return [$inicio, $d->modify('+1 month')->setTime(0, 0, 0)->getTimestamp()];
        }
        $inicio = hours::week_start($t);
        return [$inicio, hours::week_end($inicio)];
    }

    /**
     * The period before the one that starts at a given time.
     *
     * @param int $periodstart
     * @return int Start of the previous period.
     */
    public static function previous_period(int $periodstart): int {
        return self::period_bounds($periodstart - 1)[0];
    }

    /**
     * Length of an interval in weeks, by local days (correct across daylight saving changes).
     *
     * @param int $desde
     * @param int $hasta
     * @return float
     */
    private static function weeks(int $desde, int $hasta): float {
        return round(($hasta - $desde) / DAYSECS) / 7;
    }

    /**
     * Courses a person tutors whose dates overlap an interval.
     *
     * @param int $tutorid
     * @param int $desde
     * @param int $hasta
     * @return array<int, \stdClass>
     */
    private static function courses_between(int $tutorid, int $desde, int $hasta): array {
        global $DB;
        $sql = "SELECT id, fullname, shortname, category, groupmode, startdate, enddate
                  FROM {course}
                 WHERE id <> :site AND visible = 1 AND startdate < :hasta AND (enddate = 0 OR enddate > :desde)";
        $cursos = [];
        foreach ($DB->get_records_sql($sql, ['site' => SITEID, 'hasta' => $hasta, 'desde' => $desde]) as $c) {
            if (isset(tutor_map::course_tutors((int)$c->id)[$tutorid])) {
                $cursos[(int)$c->id] = $c;
            }
        }
        return $cursos;
    }

    /**
     * What a tutor must reach in a period.
     *
     * @param int $userid
     * @param int $desde Period start.
     * @param int $hasta Period end (exclusive).
     * @return \stdClass minseconds, mindays, fixedseconds, maxgapdays, courses (courseid => required, evaluable, hours)
     */
    public static function for_period(int $userid, int $desde, int $hasta): \stdClass {
        $semanas = self::weeks($desde, $hasta);
        $minimo = hours::minimum_for($userid, $hasta - 1);
        $fijo = self::cfg('rule_fixed') === '1' ? (int)round($minimo->minseconds * $semanas) : 0;
        $porcentaje = self::cfg('rule_percent') === '1' ? (float)self::cfg('percent') : 0.0;
        $minutosalumno = self::cfg('rule_perlearner') === '1' ? (float)self::cfg('learnerminutes') : 0.0;

        $cursos = [];
        $total = $fijo;
        foreach (self::courses_between($userid, $desde, $hasta) as $id => $c) {
            $requerido = 0.0;
            $evaluable = true;
            $horas = course_hours::get($id);
            if ($porcentaje > 0) {
                if ($horas === null || (int)$c->enddate <= (int)$c->startdate) {
                    $evaluable = false;
                } else {
                    $solape = min($hasta, (int)$c->enddate) - max($desde, (int)$c->startdate);
                    $requerido += $horas * HOURSECS * $porcentaje / 100 * max(0, $solape) / ((int)$c->enddate - (int)$c->startdate);
                }
            }
            if ($minutosalumno > 0) {
                $alumnos = count(tutor_map::learners($userid, $id));
                $requerido += $minutosalumno * MINSECS * $alumnos * $semanas;
            }
            $requerido = (int)round($requerido);
            $cursos[$id] = (object)['required' => $requerido, 'evaluable' => $evaluable, 'hours' => $horas];
            $total += $requerido;
        }

        return (object)[
            'minseconds' => $total,
            'mindays' => (int)round($minimo->mindays * $semanas),
            'fixedseconds' => $fijo,
            'maxgapdays' => (int)self::cfg('maxgapdays'),
            'countplatform' => self::cfg('countplatform') === '1',
            'courses' => $cursos,
        ];
    }

    /**
     * Longest run of working days (Monday to Friday) without entering a course, inside the period,
     * the course dates and the past.
     *
     * @param int $userid
     * @param int $courseid
     * @param int $desde
     * @param int $hasta
     * @param int|null $now Days after now are not counted.
     * @return int
     */
    public static function longest_gap(int $userid, int $courseid, int $desde, int $hasta, ?int $now = null): int {
        global $DB;
        $curso = $DB->get_record('course', ['id' => $courseid], 'id, startdate, enddate', MUST_EXIST);
        $inicio = max($desde, hours::day_start((int)$curso->startdate));
        $fin = $hasta;
        if ((int)$curso->enddate > 0) {
            $fin = min($fin, (int)$curso->enddate);
        }
        if ($now !== null) {
            $fin = min($fin, $now);
        }
        $presentes = array_flip(array_map('intval', $DB->get_fieldset_select(
            'local_flowsupervisor_day',
            'day',
            'userid = ? AND courseid = ? AND daystart >= ? AND daystart < ? AND (seconds > 0 OR sessions > 0)',
            [$userid, $courseid, hours::day_start($inicio), $fin]
        )));
        $racha = 0;
        $maxima = 0;
        $d = new \DateTime('@' . hours::day_start($inicio));
        $d->setTimezone(\core_date::get_server_timezone_object());
        while ($d->getTimestamp() < $fin) {
            if ((int)$d->format('N') <= 5) {
                if (isset($presentes[(int)$d->format('Ymd')])) {
                    $racha = 0;
                } else {
                    $racha++;
                    $maxima = max($maxima, $racha);
                }
            }
            $d->modify('+1 day')->setTime(0, 0, 0);
        }
        return $maxima;
    }

    /**
     * Running courses with tutors that cannot be evaluated by percentage because the course hours
     * are empty or the course has no end date. Empty when the percentage rule is off.
     *
     * @param int $now
     * @return array<int, \stdClass> id => course, with reason (nohours or noenddate)
     */
    public static function courses_without_hours(int $now): array {
        if (self::cfg('rule_percent') !== '1') {
            return [];
        }
        $cursos = [];
        foreach (tutor_map::running_courses($now) as $id => $c) {
            if (!tutor_map::course_tutors($id)) {
                continue;
            }
            if (course_hours::get($id) === null) {
                $c->reason = 'nohours';
                $cursos[$id] = $c;
            } else if ((int)$c->enddate <= (int)$c->startdate) {
                $c->reason = 'noenddate';
                $cursos[$id] = $c;
            }
        }
        return $cursos;
    }
}
