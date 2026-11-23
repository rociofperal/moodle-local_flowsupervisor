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
 * Connection hours of tutors (phase 3): sessions, days, weeks and the weekly minimum.
 *
 * A beat is a sign that the tutor has the platform open and in use: from the browser heartbeat or,
 * in log mode, from a Moodle log event. Rules, applied in this order to each beat:
 *  - A beat older than the last one of the open session is ignored (never negative time).
 *  - A gap longer than the inactivity cut-off closes the session; the gap is not counted.
 *  - A different address opens a new session; if the change came within two beats, it is flagged
 *    as a possible shared account.
 *  - Otherwise the gap is counted, but never more than two beats: a tab left open without use does
 *    not add time even if it sends a late beat.
 * Time goes to the course of the beat (0 for platform pages) and is split at local midnight. Days
 * and weeks are those of the site timezone; a week runs from Monday 00:00 to Sunday 23:59:59.
 * Sessions, days and weeks are written from the same deltas, so they always match to the second.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hours {
    /**
     * A DateTime at a timestamp in the site timezone.
     *
     * @param int $t
     * @return \DateTime
     */
    private static function local(int $t): \DateTime {
        $d = new \DateTime('@' . $t);
        $d->setTimezone(\core_date::get_server_timezone_object());
        return $d;
    }

    /**
     * Local day as an integer, YYYYMMDD.
     *
     * @param int $t
     * @return int
     */
    public static function day_key(int $t): int {
        return (int)self::local($t)->format('Ymd');
    }

    /**
     * Local midnight of the day of a timestamp.
     *
     * @param int $t
     * @return int
     */
    public static function day_start(int $t): int {
        return self::local($t)->setTime(0, 0, 0)->getTimestamp();
    }

    /**
     * Local Monday 00:00 of the week of a timestamp.
     *
     * @param int $t
     * @return int
     */
    public static function week_start(int $t): int {
        $d = self::local($t)->setTime(0, 0, 0);
        $d->modify('-' . ((int)$d->format('N') - 1) . ' days');
        return $d->setTime(0, 0, 0)->getTimestamp();
    }

    /**
     * First second of the next week (correct across daylight saving changes).
     *
     * @param int $weekstart
     * @return int
     */
    public static function week_end(int $weekstart): int {
        return self::local($weekstart)->modify('+7 days')->setTime(0, 0, 0)->getTimestamp();
    }

    /**
     * Splits an interval at local midnights.
     *
     * @param int $desde
     * @param int $hasta
     * @return array<int, array{0:int,1:int,2:int}> [daykey, daystart, seconds]
     */
    public static function split_days(int $desde, int $hasta): array {
        $tramos = [];
        while ($desde < $hasta) {
            $inicio = self::day_start($desde);
            $siguiente = self::local($inicio)->modify('+1 day')->setTime(0, 0, 0)->getTimestamp();
            $fin = min($hasta, $siguiente);
            $tramos[] = [self::day_key($desde), $inicio, $fin - $desde];
            $desde = $fin;
        }
        return $tramos;
    }

    /**
     * Heartbeat interval and inactivity cut-off, in seconds.
     *
     * @return array{0:int,1:int}
     */
    private static function timing(): array {
        $latido = (int)get_config('local_flowsupervisor', 'heartbeat') ?: 60;
        $corte = ((int)get_config('local_flowsupervisor', 'inactivity') ?: 15) * MINSECS;
        return [max(10, $latido), max(MINSECS, $corte)];
    }

    /**
     * Records a beat.
     *
     * @param int $userid
     * @param int $courseid 0 for platform pages.
     * @param string $ip
     * @param int $now
     * @param string $source heartbeat or log
     * @return bool Whether the beat was recorded.
     */
    public static function beat(int $userid, int $courseid, string $ip, int $now, string $source = 'heartbeat'): bool {
        global $DB;
        [$latido, $corte] = self::timing();
        $abiertas = $DB->get_records(
            'local_flowsupervisor_session',
            ['userid' => $userid, 'closed' => 0],
            'timeend DESC',
            '*',
            0,
            1
        );
        $abierta = $abiertas ? reset($abiertas) : null;

        if ($abierta) {
            $hueco = $now - (int)$abierta->timeend;
            if ($hueco < 0) {
                return false;
            }
            if ($hueco > $corte) {
                $DB->set_field('local_flowsupervisor_session', 'closed', 1, ['id' => $abierta->id]);
            } else if ($abierta->ip !== $ip) {
                if ($hueco <= 2 * $latido) {
                    $DB->insert_record('local_flowsupervisor_flag', (object)[
                        'userid' => $userid, 'timecreated' => $now, 'ip1' => $abierta->ip, 'ip2' => $ip,
                    ]);
                }
                $DB->set_field('local_flowsupervisor_session', 'closed', 1, ['id' => $abierta->id]);
            } else {
                $delta = min($hueco, 2 * $latido);
                $abierta->timeend = $now;
                $abierta->seconds = (int)$abierta->seconds + $delta;
                $DB->update_record('local_flowsupervisor_session', $abierta);
                foreach (self::split_days($now - $delta, $now) as [$dia, $inicio, $segundos]) {
                    self::add_day($userid, $courseid, $dia, $inicio, $segundos, 0);
                }
                return true;
            }
        }

        $DB->insert_record('local_flowsupervisor_session', (object)[
            'userid' => $userid, 'timestart' => $now, 'timeend' => $now, 'seconds' => 0,
            'ip' => \core_text::substr($ip, 0, 45), 'source' => $source, 'closed' => 0,
        ]);
        self::add_day($userid, $courseid, self::day_key($now), self::day_start($now), 0, 1);
        return true;
    }

    /**
     * Adds seconds and started sessions to the day row of a course.
     *
     * @param int $userid
     * @param int $courseid
     * @param int $dia
     * @param int $inicio
     * @param int $segundos
     * @param int $sesiones
     * @return void
     */
    private static function add_day(int $userid, int $courseid, int $dia, int $inicio, int $segundos, int $sesiones): void {
        global $DB;
        $clave = ['userid' => $userid, 'courseid' => $courseid, 'day' => $dia];
        $fila = $DB->get_record('local_flowsupervisor_day', $clave);
        if (!$fila) {
            try {
                $DB->insert_record('local_flowsupervisor_day', (object)($clave + [
                    'daystart' => $inicio, 'seconds' => $segundos, 'sessions' => $sesiones,
                ]));
                return;
            } catch (\dml_write_exception $e) {
                // Another request inserted the same row in between: add to it below.
                $fila = $DB->get_record('local_flowsupervisor_day', $clave, '*', MUST_EXIST);
            }
        }
        $fila->seconds = (int)$fila->seconds + $segundos;
        $fila->sessions = (int)$fila->sessions + $sesiones;
        $DB->update_record('local_flowsupervisor_day', $fila);
    }

    /**
     * Closes the sessions with no beat for longer than the inactivity cut-off.
     *
     * @param int $now
     * @return void
     */
    public static function close_idle_sessions(int $now): void {
        global $DB;
        [, $corte] = self::timing();
        $DB->set_field_select('local_flowsupervisor_session', 'closed', 1, 'closed = 0 AND timeend < ?', [$now - $corte]);
    }

    /**
     * Seconds of a tutor on a local day, all courses together.
     *
     * @param int $userid
     * @param int $daykey
     * @return int
     */
    public static function day_seconds(int $userid, int $daykey): int {
        global $DB;
        $sql = 'SELECT COALESCE(SUM(seconds), 0) FROM {local_flowsupervisor_day} WHERE userid = ? AND day = ?';
        return (int)$DB->get_field_sql($sql, [$userid, $daykey]);
    }

    /**
     * Total connection seconds from the local day of a date onwards.
     *
     * @param int $userid
     * @param int $since
     * @return int
     */
    public static function total_seconds(int $userid, int $since): int {
        global $DB;
        $sql = 'SELECT COALESCE(SUM(seconds), 0) FROM {local_flowsupervisor_day} WHERE userid = ? AND daystart >= ?';
        return (int)$DB->get_field_sql($sql, [$userid, self::day_start($since)]);
    }

    /**
     * Seconds and distinct days with a connection between two local midnights.
     *
     * @param int $userid
     * @param int $desde
     * @param int $hasta
     * @return array{0:int,1:int}
     */
    private static function span(int $userid, int $desde, int $hasta): array {
        global $DB;
        $sql = 'SELECT day, SUM(seconds) AS seconds, SUM(sessions) AS sessions
                  FROM {local_flowsupervisor_day}
                 WHERE userid = ? AND daystart >= ? AND daystart < ?
              GROUP BY day';
        $segundos = 0;
        $dias = 0;
        foreach ($DB->get_records_sql($sql, [$userid, $desde, $hasta]) as $fila) {
            $segundos += (int)$fila->seconds;
            if ((int)$fila->seconds > 0 || (int)$fila->sessions > 0) {
                $dias++;
            }
        }
        return [$segundos, $dias];
    }

    /**
     * Saves an exception to the weekly minimum.
     *
     * @param string $scope category or user
     * @param int $instanceid
     * @param float $hours
     * @param int $days
     * @return void
     */
    public static function set_minimum(string $scope, int $instanceid, float $hours, int $days): void {
        global $DB;
        $clave = ['scope' => $scope, 'instanceid' => $instanceid];
        $valores = ['minseconds' => (int)round($hours * HOURSECS), 'mindays' => $days, 'timemodified' => time()];
        if ($fila = $DB->get_record('local_flowsupervisor_minimum', $clave)) {
            $DB->update_record('local_flowsupervisor_minimum', (object)(['id' => $fila->id] + $valores));
        } else {
            $DB->insert_record('local_flowsupervisor_minimum', (object)($clave + $valores));
        }
    }

    /**
     * The minimum that applies to a tutor: their own exception; otherwise the strictest exception of
     * the categories of their running courses; otherwise the site setting.
     *
     * @param int $userid
     * @param int $now
     * @return \stdClass minseconds, mindays, source (user, category or site)
     */
    public static function minimum_for(int $userid, int $now): \stdClass {
        global $DB;
        if ($fila = $DB->get_record('local_flowsupervisor_minimum', ['scope' => 'user', 'instanceid' => $userid])) {
            return (object)['minseconds' => (int)$fila->minseconds, 'mindays' => (int)$fila->mindays, 'source' => 'user'];
        }
        $categorias = array_unique(array_map(static function ($c) {
            return (int)$c->category;
        }, tutor_map::tutor_courses($userid, $now)));
        $mejor = null;
        if ($categorias) {
            [$in, $params] = $DB->get_in_or_equal($categorias);
            $sql = "scope = 'category' AND instanceid $in";
            foreach ($DB->get_records_select('local_flowsupervisor_minimum', $sql, $params) as $fila) {
                if (!$mejor || [(int)$fila->minseconds, (int)$fila->mindays] > [(int)$mejor->minseconds, (int)$mejor->mindays]) {
                    $mejor = $fila;
                }
            }
        }
        if ($mejor) {
            return (object)['minseconds' => (int)$mejor->minseconds, 'mindays' => (int)$mejor->mindays, 'source' => 'category'];
        }
        return (object)[
            'minseconds' => (int)round((float)get_config('local_flowsupervisor', 'minhours') * HOURSECS),
            'mindays' => (int)get_config('local_flowsupervisor', 'mindays'),
            'source' => 'site',
        ];
    }

    /**
     * Progress of the running week.
     *
     * @param int $userid
     * @param int $now
     * @return \stdClass seconds, days, minseconds, mindays, missingseconds, missingdays, met, weekstart
     */
    public static function week_progress(int $userid, int $now): \stdClass {
        $inicio = self::week_start($now);
        [$segundos, $dias] = self::span($userid, $inicio, self::week_end($inicio));
        $minimo = self::minimum_for($userid, $now);
        return (object)[
            'weekstart' => $inicio,
            'seconds' => $segundos,
            'days' => $dias,
            'minseconds' => $minimo->minseconds,
            'mindays' => $minimo->mindays,
            'missingseconds' => max(0, $minimo->minseconds - $segundos),
            'missingdays' => max(0, $minimo->mindays - $dias),
            'met' => $segundos >= $minimo->minseconds && $dias >= $minimo->mindays,
        ];
    }

    /**
     * Closes a week for a tutor. A closed week is never changed.
     *
     * @param int $userid
     * @param int $weekstart Local Monday 00:00.
     * @return \stdClass The week record.
     */
    public static function close_week(int $userid, int $weekstart): \stdClass {
        global $DB;
        if ($fila = $DB->get_record('local_flowsupervisor_week', ['userid' => $userid, 'weekstart' => $weekstart])) {
            return $fila;
        }
        $fin = self::week_end($weekstart);
        [$segundos, $dias] = self::span($userid, $weekstart, $fin);
        $minimo = self::minimum_for($userid, $fin - 1);
        $fila = (object)[
            'userid' => $userid,
            'weekstart' => $weekstart,
            'seconds' => $segundos,
            'days' => $dias,
            'minseconds' => $minimo->minseconds,
            'mindays' => $minimo->mindays,
            'met' => (int)($segundos >= $minimo->minseconds && $dias >= $minimo->mindays),
            'timeclosed' => time(),
        ];
        $fila->id = $DB->insert_record('local_flowsupervisor_week', $fila);
        return $fila;
    }

    /**
     * Closes the last three finished weeks (those still open) for every tutor of a course running
     * at the end of each week and every user measured in it. Weeks that started before tracking
     * started are never closed, so a new installation does not mark past weeks as not met.
     *
     * @param int $now
     * @return int Weeks closed.
     */
    public static function close_finished_weeks(int $now): int {
        global $DB;
        $desde = (int)get_config('local_flowsupervisor', 'trackingsince');
        $cerradas = 0;
        $semana = self::week_start($now);
        for ($i = 0; $i < 3; $i++) {
            $semana = self::local($semana)->modify('-7 days')->setTime(0, 0, 0)->getTimestamp();
            if ($semana < $desde) {
                break;
            }
            $fin = self::week_end($semana);
            $usuarios = array_keys(tutor_map::all_tutors($fin - 1));
            $medidos = $DB->get_fieldset_select(
                'local_flowsupervisor_day',
                'DISTINCT userid',
                'daystart >= ? AND daystart < ?',
                [$semana, $fin]
            );
            foreach (array_unique(array_merge($usuarios, array_map('intval', $medidos))) as $userid) {
                if (!$DB->record_exists('local_flowsupervisor_week', ['userid' => $userid, 'weekstart' => $semana])) {
                    self::close_week((int)$userid, $semana);
                    $cerradas++;
                }
            }
        }
        return $cerradas;
    }
}
