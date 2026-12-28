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
 * Data of the screens (phase 6): the panel of tutors, the record of a tutor and the view of a course.
 * Only figures and ids here; words, formats and links are the job of the output classes.
 *
 * Which week: the panel and the record show one week, the last finished one by default, because
 * that is the one with a complete picture (and a saved snapshot of the index). The current week is
 * shown apart, as progress. Pending items are always as of now.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report {
    /** @var int Weeks of history on the panel and the record. */
    public const WEEKS = 10;

    /** @var int Weeks of the heat map of connections. */
    public const HEATWEEKS = 13;

    /**
     * Monday 00:00 of the last finished week.
     *
     * @param int $now
     * @return int
     */
    public static function last_week(int $now): int {
        return hours::week_start(hours::week_start($now) - 1);
    }

    /**
     * Categories whose tutors a person may see: null for all of them.
     *
     * @param int $userid
     * @return int[]|null
     */
    public static function allowed_categories(int $userid): ?array {
        global $DB;
        if (has_capability('local/flowsupervisor:viewall', \context_system::instance(), $userid)) {
            return null;
        }
        $ids = [];
        foreach ($DB->get_fieldset_select('course_categories', 'id', '1 = 1') as $id) {
            if (has_capability('local/flowsupervisor:viewcategory', \context_coursecat::instance((int)$id), $userid)) {
                $ids[] = (int)$id;
            }
        }
        return $ids;
    }

    /**
     * Whether a person may see the record of a tutor.
     *
     * @param int $viewerid
     * @param int $tutorid
     * @param int $now
     * @return bool
     */
    public static function can_view_tutor(int $viewerid, int $tutorid, int $now): bool {
        $categorias = self::allowed_categories($viewerid);
        if ($categorias === null) {
            return true;
        }
        foreach (tutor_map::tutor_courses($tutorid, $now) as $curso) {
            if (in_array((int)$curso->category, $categorias, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Stops whoever may not download the figures of a tutor: those who may see their record, and
     * the tutor themself when "My activity" is on.
     *
     * @param int $viewerid
     * @param int $tutorid
     * @param int $now
     * @return void
     */
    public static function require_view_tutor(int $viewerid, int $tutorid, int $now): void {
        if (self::can_view_tutor($viewerid, $tutorid, $now)) {
            return;
        }
        $sistema = \context_system::instance();
        if ($tutorid === $viewerid && get_config('local_flowsupervisor', 'ownactivity')) {
            require_capability('local/flowsupervisor:viewown', $sistema, $viewerid);
            return;
        }
        require_capability('local/flowsupervisor:viewall', $sistema, $viewerid);
    }

    /**
     * Tutors of the running courses, limited to some categories.
     *
     * @param int $now
     * @param int[]|null $categorias null for all.
     * @return array<int, int[]> userid => course ids
     */
    public static function tutors(int $now, ?array $categorias): array {
        $cursos = tutor_map::running_courses($now);
        $mapa = [];
        foreach (tutor_map::all_tutors($now) as $userid => $ids) {
            $ids = array_values(array_filter($ids, fn($id) => $categorias === null
                || in_array((int)$cursos[$id]->category, $categorias, true)));
            if ($ids) {
                $mapa[(int)$userid] = $ids;
            }
        }
        return $mapa;
    }

    /**
     * Names of some people, for the screens and the exports.
     *
     * @param int[] $ids
     * @return \stdClass[] id => user with id, username, email and the name fields.
     */
    public static function users(array $ids): array {
        global $DB;
        if (!$ids) {
            return [];
        }
        return $DB->get_records_list('user', 'id', array_values($ids), '', 'id, username, email, '
            . implode(', ', \core_user\fields::get_name_fields()));
    }

    /**
     * Index of a tutor (all courses, or one) in a week: the saved snapshot when there is one, the live
     * calculation otherwise.
     *
     * @param int $userid
     * @param int $courseid
     * @param int $weekstart
     * @param int $now
     * @return \stdClass As index::compose(), plus snapshot (bool).
     */
    public static function index_of(int $userid, int $courseid, int $weekstart, int $now): \stdClass {
        global $DB;
        $fila = $DB->get_record('local_flowsupervisor_index', ['userid' => $userid, 'weekstart' => $weekstart,
            'courseid' => $courseid]);
        $r = $fila ? index::from_record($fila) : index::compute($userid, $courseid, $weekstart, hours::week_end($weekstart), $now);
        $r->snapshot = (bool)$fila;
        return $r;
    }

    /**
     * The closed weeks of a tutor, oldest first.
     *
     * @param int $userid
     * @param int $hasta Weeks starting before this time.
     * @param int $cuantas
     * @return \stdClass[] weekstart, seconds, days, minseconds, mindays, met
     */
    public static function closed_weeks(int $userid, int $hasta, int $cuantas = self::WEEKS): array {
        global $DB;
        $filas = $DB->get_records_select(
            'local_flowsupervisor_week',
            'userid = ? AND weekstart < ?',
            [$userid, $hasta],
            'weekstart DESC',
            'id, weekstart, seconds, days, minseconds, mindays, met',
            0,
            $cuantas
        );
        return array_reverse(array_values($filas));
    }

    /**
     * Open items a tutor has to answer or grade, oldest first.
     *
     * @param int $userid
     * @param int $now
     * @param int $courseid 0 for all their courses.
     * @return \stdClass[] The pending rows, with elapsed (business seconds for answers, calendar
     *     seconds for grading) and overdue.
     */
    public static function open_items(int $userid, int $now, int $courseid = 0): array {
        global $DB;
        $sql = "SELECT * FROM {local_flowsupervisor_pending} WHERE timeclosed = 0 AND tutorid IN (0, :t)";
        $params = ['t' => $userid];
        if ($courseid) {
            $sql .= ' AND courseid = :c';
            $params['c'] = $courseid;
        }
        $items = [];
        foreach ($DB->get_records_sql($sql . ' ORDER BY timeopened, id', $params) as $fila) {
            if ((int)$fila->tutorid === 0 && !pending::answers_for($userid, (int)$fila->courseid, (int)$fila->learnerid)) {
                continue;
            }
            $fila->elapsed = pending::elapsed($fila->type, (int)$fila->timeopened, $now);
            $fila->overdue = (int)$fila->deadline < $now;
            $items[] = $fila;
        }
        return $items;
    }

    /**
     * Open items of a course, oldest first.
     *
     * @param int $courseid
     * @param int $now
     * @return \stdClass[]
     */
    public static function course_items(int $courseid, int $now): array {
        global $DB;
        $items = [];
        $filas = $DB->get_records('local_flowsupervisor_pending', ['courseid' => $courseid, 'timeclosed' => 0], 'timeopened, id');
        foreach ($filas as $fila) {
            $fila->elapsed = pending::elapsed($fila->type, (int)$fila->timeopened, $now);
            $fila->overdue = (int)$fila->deadline < $now;
            $items[] = $fila;
        }
        return $items;
    }

    /**
     * Whether someone is also an active learner in a running course.
     *
     * @param int $userid
     * @param int $now
     * @return bool
     */
    public static function also_learner(int $userid, int $now): bool {
        global $DB;
        $roles = tutor_map::learner_role_ids();
        if (!$roles) {
            return false;
        }
        [$in, $params] = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED, 'r');
        $sql = "SELECT 1
                  FROM {role_assignments} ra
                  JOIN {context} x ON x.id = ra.contextid AND x.contextlevel = :nivel
                  JOIN {course} c ON c.id = x.instanceid
                 WHERE ra.userid = :u AND ra.roleid $in AND c.visible = 1
                   AND c.startdate <= :a1 AND (c.enddate = 0 OR c.enddate >= :a2)";
        return $DB->record_exists_sql($sql, $params + ['nivel' => CONTEXT_COURSE, 'u' => $userid, 'a1' => $now, 'a2' => $now]);
    }

    /**
     * One row of the panel.
     *
     * @param int $userid
     * @param int[] $cursos Course ids shown.
     * @param int $weekstart The week of the index.
     * @param int $now
     * @return \stdClass
     */
    public static function tutor_row(int $userid, array $cursos, int $weekstart, int $now): \stdClass {
        global $DB;
        $alumnos = 0;
        $inicio = $now;
        $todos = tutor_map::running_courses($now);
        foreach ($cursos as $id) {
            $alumnos += count(tutor_map::learners($userid, $id));
            $inicio = min($inicio, (int)$todos[$id]->startdate);
        }
        $p = self::$pre;
        $semanas = $p && array_key_exists($userid, $p->closed) ? $p->closed[$userid]
            : self::closed_weeks($userid, hours::week_start($now));
        $desde = hours::week_start($now) - self::WEEKS * WEEKSECS;
        $resumen = $p ? pending::summarise($p->period[$userid] ?? [], $userid, $now)
            : pending::summary($userid, $desde, $now + 1, $now);
        $abiertos = $p ? self::filter_open($p->open, $userid, $now) : self::open_items($userid, $now);
        $vencidos = array_filter($abiertos, fn($i) => $i->overdue);
        $elegida = $p ? ($p->selweek[$userid] ?? false)
            : $DB->get_record('local_flowsupervisor_week', ['userid' => $userid, 'weekstart' => $weekstart]);
        $total = 0;
        if ($p) {
            $desdedia = hours::day_start($inicio);
            foreach ($p->totals[$userid] ?? [] as $dia => $segundos) {
                if ($dia >= $desdedia) {
                    $total += $segundos;
                }
            }
        } else {
            $total = hours::total_seconds($userid, $inicio);
        }
        return (object)[
            'userid' => $userid,
            'courses' => $cursos,
            'learners' => $alumnos,
            'load' => tutor_map::load($userid, $now),
            'overratio' => tutor_map::over_ratio($userid, $now),
            'alsolearner' => $p ? isset($p->learners[$userid]) : self::also_learner($userid, $now),
            'week' => hours::week_progress($userid, $now, $p ? ($p->span[$userid] ?? [0, 0, 0]) : null),
            'total' => $total,
            'weeksmet' => count(array_filter($semanas, fn($s) => (int)$s->met)),
            'weekscount' => count($semanas),
            'avgresponse' => $resumen->response->avgseconds,
            'answered' => $resumen->response->closed,
            'open' => count($abiertos),
            'overdue' => count($vencidos),
            'overdueresponse' => count(array_filter($vencidos, fn($i) => pending::is_response($i->type))),
            'overduegrading' => count(array_filter($vencidos, fn($i) => !pending::is_response($i->type))),
            'selweek' => $elegida ?: null,
            'index' => $p && isset($p->index[$userid]) ? $p->index[$userid] : self::index_of($userid, 0, $weekstart, $now),
        ];
    }

    /** @var \stdClass|null Data of many tutors read at once by rows(); null otherwise. */
    private static $pre = null;

    /**
     * The rows of the panel for many tutors: the same figures as tutor_row(), with the data of all of
     * them read in a few queries instead of a dozen per tutor (the panel must open in under 2 seconds
     * with 500 tutors).
     *
     * @param array $mapa userid => course ids shown.
     * @param int $weekstart
     * @param int $now
     * @return \stdClass[] userid => row
     */
    public static function rows(array $mapa, int $weekstart, int $now): array {
        $propio = !tutor_map::memoising();
        if ($propio) {
            tutor_map::memoise(true);
        }
        try {
            self::$pre = self::prefetch($mapa, $weekstart, $now);
            $filas = [];
            foreach ($mapa as $userid => $cursos) {
                $filas[(int)$userid] = self::tutor_row((int)$userid, $cursos, $weekstart, $now);
            }
            return $filas;
        } finally {
            self::$pre = null;
            if ($propio) {
                tutor_map::memoise(false);
            }
        }
    }

    /**
     * Reads the data of many tutors at once.
     *
     * @param array $mapa userid => course ids shown.
     * @param int $weekstart
     * @param int $now
     * @return \stdClass closed, selweek, period, open, totals, learners, span, index
     */
    private static function prefetch(array $mapa, int $weekstart, int $now): \stdClass {
        global $DB;
        $p = (object)['closed' => [], 'selweek' => [], 'period' => [], 'open' => [], 'totals' => [], 'learners' => [],
            'span' => [], 'index' => []];
        $ids = array_map('intval', array_keys($mapa));
        if (!$ids) {
            return $p;
        }
        [$in, $pin] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'u');
        $actual = hours::week_start($now);

        // Closed weeks: the last WEEKS of each tutor within half a year; tutors with gaps are asked
        // one by one by tutor_row(), so the result is the same as closed_weeks().
        $donde = "userid $in AND weekstart < :act AND weekstart >= :desde";
        $campos = 'id, userid, weekstart, seconds, days, minseconds, mindays, met';
        $params = $pin + ['act' => $actual, 'desde' => $actual - 26 * WEEKSECS];
        $filas = $DB->get_records_select('local_flowsupervisor_week', $donde, $params, 'userid, weekstart DESC', $campos);
        $porusuario = [];
        foreach ($filas as $f) {
            $porusuario[(int)$f->userid][] = $f;
        }
        foreach ($porusuario as $u => $lista) {
            if (count($lista) >= self::WEEKS) {
                $p->closed[$u] = array_reverse(array_slice($lista, 0, self::WEEKS));
            }
        }
        foreach ($ids as $u) {
            if (!isset($porusuario[$u])) {
                $p->closed[$u] = [];
                if ($DB->record_exists_select('local_flowsupervisor_week', 'userid = ? AND weekstart < ?', [$u, $actual])) {
                    unset($p->closed[$u]);
                }
            }
        }
        $elegidas = $DB->get_records_select('local_flowsupervisor_week', "userid $in AND weekstart = :ws", $pin + ['ws' => $weekstart]);
        foreach ($elegidas as $f) {
            $p->selweek[(int)$f->userid] = $f;
        }

        // Pending items: those of the last WEEKS for the summary, and every open one.
        [$inv, $pv] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'v');
        $sql = "SELECT * FROM {local_flowsupervisor_pending}
                 WHERE timeopened >= :desde AND timeopened < :hasta
                   AND (closedby $in OR (timeclosed = 0 AND (tutorid = 0 OR tutorid $inv)))";
        foreach ($DB->get_records_sql($sql, $pin + $pv + ['desde' => $actual - self::WEEKS * WEEKSECS, 'hasta' => $now + 1]) as $f) {
            // The same rows pending::summary() reads for each tutor: closed by them, or still open and theirs.
            if ((int)$f->timeclosed > 0) {
                $p->period[(int)$f->closedby][(int)$f->id] = $f;
            } else if ((int)$f->tutorid === 0) {
                foreach ($ids as $u) {
                    $p->period[$u][(int)$f->id] = $f;
                }
            } else {
                $p->period[(int)$f->tutorid][(int)$f->id] = $f;
            }
        }
        $sql = "SELECT * FROM {local_flowsupervisor_pending} WHERE timeclosed = 0 AND (tutorid = 0 OR tutorid $in)
              ORDER BY timeopened, id";
        foreach ($DB->get_records_sql($sql, $pin) as $f) {
            $f->elapsed = pending::elapsed($f->type, (int)$f->timeopened, $now);
            $f->overdue = (int)$f->deadline < $now;
            $p->open[] = $f;
        }

        // Connection per day since the earliest start of their courses, and in the running period.
        $cursos = tutor_map::running_courses($now);
        $inicio = $now;
        foreach ($mapa as $lista) {
            foreach ($lista as $id) {
                $inicio = min($inicio, (int)$cursos[$id]->startdate);
            }
        }
        [$pdesde, $phasta] = requirement::period_bounds($now);
        $sql = "SELECT id, userid, day, daystart, courseid, seconds, sessions
                  FROM {local_flowsupervisor_day}
                 WHERE userid $in AND daystart >= :desde";
        $rs = $DB->get_recordset_sql($sql, $pin + ['desde' => min(hours::day_start($inicio), $pdesde)]);
        $diasperiodo = [];
        foreach ($rs as $f) {
            $u = (int)$f->userid;
            $p->totals[$u][(int)$f->daystart] = ($p->totals[$u][(int)$f->daystart] ?? 0) + (int)$f->seconds;
            if ((int)$f->daystart >= $pdesde && (int)$f->daystart < $phasta) {
                $p->span[$u] = $p->span[$u] ?? [0, 0, 0];
                $p->span[$u][0] += (int)$f->seconds;
                if ((int)$f->courseid !== 0) {
                    $p->span[$u][1] += (int)$f->seconds;
                }
                if ((int)$f->seconds > 0 || (int)$f->sessions > 0) {
                    $diasperiodo[$u][(int)$f->day] = true;
                }
            }
        }
        $rs->close();
        foreach ($diasperiodo as $u => $dias) {
            $p->span[$u][2] = count($dias);
        }

        // Who is also a learner, and the saved index of the week.
        $roles = tutor_map::learner_role_ids();
        if ($roles) {
            [$inr, $pr] = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED, 'r');
            $sql = "SELECT DISTINCT ra.userid
                      FROM {role_assignments} ra
                      JOIN {context} x ON x.id = ra.contextid AND x.contextlevel = :nivel
                      JOIN {course} c ON c.id = x.instanceid
                     WHERE ra.userid $in AND ra.roleid $inr AND c.visible = 1
                       AND c.startdate <= :a1 AND (c.enddate = 0 OR c.enddate >= :a2)";
            foreach ($DB->get_fieldset_sql($sql, $pin + $pr + ['nivel' => CONTEXT_COURSE, 'a1' => $now, 'a2' => $now]) as $u) {
                $p->learners[(int)$u] = true;
            }
        }
        $donde = "userid $in AND weekstart = :ws AND courseid = 0";
        foreach ($DB->get_records_select('local_flowsupervisor_index', $donde, $pin + ['ws' => $weekstart]) as $f) {
            $r = index::from_record($f);
            $r->snapshot = true;
            $p->index[(int)$f->userid] = $r;
        }
        return $p;
    }

    /**
     * Open items a tutor answers for, from a list read beforehand, oldest first.
     *
     * @param \stdClass[] $abiertos Open pending rows with elapsed and overdue.
     * @param int $userid
     * @param int $now
     * @return \stdClass[]
     */
    private static function filter_open(array $abiertos, int $userid, int $now): array {
        $items = [];
        foreach ($abiertos as $f) {
            $suyo = (int)$f->tutorid === $userid;
            $compartido = (int)$f->tutorid === 0 && pending::answers_for($userid, (int)$f->courseid, (int)$f->learnerid);
            if ($suyo || $compartido) {
                $items[] = clone $f;
            }
        }
        return $items;
    }

    /**
     * Seconds per local day of a tutor, for the heat map: from the Monday HEATWEEKS weeks ago up to
     * today.
     *
     * @param int $userid
     * @param int $now
     * @return array<int, int> YYYYMMDD => seconds
     */
    public static function days(int $userid, int $now): array {
        global $DB;
        $desde = hours::week_start($now) - (self::HEATWEEKS - 1) * WEEKSECS;
        $sql = 'SELECT day, SUM(seconds) AS seconds
                  FROM {local_flowsupervisor_day}
                 WHERE userid = ? AND daystart >= ?
              GROUP BY day';
        $dias = [];
        foreach ($DB->get_records_sql($sql, [$userid, $desde]) as $fila) {
            $dias[(int)$fila->day] = (int)$fila->seconds;
        }
        return $dias;
    }

    /**
     * The last sessions of a tutor, newest first.
     *
     * @param int $userid
     * @param int $cuantas
     * @return \stdClass[]
     */
    public static function sessions(int $userid, int $cuantas = 12): array {
        global $DB;
        return array_values($DB->get_records(
            'local_flowsupervisor_session',
            ['userid' => $userid],
            'timestart DESC',
            'id, timestart, timeend, seconds, ip, source',
            0,
            $cuantas
        ));
    }

    /**
     * Signs of a shared account in the last weeks, newest first.
     *
     * @param int $userid
     * @param int $now
     * @return \stdClass[]
     */
    public static function flags(int $userid, int $now): array {
        global $DB;
        return array_values($DB->get_records_select(
            'local_flowsupervisor_flag',
            'userid = ? AND timecreated >= ?',
            [$userid, $now - self::WEEKS * WEEKSECS],
            'timecreated DESC',
            '*',
            0,
            10
        ));
    }

    /**
     * Monday the general summary starts on: the last WEEKS finished weeks.
     *
     * @param int $now
     * @return int
     */
    public static function overview_start(int $now): int {
        $w = self::last_week($now);
        for ($i = 1; $i < self::WEEKS; $i++) {
            $w = hours::week_start($w - 1);
        }
        return $w;
    }

    /**
     * Average of the saved weekly indexes of each tutor in the last WEEKS finished weeks. A week without
     * anything to value in a part does not count in the average of that part.
     *
     * @param int[] $userids
     * @param int $now
     * @return \stdClass[] userid => index, weeks and one average per dimension (null without data)
     */
    public static function overview(array $userids, int $now): array {
        global $DB;
        $vacio = ['index' => null, 'weeks' => 0] + array_fill_keys(index::DIMENSIONS, null);
        $medias = [];
        foreach ($userids as $id) {
            $medias[(int)$id] = (object)$vacio;
        }
        if (!$medias) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($medias), SQL_PARAMS_NAMED);
        $filas = $DB->get_records_select(
            'local_flowsupervisor_index',
            "userid $in AND courseid = 0 AND weekstart >= :desde AND weekstart < :hasta",
            $params + ['desde' => self::overview_start($now), 'hasta' => hours::week_start($now)]
        );
        $valores = [];
        foreach ($filas as $fila) {
            $r = index::from_record($fila);
            foreach (array_merge(['index'], index::DIMENSIONS) as $campo) {
                if ($r->$campo !== null) {
                    $valores[$fila->userid][$campo][] = $r->$campo;
                }
            }
        }
        foreach ($valores as $userid => $campos) {
            foreach ($campos as $campo => $lista) {
                $medias[$userid]->$campo = array_sum($lista) / count($lista);
            }
            $medias[$userid]->weeks = count($campos['index'] ?? []);
        }
        return $medias;
    }
}
