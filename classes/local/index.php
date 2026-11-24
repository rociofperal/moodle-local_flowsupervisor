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
 * Quality index of a tutor, from 0 to 100, for all their courses or for one course.
 *
 * Four dimensions, each from 0 to 100 or null when there is nothing to judge (its weight then goes
 * to the others). The scoring of each dimension is a FormaFlow design, not a legal rule:
 *  - presence: half for the connection time against the minimum of the period, half for the days;
 *  - response: forum posts and private messages answered on time, among those closed or overdue;
 *  - grading: submissions and essays graded on time, among those closed or overdue;
 *  - dynamic: discussions the tutor starts and messages they send on their own (not replies) against
 *    a weekly target per course.
 * The index is the weighted mean, and the breakdown (contributions) always adds up to it.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class index {
    /** @var string Traffic light: green. */
    public const GREEN = 'green';

    /** @var string Traffic light: amber. */
    public const AMBER = 'amber';

    /** @var string Traffic light: red. */
    public const RED = 'red';

    /** @var string[] The four dimensions, in display order. */
    public const DIMENSIONS = ['presence', 'response', 'grading', 'dynamic'];

    /** @var array<string, string> Defaults of the settings (decision D7 and D8 of the specification). */
    public const DEFAULTS = [
        'weight_presence' => '25',
        'weight_response' => '35',
        'weight_grading' => '25',
        'weight_dynamic' => '15',
        'green' => '80',
        'amber' => '60',
        'dynamictarget' => '1',
    ];

    /**
     * A setting of the index.
     *
     * @param string $clave
     * @return string
     */
    private static function cfg(string $clave): string {
        $valor = get_config('local_flowsupervisor', $clave);
        return ($valor === false || $valor === '') ? self::DEFAULTS[$clave] : (string)$valor;
    }

    /**
     * Weights of the dimensions, from the settings.
     *
     * @return array<string, int>
     */
    public static function weights(): array {
        $pesos = [];
        foreach (self::DIMENSIONS as $d) {
            $pesos[$d] = max(0, (int)self::cfg('weight_' . $d));
        }
        return $pesos;
    }

    /**
     * Traffic light of a score.
     *
     * @param float|null $score
     * @return string green, amber, red, or '' without a score.
     */
    public static function level(?float $score): string {
        if ($score === null) {
            return '';
        }
        if ($score >= (float)self::cfg('green')) {
            return self::GREEN;
        }
        return $score >= (float)self::cfg('amber') ? self::AMBER : self::RED;
    }

    /**
     * Puts the dimensions together.
     *
     * @param array<string, float|int|null> $scores Dimension => 0 to 100, or null without data.
     * @param array<string, int> $weights
     * @return \stdClass presence, response, grading, dynamic, weights, contributions, index, level
     */
    public static function compose(array $scores, array $weights): \stdClass {
        $total = 0;
        foreach (self::DIMENSIONS as $d) {
            if (($scores[$d] ?? null) !== null) {
                $total += $weights[$d] ?? 0;
            }
        }
        $r = (object)['weights' => $weights, 'contributions' => [], 'index' => null];
        foreach (self::DIMENSIONS as $d) {
            $valor = $scores[$d] ?? null;
            $r->$d = $valor === null ? null : (float)$valor;
            $r->contributions[$d] = null;
            if ($valor !== null && $total > 0) {
                $r->contributions[$d] = (float)$valor * ($weights[$d] ?? 0) / $total;
                $r->index = ($r->index ?? 0.0) + $r->contributions[$d];
            }
        }
        $r->level = self::level($r->index);
        return $r;
    }

    /**
     * Index of a tutor in a period.
     *
     * @param int $userid
     * @param int $courseid 0 for all their courses.
     * @param int $desde Period start.
     * @param int $hasta Period end (exclusive).
     * @param int $ahora Items still in time at this moment are not judged.
     * @return \stdClass As compose().
     */
    public static function compute(int $userid, int $courseid, int $desde, int $hasta, int $ahora): \stdClass {
        $resumen = pending::summary($userid, $desde, $hasta, $ahora, $courseid ?: null);
        return self::compose([
            'presence' => self::presence($userid, $courseid, $desde, $hasta),
            'response' => self::ontime($resumen->response),
            'grading' => self::ontime($resumen->grading),
            'dynamic' => self::dynamic($userid, $courseid, $desde, $hasta),
        ], self::weights());
    }

    /**
     * Share of items answered or graded on time, among those closed or overdue.
     *
     * @param \stdClass $g A group of pending::summary().
     * @return float|null
     */
    private static function ontime(\stdClass $g): ?float {
        $juzgados = $g->closed + $g->overdue;
        return $juzgados ? 100 * $g->ontime / $juzgados : null;
    }

    /**
     * Presence: half for the seconds against the minimum and half for the days. In one course, the
     * seconds against what that course requires; when the course requires nothing of its own, the
     * presence of the tutor if they entered the course, and 0 if they did not.
     *
     * @param int $userid
     * @param int $courseid
     * @param int $desde
     * @param int $hasta
     * @return float|null
     */
    private static function presence(int $userid, int $courseid, int $desde, int $hasta): ?float {
        $req = requirement::for_period($userid, $desde, $hasta);
        [$segundos, $dias] = hours::span($userid, $desde, $hasta, $req->countplatform);
        $partes = [];
        if ($req->minseconds > 0) {
            $partes[] = min(1, $segundos / $req->minseconds);
        }
        if ($req->mindays > 0) {
            $partes[] = min(1, $dias / $req->mindays);
        }
        $general = $partes ? 100 * array_sum($partes) / count($partes) : null;
        if (!$courseid) {
            return $general;
        }
        if (!isset($req->courses[$courseid])) {
            return null;
        }
        $encurso = hours::course_seconds($userid, $courseid, $desde, $hasta);
        $requerido = $req->courses[$courseid]->required;
        if ($requerido > 0) {
            return 100 * min(1, $encurso / $requerido);
        }
        if ($general === null) {
            return null;
        }
        return $encurso > 0 ? $general : 0.0;
    }

    /**
     * Engagement against the weekly target, over the courses where the tutor has learners.
     *
     * @param int $userid
     * @param int $courseid
     * @param int $desde
     * @param int $hasta
     * @return float|null
     */
    private static function dynamic(int $userid, int $courseid, int $desde, int $hasta): ?float {
        $objetivo = (float)self::cfg('dynamictarget');
        if ($objetivo <= 0) {
            return null;
        }
        $cursos = $courseid ? [$courseid] : array_keys(tutor_map::tutor_courses($userid, $hasta - 1));
        $semanas = max(1, round(($hasta - $desde) / DAYSECS) / 7);
        $hechas = 0;
        $evaluados = 0;
        foreach ($cursos as $id) {
            $alumnos = tutor_map::learners($userid, (int)$id);
            if (!$alumnos) {
                continue;
            }
            $evaluados++;
            $hechas += self::initiatives($userid, (int)$id, array_keys($alumnos), $desde, $hasta);
        }
        if (!$evaluados) {
            return null;
        }
        return 100 * min(1, $hechas / ($objetivo * $semanas * $evaluados));
    }

    /**
     * Initiatives of a tutor in a course: forum discussions they started there and private messages
     * they sent to its learners that were not a reply (the message before it in the conversation was
     * not the learner's).
     *
     * @param int $userid
     * @param int $courseid
     * @param int[] $alumnos
     * @param int $desde
     * @param int $hasta
     * @return int
     */
    public static function initiatives(int $userid, int $courseid, array $alumnos, int $desde, int $hasta): int {
        global $DB;
        $sql = "SELECT COUNT(1)
                  FROM {forum_posts} p
                  JOIN {forum_discussions} d ON d.id = p.discussion
                 WHERE d.course = :curso AND p.parent = 0 AND p.userid = :tutor AND p.created >= :desde AND p.created < :hasta";
        $n = (int)$DB->count_records_sql($sql, ['curso' => $courseid, 'tutor' => $userid, 'desde' => $desde, 'hasta' => $hasta]);
        if (!$alumnos) {
            return $n;
        }

        [$in, $params] = $DB->get_in_or_equal($alumnos, SQL_PARAMS_NAMED, 'al');
        $sql = "SELECT c.id, m.userid AS learnerid
                  FROM {message_conversations} c
                  JOIN {message_conversation_members} t ON t.conversationid = c.id AND t.userid = :tutor
                  JOIN {message_conversation_members} m ON m.conversationid = c.id AND m.userid $in
                 WHERE c.type = :tipo";
        $params += ['tutor' => $userid, 'tipo' => \core_message\api::MESSAGE_CONVERSATION_TYPE_INDIVIDUAL];
        foreach ($DB->get_records_sql($sql, $params) as $c) {
            $anterior = null;
            $mensajes = $DB->get_records_select(
                'messages',
                'conversationid = ? AND timecreated < ?',
                [$c->id, $hasta],
                'timecreated, id',
                'id, useridfrom, timecreated'
            );
            foreach ($mensajes as $m) {
                if ((int)$m->useridfrom === $userid && (int)$m->timecreated >= $desde && $anterior !== (int)$c->learnerid) {
                    $n++;
                }
                $anterior = (int)$m->useridfrom;
            }
        }
        return $n;
    }

    /**
     * Rebuilds the result of a saved snapshot with the weights it was taken with.
     *
     * @param \stdClass $fila A row of local_flowsupervisor_index.
     * @return \stdClass As compose().
     */
    public static function from_record(\stdClass $fila): \stdClass {
        $scores = [];
        $pesos = [];
        foreach (self::DIMENSIONS as $d) {
            $campo = $d . 'score';
            $scores[$d] = $fila->$campo === null ? null : (float)$fila->$campo;
            $peso = 'w' . $d;
            $pesos[$d] = (int)$fila->$peso;
        }
        return self::compose($scores, $pesos);
    }

    /**
     * Saves the snapshot of a week for a tutor: one row for all their courses and one per course.
     * A week already saved is never changed.
     *
     * @param int $userid
     * @param int $weekstart Local Monday 00:00.
     * @param int $ahora
     * @return int Rows written.
     */
    public static function snapshot(int $userid, int $weekstart, int $ahora): int {
        global $DB;
        if ($DB->record_exists('local_flowsupervisor_index', ['userid' => $userid, 'weekstart' => $weekstart])) {
            return 0;
        }
        $fin = hours::week_end($weekstart);
        $cursos = array_keys(tutor_map::tutor_courses($userid, $fin - 1));
        $escritas = 0;
        foreach (array_merge([0], $cursos) as $courseid) {
            $r = self::compute($userid, (int)$courseid, $weekstart, $fin, $ahora);
            $scores = [];
            foreach (self::DIMENSIONS as $d) {
                $scores[$d] = $r->$d === null ? null : round($r->$d, 2);
            }
            $r = self::compose($scores, $r->weights);
            $fila = (object)[
                'userid' => $userid,
                'courseid' => (int)$courseid,
                'weekstart' => $weekstart,
                'score' => $r->index === null ? null : round($r->index, 2),
                'light' => $r->level,
                'timecreated' => $ahora,
            ];
            foreach (self::DIMENSIONS as $d) {
                $fila->{$d . 'score'} = $scores[$d];
                $fila->{'w' . $d} = $r->weights[$d];
            }
            $DB->insert_record('local_flowsupervisor_index', $fila);
            $escritas++;
        }
        return $escritas;
    }

    /**
     * Saves the snapshot of the last three finished weeks that are still missing, for every tutor of a
     * course running at the end of each week. Weeks before tracking started are left out.
     *
     * @param int $ahora
     * @return int Rows written.
     */
    public static function snapshot_finished_weeks(int $ahora): int {
        $desde = (int)get_config('local_flowsupervisor', 'trackingsince');
        $escritas = 0;
        $inicio = hours::week_start($ahora);
        for ($i = 0; $i < 3; $i++) {
            $inicio = hours::week_start($inicio - 1);
            if ($inicio < $desde) {
                break;
            }
            $fin = hours::week_end($inicio);
            foreach (array_keys(tutor_map::all_tutors($fin - 1)) as $userid) {
                $escritas += self::snapshot((int)$userid, $inicio, $ahora);
            }
        }
        return $escritas;
    }
}
