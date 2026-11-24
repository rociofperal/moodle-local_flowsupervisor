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
 * Tutoring dossier of a course or a group (phase 8): for each tutor, who they are, their hours per
 * closed week against the minimum, their sessions with the address, how much they wrote (counts
 * only, never a text), the questions they answered and the work they graded with their times, the
 * index of every week with its parts and any sign of a shared account. A summary opens it and the
 * SHA-256 fingerprint of its content closes it.
 *
 * The content is built first as plain data, with no generation time in it: the fingerprint is the
 * hash of that data, so the same data always gives the same fingerprint, and the PDF is drawn from
 * it afterwards.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dossier {
    /** @var int Sessions listed per tutor, newest first. */
    public const SESSIONS = 60;

    /** @var int Answered items listed per tutor, newest first. */
    public const ITEMS = 60;

    /**
     * Tutors of the course, or of one group: those in the group and those who answer for the whole
     * course.
     *
     * @param \stdClass $course
     * @param int $groupid 0 for the whole course.
     * @return int[]
     */
    public static function tutors(\stdClass $course, int $groupid): array {
        $ids = [];
        foreach (tutor_map::course_tutors((int)$course->id) as $userid) {
            if (!$groupid || groups_is_member($groupid, $userid) || !tutor_map::tutor_groups($userid, $course)) {
                $ids[] = (int)$userid;
            }
        }
        return $ids;
    }

    /**
     * First Monday and the end (exclusive) of the closed weeks of the course.
     *
     * @param \stdClass $course
     * @param int $now
     * @return int[] [from, to]
     */
    public static function period(\stdClass $course, int $now): array {
        $desde = hours::week_start((int)$course->startdate);
        $hasta = hours::week_start($now);
        if ((int)$course->enddate > 0) {
            $hasta = min($hasta, hours::week_end(hours::week_start((int)$course->enddate - 1)));
        }
        return [$desde, max($desde, $hasta)];
    }

    /**
     * The content of the dossier.
     *
     * @param \stdClass $course
     * @param int $groupid
     * @param int $now
     * @return array
     */
    public static function build(\stdClass $course, int $groupid, int $now): array {
        global $DB;
        [$desde, $hasta] = self::period($course, $now);
        $grupo = $groupid ? (string)$DB->get_field('groups', 'name', ['id' => $groupid, 'courseid' => $course->id]) : '';
        $alumnado = tutor_map::course_learners((int)$course->id, $groupid ? [$groupid] : []);
        $fecha = get_string('strftimedatefullshort', 'langconfig');
        $fechas = helper::date((int)$course->startdate, $fecha);
        if ((int)$course->enddate) {
            $fechas .= ' – ' . helper::date((int)$course->enddate, $fecha);
        }

        $tutores = [];
        $resumen = [];
        foreach (self::users(self::tutors($course, $groupid)) as $u) {
            $t = self::tutor($u, $course, $alumnado, $desde, $hasta, $now);
            $tutores[] = $t;
            $resumen[] = [
                'name' => $t['name'],
                'learners' => $t['learners'],
                'hours' => helper::hm($t['courseseconds']),
                'weeks' => $t['weeks'] ? helper::str('panel:weeksof', (object)['met' => $t['weeksmet'],
                    'count' => count($t['weeks'])]) : '–',
                'answered' => helper::str('panel:weeksof', (object)['met' => $t['answers']['response']['ontime'],
                    'count' => $t['answers']['response']['closed']]),
                'graded' => helper::str('panel:weeksof', (object)['met' => $t['answers']['grading']['ontime'],
                    'count' => $t['answers']['grading']['closed']]),
                'overdue' => $t['overdue'],
                'index' => $t['lastindex'],
            ];
        }

        return [
            'course' => [
                'id' => (int)$course->id,
                'name' => format_string($course->fullname),
                'shortname' => format_string($course->shortname),
                'dates' => $fechas,
                'group' => $grupo,
                'learners' => count($alumnado),
                'period' => helper::date($desde, helper::str('format:fulldate')) . ' – '
                    . helper::date($hasta - 1, helper::str('format:fulldate')),
            ],
            'site' => format_string(get_site()->fullname),
            'summary' => $resumen,
            'tutors' => $tutores,
        ];
    }

    /**
     * Some people sorted by name.
     *
     * @param int[] $ids
     * @return \stdClass[]
     */
    protected static function users(array $ids): array {
        $usuarios = array_values(report::users($ids));
        usort($usuarios, fn($a, $b) => strcmp(fullname($a), fullname($b)) ?: (int)$a->id <=> (int)$b->id);
        return $usuarios;
    }

    /**
     * The part of one tutor.
     *
     * @param \stdClass $u
     * @param \stdClass $course
     * @param int[] $alumnado Learners of the course or group.
     * @param int $desde
     * @param int $hasta
     * @param int $now
     * @return array
     */
    protected static function tutor(\stdClass $u, \stdClass $course, array $alumnado, int $desde, int $hasta, int $now): array {
        global $DB;
        $userid = (int)$u->id;
        $courseid = (int)$course->id;
        $suyos = array_intersect_key(tutor_map::learners($userid, $courseid), $alumnado);
        $grupos = array_map(fn($g) => format_string($g->name), groups_get_all_groups($courseid, $userid));

        // Closed weeks and the index of each one.
        $semanas = [];
        $indices = [];
        $cumplidas = 0;
        $encurso = 0;
        $ultimo = null;
        foreach (report::closed_weeks($userid, $hasta, 520) as $s) {
            $w = (int)$s->weekstart;
            if ($w < $desde) {
                continue;
            }
            $aqui = hours::course_seconds($userid, $courseid, $w, hours::week_end($w));
            $encurso += $aqui;
            $cumplidas += (int)$s->met;
            $semanas[] = [
                'week' => helper::week($w),
                'hours' => helper::hm((int)$s->seconds),
                'course' => helper::hm($aqui),
                'days' => (int)$s->days,
                'minimum' => helper::str('dossier:minimum', (object)['hours' => helper::hm((int)$s->minseconds),
                    'days' => (int)$s->mindays]),
                'met' => (bool)(int)$s->met,
            ];
            $r = report::index_of($userid, $courseid, $w, $now);
            $ultimo = $r;
            $fila = ['week' => helper::week_short($w), 'score' => helper::score($r->index), 'light' => helper::light($r->index)];
            foreach (index::DIMENSIONS as $d) {
                $fila[$d] = helper::score($r->$d);
                $fila[$d . 'light'] = helper::light($r->$d);
            }
            $indices[] = $fila;
        }

        // Sessions with their address.
        $donde = 'userid = ? AND timestart >= ? AND timestart < ?';
        $params = [$userid, $desde, $now];
        $sesiones = [];
        $formato = get_string('strftimedatetimeshort', 'langconfig');
        $orden = 'timestart DESC, id DESC';
        $filas = $DB->get_records_select('local_flowsupervisor_session', $donde, $params, $orden, '*', 0, self::SESSIONS);
        foreach ($filas as $s) {
            $sesiones[] = [
                'start' => helper::date((int)$s->timestart, $formato),
                'end' => helper::date((int)$s->timeend, helper::str('format:time')),
                'duration' => helper::hm((int)$s->seconds),
                'ip' => $s->ip,
                'source' => helper::str('source:' . $s->source),
            ];
        }
        $totalsesiones = $DB->count_records_select('local_flowsupervisor_session', $donde, $params);

        // Questions answered and work graded, with their times.
        $respondidos = self::answered($userid, $courseid, array_keys($alumnado), $desde, $now);
        $abiertos = array_filter(
            report::open_items($userid, $now, $courseid),
            fn($i) => isset($alumnado[(int)$i->learnerid])
        );

        $marcas = [];
        $filas = $DB->get_records_select(
            'local_flowsupervisor_flag',
            'userid = ? AND timecreated >= ? AND timecreated < ?',
            [$userid, $desde, $now],
            'timecreated, id'
        );
        foreach ($filas as $f) {
            $marcas[] = helper::str('record:flag', (object)['when' => helper::date((int)$f->timecreated, $formato),
                'ip1' => $f->ip1, 'ip2' => $f->ip2]);
        }

        return [
            'name' => fullname($u),
            'username' => $u->username,
            'email' => $u->email,
            'groups' => (int)$course->groupmode === SEPARATEGROUPS
                ? ($grupos ? implode(', ', $grupos) : helper::str('course:nogroup')) : helper::str('course:wholecourse'),
            'learners' => count($suyos),
            'weeks' => $semanas,
            'weeksmet' => $cumplidas,
            'courseseconds' => $encurso,
            'sessions' => $sesiones,
            'moresessions' => max(0, $totalsesiones - count($sesiones)),
            'activity' => self::activity($userid, $courseid, array_keys($suyos), $desde, $now),
            'answers' => $respondidos['summary'],
            'items' => $respondidos['items'],
            'moreitems' => $respondidos['more'],
            'open' => count($abiertos),
            'overdue' => count(array_filter($abiertos, fn($i) => $i->overdue)),
            'index' => $indices,
            'lastindex' => $ultimo ? ['score' => helper::score($ultimo->index), 'light' => helper::light($ultimo->index)]
                : ['score' => '–', 'light' => 'neutral'],
            'flags' => $marcas,
        ];
    }

    /**
     * What a tutor wrote in the course: discussions started, replies in the forums and private
     * messages sent to their learners. Counts only.
     *
     * @param int $userid
     * @param int $courseid
     * @param int[] $alumnos
     * @param int $desde
     * @param int $hasta
     * @return int[] discussions, replies, messages
     */
    public static function activity(int $userid, int $courseid, array $alumnos, int $desde, int $hasta): array {
        global $DB;
        $sql = "SELECT COALESCE(SUM(CASE WHEN p.parent = 0 THEN 1 ELSE 0 END), 0) AS discussions,
                       COALESCE(SUM(CASE WHEN p.parent <> 0 THEN 1 ELSE 0 END), 0) AS replies
                  FROM {forum_posts} p
                  JOIN {forum_discussions} d ON d.id = p.discussion
                 WHERE d.course = :curso AND p.userid = :tutor AND p.created >= :desde AND p.created < :hasta";
        $foro = $DB->get_record_sql($sql, ['curso' => $courseid, 'tutor' => $userid, 'desde' => $desde, 'hasta' => $hasta]);
        $mensajes = 0;
        if ($alumnos) {
            [$in, $params] = $DB->get_in_or_equal($alumnos, SQL_PARAMS_NAMED, 'al');
            $sql = "SELECT COUNT(1)
                      FROM {messages} m
                      JOIN {message_conversations} c ON c.id = m.conversationid AND c.type = :tipo
                      JOIN {message_conversation_members} a ON a.conversationid = c.id AND a.userid $in
                     WHERE m.useridfrom = :tutor AND m.timecreated >= :desde AND m.timecreated < :hasta";
            $params += ['tipo' => \core_message\api::MESSAGE_CONVERSATION_TYPE_INDIVIDUAL, 'tutor' => $userid,
                'desde' => $desde, 'hasta' => $hasta];
            $mensajes = (int)$DB->count_records_sql($sql, $params);
        }
        return [
            'discussions' => (int)$foro->discussions,
            'replies' => (int)$foro->replies,
            'messages' => $mensajes,
        ];
    }

    /**
     * Items a tutor closed in the course: totals by kind and the newest ones with their times.
     *
     * @param int $userid
     * @param int $courseid
     * @param int[] $alumnos
     * @param int $desde
     * @param int $hasta
     * @return array summary, items, more
     */
    protected static function answered(int $userid, int $courseid, array $alumnos, int $desde, int $hasta): array {
        global $DB;
        $vacio = ['closed' => 0, 'ontime' => 0, 'late' => 0, 'seconds' => 0, 'average' => '–'];
        $resumen = ['response' => $vacio, 'grading' => $vacio];
        $items = [];
        if (!$alumnos) {
            return ['summary' => $resumen, 'items' => [], 'more' => 0];
        }
        [$in, $params] = $DB->get_in_or_equal($alumnos, SQL_PARAMS_NAMED, 'al');
        $sql = "SELECT *
                  FROM {local_flowsupervisor_pending}
                 WHERE courseid = :curso AND closedby = :tutor AND timeclosed >= :desde AND timeclosed < :hasta
                   AND learnerid $in
              ORDER BY timeclosed DESC, id DESC";
        $filas = $DB->get_records_sql($sql, $params + ['curso' => $courseid, 'tutor' => $userid, 'desde' => $desde,
            'hasta' => $hasta]);
        $nombres = report::users(array_unique(array_map(fn($f) => (int)$f->learnerid, $filas)));
        $formato = get_string('strftimedatetimeshort', 'langconfig');
        foreach ($filas as $f) {
            $clase = pending::is_response($f->type) ? 'response' : 'grading';
            $resumen[$clase]['closed']++;
            $resumen[$clase][(int)$f->late ? 'late' : 'ontime']++;
            $resumen[$clase]['seconds'] += (int)$f->seconds;
            if (count($items) < self::ITEMS) {
                $items[] = [
                    'type' => helper::str('dossier:type_' . $f->type),
                    'learner' => isset($nombres[$f->learnerid]) ? fullname($nombres[$f->learnerid]) : '?',
                    'opened' => helper::date((int)$f->timeopened, $formato),
                    'closed' => helper::date((int)$f->timeclosed, $formato),
                    'time' => $clase === 'response' ? helper::str('item:businesshours', (int)floor((int)$f->seconds / HOURSECS))
                        : helper::str('dossier:days', (int)floor((int)$f->seconds / DAYSECS)),
                    'ontime' => !(int)$f->late,
                ];
            }
        }
        foreach ($resumen as $clase => $r) {
            if ($r['closed']) {
                $media = (int)round($r['seconds'] / $r['closed']);
                $resumen[$clase]['average'] = $clase === 'response' ? helper::hm($media)
                    : helper::str('dossier:days', (int)round($media / DAYSECS));
            }
            unset($resumen[$clase]['seconds']);
        }
        return ['summary' => $resumen, 'items' => $items, 'more' => count($filas) - count($items)];
    }

    /**
     * SHA-256 fingerprint of a content.
     *
     * @param array $data
     * @return string
     */
    public static function fingerprint(array $data): string {
        return hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * The PDF of the dossier.
     *
     * @param \stdClass $course
     * @param int $groupid
     * @param int $now
     * @return \stdClass content, filename, fingerprint, data
     */
    public static function pdf(\stdClass $course, int $groupid, int $now): \stdClass {
        $data = self::build($course, $groupid, $now);
        $huella = self::fingerprint($data);
        $c = $data['course'];
        $hoy = helper::date($now, helper::str('format:fulldate'));
        $titulo = helper::str('dossier:title');
        $pdf = new pdf_document(
            $titulo . ' · ' . $c['name'],
            implode(' · ', array_filter([$data['site'], $titulo, $c['name'], $c['group']])),
            helper::str('dossier:footer', (object)['date' => $hoy, 'short' => substr($huella, 0, 16)]),
            $now,
            $huella
        );
        dossier_layout::draw($pdf, $data, $huella, $hoy);
        $nombre = clean_filename(helper::str('dossier:filename', (object)['course' => $c['shortname'],
            'group' => $c['group'] !== '' ? '-' . $c['group'] : '']) . '.pdf');
        return (object)['content' => $pdf->content(), 'filename' => $nombre, 'fingerprint' => $huella, 'data' => $data];
    }
}
