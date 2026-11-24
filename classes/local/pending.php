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
 * Pending items: something a learner did that a tutor has to answer or grade.
 *
 *  - forum: a learner's post in a discussion; one item per discussion until a tutor posts in it.
 *  - message: a learner's private message to a tutor; one item per conversation until that tutor
 *    replies.
 *  - assign: a submission; one item per assignment and learner until a tutor grades it.
 *  - quiz: a finished attempt with questions to grade by hand; closed when none is left.
 *
 * Answers (forum and message) are due in business hours (responsehours, 48 by default) and their
 * time is counted in business hours. Grading (assign and quiz) is due in calendar days
 * (gradingdays, 7 by default) and its time is counted in calendar time. Only ids and times are
 * kept, never the text.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pending {
    /** @var string A forum discussion. */
    public const FORUM = 'forum';

    /** @var string A private conversation. */
    public const MESSAGE = 'message';

    /** @var string An assignment submission. */
    public const ASSIGN = 'assign';

    /** @var string A quiz attempt with questions graded by hand. */
    public const QUIZ = 'quiz';

    /** @var string[] Kinds answered in business hours. */
    public const RESPONSE = [self::FORUM, self::MESSAGE];

    /** @var string[] Kinds graded in calendar days. */
    public const GRADING = [self::ASSIGN, self::QUIZ];

    /**
     * Whether a kind is measured in business hours.
     *
     * @param string $tipo
     * @return bool
     */
    public static function is_response(string $tipo): bool {
        return in_array($tipo, self::RESPONSE, true);
    }

    /**
     * When an item opened at a time is due.
     *
     * @param string $tipo
     * @param int $abierto
     * @return int
     */
    public static function deadline(string $tipo, int $abierto): int {
        if (self::is_response($tipo)) {
            $horas = get_config('local_flowsupervisor', 'responsehours');
            return business_time::add_hours($abierto, $horas === false ? 48 : (float)$horas);
        }
        $dias = get_config('local_flowsupervisor', 'gradingdays');
        $d = new \DateTime('@' . $abierto);
        $d->setTimezone(\core_date::get_server_timezone_object());
        $d->modify('+' . ($dias === false ? 7 : max(0, (int)$dias)) . ' days');
        return $d->getTimestamp();
    }

    /**
     * Time an item took, in business seconds for answers and calendar seconds for grading.
     *
     * @param string $tipo
     * @param int $desde
     * @param int $hasta
     * @return int
     */
    public static function elapsed(string $tipo, int $desde, int $hasta): int {
        if (self::is_response($tipo)) {
            return business_time::seconds_between($desde, $hasta);
        }
        return max(0, $hasta - $desde);
    }

    /**
     * Conditions that identify the open item of a thing.
     *
     * @param string $tipo
     * @param int $instanceid
     * @param int|null $learnerid
     * @return array
     */
    private static function key(string $tipo, int $instanceid, ?int $learnerid): array {
        $clave = ['type' => $tipo, 'instanceid' => $instanceid, 'timeclosed' => 0];
        if ($learnerid !== null) {
            $clave['learnerid'] = $learnerid;
        }
        return $clave;
    }

    /**
     * Opens an item, or returns the one already open for the same thing.
     *
     * @param string $tipo One of the kinds.
     * @param int $courseid
     * @param int $cmid Course module, 0 for messages.
     * @param int $instanceid Discussion, conversation, assignment or attempt.
     * @param int $learnerid
     * @param int $itemid The post, message, submission or attempt that opened it.
     * @param int $cuando
     * @param int|null $tutorid The tutor it is addressed to (messages); null to work it out.
     * @return int|null Id of the item, or null when nobody has to answer it.
     */
    public static function open(
        string $tipo,
        int $courseid,
        int $cmid,
        int $instanceid,
        int $learnerid,
        int $itemid,
        int $cuando,
        ?int $tutorid = null
    ): ?int {
        global $DB;
        $tutores = tutor_map::course_tutors($courseid);
        if (!$tutores || isset($tutores[$learnerid])) {
            return null;
        }
        if ($tutorid !== null && !isset($tutores[$tutorid])) {
            return null;
        }
        if (!isset(tutor_map::course_learners($courseid)[$learnerid])) {
            return null;
        }
        $clave = self::key($tipo, $instanceid, $tipo === self::ASSIGN ? $learnerid : null);
        $abierto = $DB->get_field('local_flowsupervisor_pending', 'id', $clave, IGNORE_MULTIPLE);
        if ($abierto) {
            return (int)$abierto;
        }
        return (int)$DB->insert_record('local_flowsupervisor_pending', (object)[
            'type' => $tipo,
            'courseid' => $courseid,
            'cmid' => $cmid,
            'instanceid' => $instanceid,
            'itemid' => $itemid,
            'learnerid' => $learnerid,
            'tutorid' => $tutorid ?? self::responsible($courseid, $learnerid, $tutores),
            'timeopened' => $cuando,
            'deadline' => self::deadline($tipo, $cuando),
            'timeclosed' => 0,
            'closedby' => 0,
            'seconds' => 0,
            'late' => 0,
        ]);
    }

    /**
     * The only tutor who answers for a learner in a course, or 0 if several share them.
     *
     * @param int $courseid
     * @param int $learnerid
     * @param int[] $tutores
     * @return int
     */
    private static function responsible(int $courseid, int $learnerid, array $tutores): int {
        $suyos = [];
        foreach ($tutores as $tutorid) {
            if (isset(tutor_map::learners($tutorid, $courseid)[$learnerid])) {
                $suyos[] = $tutorid;
            }
        }
        return count($suyos) === 1 ? (int)$suyos[0] : 0;
    }

    /**
     * Whether a tutor of a course answers for a learner in it.
     *
     * @param int $tutorid
     * @param int $courseid
     * @param int $learnerid
     * @return bool
     */
    public static function answers_for(int $tutorid, int $courseid, int $learnerid): bool {
        return isset(tutor_map::course_tutors($courseid)[$tutorid]) && isset(tutor_map::learners($tutorid, $courseid)[$learnerid]);
    }

    /**
     * Closes the open items of a thing when a tutor of their course answers or grades. A message
     * is closed only by the tutor it was sent to.
     *
     * @param string $tipo
     * @param int $instanceid
     * @param int|null $learnerid Only the items of this learner, or null for all.
     * @param int $tutorid Who answered or graded.
     * @param int $cuando
     * @return int Items closed.
     */
    public static function close(string $tipo, int $instanceid, ?int $learnerid, int $tutorid, int $cuando): int {
        global $DB;
        $cerrados = 0;
        foreach ($DB->get_records('local_flowsupervisor_pending', self::key($tipo, $instanceid, $learnerid)) as $fila) {
            if (!isset(tutor_map::course_tutors((int)$fila->courseid)[$tutorid])) {
                continue;
            }
            if ($tipo === self::MESSAGE && (int)$fila->tutorid !== $tutorid) {
                continue;
            }
            $cuando = max($cuando, (int)$fila->timeopened);
            $DB->update_record('local_flowsupervisor_pending', (object)[
                'id' => $fila->id,
                'timeclosed' => $cuando,
                'closedby' => $tutorid,
                'seconds' => self::elapsed($tipo, (int)$fila->timeopened, $cuando),
                'late' => (int)($cuando > (int)$fila->deadline),
            ]);
            $cerrados++;
        }
        return $cerrados;
    }

    /**
     * Whether a quiz attempt still has questions waiting for a grade by hand.
     *
     * @param int $attemptid
     * @return bool
     */
    public static function needs_grading(int $attemptid): bool {
        global $DB;
        $uso = $DB->get_field('quiz_attempts', 'uniqueid', ['id' => $attemptid]);
        if (!$uso) {
            return false;
        }
        $sql = "SELECT COUNT(1)
                  FROM {question_attempts} qa
                  JOIN {question_attempt_steps} qas ON qas.questionattemptid = qa.id
                 WHERE qa.questionusageid = :uso
                   AND qas.state = :estado
                   AND qas.sequencenumber = (SELECT MAX(s2.sequencenumber)
                                               FROM {question_attempt_steps} s2
                                              WHERE s2.questionattemptid = qa.id)";
        return $DB->count_records_sql($sql, ['uso' => $uso, 'estado' => 'needsgrading']) > 0;
    }

    /**
     * Summary of a tutor for the items opened between two times: answers (forum and message) and
     * grading (assign and quiz). Closed items count for whoever closed them; open ones for the
     * tutor they belong to, or for every tutor who answers for the learner when they are shared.
     *
     * @param int $tutorid
     * @param int $desde
     * @param int $hasta
     * @param int $ahora
     * @param int|null $courseid Only this course, or all.
     * @return \stdClass response and grading, each with closed, ontime, late, open, overdue, avgseconds
     */
    public static function summary(int $tutorid, int $desde, int $hasta, int $ahora, ?int $courseid = null): \stdClass {
        global $DB;
        $sql = "SELECT *
                  FROM {local_flowsupervisor_pending}
                 WHERE timeopened >= :desde AND timeopened < :hasta
                   AND (closedby = :t1 OR (timeclosed = 0 AND tutorid IN (0, :t2)))";
        $params = ['desde' => $desde, 'hasta' => $hasta, 't1' => $tutorid, 't2' => $tutorid];
        if ($courseid) {
            $sql .= ' AND courseid = :curso';
            $params['curso'] = $courseid;
        }
        return self::summarise($DB->get_records_sql($sql, $params), $tutorid, $ahora);
    }

    /**
     * The summary of a tutor from the rows summary() reads (also used by the panel, which reads the
     * rows of every tutor at once).
     *
     * @param \stdClass[] $filas
     * @param int $tutorid
     * @param int $ahora
     * @return \stdClass As summary().
     */
    public static function summarise(array $filas, int $tutorid, int $ahora): \stdClass {
        $vacio = fn() => (object)['closed' => 0, 'ontime' => 0, 'late' => 0, 'open' => 0, 'overdue' => 0,
            'avgseconds' => 0, 'totalseconds' => 0];
        $r = (object)['response' => $vacio(), 'grading' => $vacio()];
        foreach ($filas as $fila) {
            $g = self::is_response($fila->type) ? $r->response : $r->grading;
            if ((int)$fila->timeclosed > 0) {
                $g->closed++;
                $g->totalseconds += (int)$fila->seconds;
                (int)$fila->late ? $g->late++ : $g->ontime++;
                continue;
            }
            if ((int)$fila->tutorid === 0 && !self::answers_for($tutorid, (int)$fila->courseid, (int)$fila->learnerid)) {
                continue;
            }
            $g->open++;
            if ((int)$fila->deadline < $ahora) {
                $g->overdue++;
            }
        }
        foreach ([$r->response, $r->grading] as $g) {
            $g->avgseconds = $g->closed ? (int)round($g->totalseconds / $g->closed) : 0;
            unset($g->totalseconds);
        }
        return $r;
    }
}
