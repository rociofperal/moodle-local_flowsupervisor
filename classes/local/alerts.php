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
 * Alerts (phase 7).
 *
 * To the tutor:
 *  - halfway to a deadline: questions waiting nudgehours business hours (24 by default) and
 *    submissions waiting half the grading days;
 *  - on Thursday, if the week is behind the minimum, with what is missing.
 * To coordination (receivealerts in the category of the course):
 *  - a deadline passed, a tutor several working days without entering a course with learners, a
 *    course with learners and no tutor, a tutor over 80 learners, signs of a shared account and a
 *    week closed below the minimum; all together in one message per run;
 *  - on Monday, the summary of the past week.
 *
 * Right to digital disconnection (LOPDGDD, art. 88): nothing is sent outside working days,
 * holidays included, nor outside the alert hours. Every alert is recorded so it is never sent twice.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class alerts {
    /** @var array<string, string> Defaults: alert hours 9 to 18 and 5 working days away are FormaFlow recommendations. */
    public const DEFAULTS = [
        'alertstutor' => '1',
        'alertscoordination' => '1',
        'weeklysummary' => '1',
        'alertfrom' => '9',
        'alertto' => '18',
        'alertgapdays' => '5',
    ];

    /** @var int Days back an overdue item or a closed week is still news. */
    private const RECENT = 7;

    /**
     * A setting of the alerts.
     *
     * @param string $clave
     * @return string
     */
    private static function cfg(string $clave): string {
        $valor = get_config('local_flowsupervisor', $clave);
        return ($valor === false || $valor === '') ? self::DEFAULTS[$clave] : (string)$valor;
    }

    /**
     * Whether alerts may go out now: a working day, not a holiday, inside the alert hours.
     *
     * @param int $now
     * @return bool
     */
    public static function in_hours(int $now): bool {
        $d = new \DateTime('@' . $now);
        $d->setTimezone(\core_date::get_server_timezone_object());
        if (!in_array((int)$d->format('N'), business_time::workdays(), true)) {
            return false;
        }
        if (holidays::is_holiday((int)$d->format('Ymd'))) {
            return false;
        }
        $hora = (int)$d->format('G');
        return $hora >= (int)self::cfg('alertfrom') && $hora < (int)self::cfg('alertto');
    }

    /**
     * Day of the week in the site timezone, 1 (Monday) to 7.
     *
     * @param int $now
     * @return int
     */
    private static function weekday(int $now): int {
        $d = new \DateTime('@' . $now);
        $d->setTimezone(\core_date::get_server_timezone_object());
        return (int)$d->format('N');
    }

    /**
     * Runs something in the language of a person.
     *
     * @param \stdClass $user
     * @param callable $hacer
     * @return mixed
     */
    private static function in_language(\stdClass $user, callable $hacer) {
        if (empty($user->lang)) {
            return $hacer();
        }
        $antes = force_current_language($user->lang);
        try {
            return $hacer();
        } finally {
            force_current_language($antes);
        }
    }

    /**
     * Working days in a row, counted back from yesterday, on which a tutor did not enter a course
     * (at most 30; never before the course started).
     *
     * @param int $userid
     * @param int $courseid
     * @param int $now
     * @return int
     */
    public static function days_away(int $userid, int $courseid, int $now): int {
        global $DB;
        $inicio = hours::day_start((int)$DB->get_field('course', 'startdate', ['id' => $courseid]));
        $desde = hours::day_start($now) - 45 * DAYSECS;
        $presentes = array_flip(array_map('intval', $DB->get_fieldset_select(
            'local_flowsupervisor_day',
            'day',
            'userid = ? AND courseid = ? AND daystart >= ? AND (seconds > 0 OR sessions > 0)',
            [$userid, $courseid, $desde]
        )));
        $laborables = business_time::workdays();
        $d = new \DateTime('@' . hours::day_start($now));
        $d->setTimezone(\core_date::get_server_timezone_object());
        $n = 0;
        for ($i = 0; $i < 60 && $n < 30; $i++) {
            $d->modify('-1 day')->setTime(0, 0, 0);
            if ($d->getTimestamp() < $inicio) {
                break;
            }
            if (!in_array((int)$d->format('N'), $laborables, true) || holidays::is_holiday((int)$d->format('Ymd'))) {
                continue;
            }
            if (isset($presentes[(int)$d->format('Ymd')])) {
                break;
            }
            $n++;
        }
        return $n;
    }

    /**
     * Sends what is due. Called by the scheduled task.
     *
     * @param int $now
     * @return int Messages sent.
     */
    public static function run(int $now): int {
        if (!self::in_hours($now)) {
            return 0;
        }
        $enviados = 0;
        if (self::cfg('alertstutor') === '1') {
            $enviados += self::tutors($now);
        }
        if (self::cfg('alertscoordination') === '1') {
            $enviados += self::coordination($now);
        }
        if (self::cfg('weeklysummary') === '1') {
            $enviados += self::summary($now);
        }
        return $enviados;
    }

    /**
     * Whether an alert was already sent to someone.
     *
     * @param int $userid
     * @param string $clave
     * @return bool
     */
    private static function sent(int $userid, string $clave): bool {
        global $DB;
        return $DB->record_exists('local_flowsupervisor_alert', ['userid' => $userid, 'itemkey' => $clave]);
    }

    /**
     * Records that an alert was sent.
     *
     * @param int $userid
     * @param string[] $claves
     * @param int $now
     * @return void
     */
    private static function mark(int $userid, array $claves, int $now): void {
        global $DB;
        foreach (array_unique($claves) as $clave) {
            $DB->insert_record('local_flowsupervisor_alert', (object)['userid' => $userid, 'itemkey' => $clave, 'timesent' => $now]);
        }
    }

    /**
     * A string in the language of the person who receives it.
     *
     * @param \stdClass $user
     * @param string $clave
     * @param mixed $a
     * @return string
     */
    private static function str(\stdClass $user, string $clave, $a = null): string {
        $idioma = !empty($user->lang) ? $user->lang : null;
        return get_string_manager()->get_string($clave, 'local_flowsupervisor', $a, $idioma);
    }

    /**
     * Sends one message.
     *
     * @param \stdClass $user
     * @param string $proveedor tutorreminder, coordination or weeklysummary
     * @param string $asunto
     * @param string[] $lineas Body, one paragraph or list item per line.
     * @param \moodle_url $url
     * @param string $nombreurl
     * @return void
     */
    private static function send(
        \stdClass $user,
        string $proveedor,
        string $asunto,
        array $lineas,
        \moodle_url $url,
        string $nombreurl
    ): void {
        $texto = implode("\n\n", $lineas);
        $html = '';
        foreach ($lineas as $linea) {
            $html .= '<p>' . s($linea) . '</p>';
        }
        $m = new \core\message\message();
        $m->component = 'local_flowsupervisor';
        $m->name = $proveedor;
        $m->userfrom = \core_user::get_noreply_user();
        $m->userto = $user;
        $m->subject = $asunto;
        $m->fullmessage = $texto;
        $m->fullmessageformat = FORMAT_PLAIN;
        $m->fullmessagehtml = $html;
        $m->smallmessage = $asunto;
        $m->notification = 1;
        $m->contexturl = $url->out(false);
        $m->contexturlname = $nombreurl;
        message_send($m);
    }

    /**
     * Whether a pending item has reached half its deadline.
     *
     * @param \stdClass $item With elapsed, from report::open_items().
     * @return bool
     */
    private static function halfway(\stdClass $item): bool {
        if (pending::is_response($item->type)) {
            $horas = (float)(get_config('local_flowsupervisor', 'nudgehours') ?: 24);
            return $item->elapsed >= $horas * HOURSECS;
        }
        $dias = (float)(get_config('local_flowsupervisor', 'gradingdays') ?: 7);
        return $item->elapsed >= $dias * DAYSECS / 2;
    }

    /**
     * Reminders to tutors: items halfway to the deadline and, on Thursday, a week behind.
     *
     * @param int $now
     * @return int
     */
    private static function tutors(int $now): int {
        global $DB;
        $enviados = 0;
        $semana = hours::week_start($now);
        $jueves = self::weekday($now) === 4;
        foreach (array_keys(tutor_map::all_tutors($now)) as $userid) {
            $user = \core_user::get_user($userid);
            if (!$user || $user->deleted || $user->suspended) {
                continue;
            }
            $lineas = [];
            $claves = [];
            $url = new \moodle_url('/local/flowsupervisor/my.php');
            $nuevos = [];
            foreach (report::open_items($userid, $now) as $item) {
                $clave = 'nudge:' . $item->id;
                if (!$item->overdue && self::halfway($item) && !self::sent($userid, $clave)) {
                    $nuevos[] = $item;
                    $claves[] = $clave;
                }
            }
            if ($nuevos) {
                $lineas[] = self::str($user, 'alert:nudge_intro', count($nuevos));
                foreach ($nuevos as $item) {
                    $dato = self::item_line($user, $item);
                    $lineas[] = '• ' . $dato->text;
                }
                if (count($nuevos) === 1 && $dato->url) {
                    $url = $dato->url;
                }
            }
            $clave = 'thursday:' . $semana;
            if ($jueves && !self::sent($userid, $clave)) {
                $p = hours::week_progress($userid, $now);
                if (!$p->met) {
                    $lineas[] = self::str($user, 'alert:thursday', (object)[
                        'done' => self::hm($p->seconds),
                        'days' => $p->days,
                        'minimum' => self::hm($p->minseconds),
                        'mindays' => $p->mindays,
                        'missing' => self::hm($p->missingseconds),
                        'missingdays' => $p->missingdays,
                    ]);
                    $claves[] = $clave;
                }
            }
            if (!$lineas) {
                continue;
            }
            $lineas[] = self::str($user, 'alert:tutor_footer');
            self::send(
                $user,
                'tutorreminder',
                self::str($user, 'alert:tutor_subject'),
                $lineas,
                $url,
                self::str($user, 'my:title')
            );
            self::mark($userid, $claves, $now);
            $enviados++;
        }
        return $enviados;
    }

    /**
     * Hours and minutes in plain text.
     *
     * @param int $segundos
     * @return string
     */
    private static function hm(int $segundos): string {
        return \local_flowsupervisor\output\helper::hm($segundos);
    }

    /**
     * Text and link of a pending item in the language of the recipient.
     *
     * @param \stdClass $user
     * @param \stdClass $item
     * @return \stdClass text, url (moodle_url or null)
     */
    private static function item_line(\stdClass $user, \stdClass $item): \stdClass {
        $dato = self::in_language($user, fn() => \local_flowsupervisor\output\helper::item($item, true));
        $texto = $dato['label'] . ($dato['course'] ? ' (' . $dato['course'] . ')' : '') . ': ' . $dato['wait'];
        return (object)['text' => $texto, 'url' => $dato['url'] ? new \moodle_url($dato['url']) : null];
    }

    /**
     * People who receive alerts for a category.
     *
     * @param int $categoryid
     * @return \stdClass[] userid => user
     */
    private static function coordinators(int $categoryid): array {
        static $cache = [];
        if (!isset($cache[$categoryid])) {
            $cache[$categoryid] = [];
            $ids = array_keys(get_users_by_capability(
                \context_coursecat::instance($categoryid),
                'local/flowsupervisor:receivealerts',
                'u.id'
            ));
            foreach ($ids as $id) {
                $cache[$categoryid][(int)$id] = \core_user::get_user((int)$id);
            }
        }
        return $cache[$categoryid];
    }

    /**
     * Alerts to coordination: one message per person with everything new.
     *
     * @param int $now
     * @return int
     */
    private static function coordination(int $now): int {
        global $DB;
        $semana = hours::week_start($now);
        $cursos = tutor_map::running_courses($now);
        $eventos = [];
        $anadir = function (array $categorias, string $clave, string $texto, string $a) use (&$eventos) {
            foreach (array_unique($categorias) as $cat) {
                foreach (self::coordinators((int)$cat) as $u) {
                    $eventos[(int)$u->id]['user'] = $u;
                    $eventos[(int)$u->id]['items'][$clave] = [$texto, $a];
                }
            }
        };

        // Deadlines passed in the last days.
        $sql = 'SELECT * FROM {local_flowsupervisor_pending} WHERE timeclosed = 0 AND deadline < ? AND deadline >= ?';
        foreach ($DB->get_records_sql($sql, [$now, $now - self::RECENT * DAYSECS]) as $item) {
            if (!isset($cursos[(int)$item->courseid])) {
                continue;
            }
            $item->elapsed = pending::elapsed($item->type, (int)$item->timeopened, $now);
            $item->overdue = true;
            $tutor = (int)$item->tutorid ? fullname(\core_user::get_user((int)$item->tutorid)) : '';
            $anadir([$cursos[(int)$item->courseid]->category], 'overdue:' . $item->id, 'overdue', json_encode([
                'item' => $item, 'tutor' => $tutor,
            ]));
        }

        // Tutors away from a course with learners, and courses with learners and no tutor.
        $umbral = (int)self::cfg('alertgapdays');
        foreach ($cursos as $id => $c) {
            $tutores = tutor_map::course_tutors($id);
            if (!$tutores) {
                if (tutor_map::course_learners($id)) {
                    $anadir([$c->category], 'notutor:' . $id . ':' . $semana, 'alert:notutor', format_string($c->fullname));
                }
                continue;
            }
            foreach ($tutores as $userid) {
                if (!tutor_map::learners($userid, $id)) {
                    continue;
                }
                $dias = self::days_away($userid, $id, $now);
                if ($umbral > 0 && $dias >= $umbral) {
                    $anadir([$c->category], 'gap:' . $userid . ':' . $id . ':' . $semana, 'alert:gap', json_encode([
                        'tutor' => fullname(\core_user::get_user($userid)), 'course' => format_string($c->fullname), 'days' => $dias,
                    ]));
                }
            }
        }

        // Per tutor: over the ratio, shared account, week closed below the minimum.
        foreach (tutor_map::all_tutors($now) as $userid => $ids) {
            $categorias = array_map(fn($id) => (int)$cursos[$id]->category, $ids);
            $nombre = fullname(\core_user::get_user($userid));
            if (tutor_map::over_ratio($userid, $now)) {
                $anadir($categorias, 'ratio:' . $userid . ':' . $semana, 'alert:ratio', json_encode([
                    'tutor' => $nombre, 'learners' => tutor_map::load($userid, $now), 'ratio' => tutor_map::RATIO,
                ]));
            }
            foreach (
                $DB->get_records_select(
                    'local_flowsupervisor_flag',
                    'userid = ? AND timecreated >= ?',
                    [$userid, $now - self::RECENT * DAYSECS]
                ) as $f
            ) {
                $anadir($categorias, 'shared:' . $f->id, 'alert:shared', json_encode([
                    'tutor' => $nombre, 'when' => userdate((int)$f->timecreated, '%d/%m/%Y %H:%M'),
                ]));
            }
            foreach (
                $DB->get_records_select(
                    'local_flowsupervisor_week',
                    'userid = ? AND met = 0 AND timeclosed >= ? AND periodend >= ?',
                    [$userid, $now - self::RECENT * DAYSECS, $now - self::RECENT * DAYSECS]
                ) as $w
            ) {
                $anadir($categorias, 'week:' . $w->id, 'alert:weekmissed', json_encode([
                    'tutor' => $nombre, 'week' => (int)$w->weekstart, 'hours' => (int)$w->seconds, 'days' => (int)$w->days,
                    'minimum' => (int)$w->minseconds, 'mindays' => (int)$w->mindays,
                ]));
            }
        }

        $enviados = 0;
        foreach ($eventos as $userid => $e) {
            $user = $e['user'];
            if ($user->deleted || $user->suspended) {
                continue;
            }
            $lineas = [];
            $claves = [];
            foreach ($e['items'] as $clave => [$texto, $a]) {
                if (self::sent($userid, $clave)) {
                    continue;
                }
                $lineas[] = '• ' . self::event_line($user, $texto, $a);
                $claves[] = $clave;
            }
            if (!$lineas) {
                continue;
            }
            array_unshift($lineas, self::str($user, 'alert:coordination_intro', count($lineas)));
            $lineas[] = self::str($user, 'alert:coordination_footer');
            self::send(
                $user,
                'coordination',
                self::str($user, 'alert:coordination_subject', count($claves)),
                $lineas,
                new \moodle_url('/local/flowsupervisor/index.php'),
                self::str($user, 'panel:title')
            );
            self::mark($userid, $claves, $now);
            $enviados++;
        }
        return $enviados;
    }

    /**
     * Text of one event for coordination, in the language of the recipient.
     *
     * @param \stdClass $user
     * @param string $tipo
     * @param string $a
     * @return string
     */
    private static function event_line(\stdClass $user, string $tipo, string $a): string {
        if ($tipo === 'alert:notutor') {
            return self::str($user, $tipo, $a);
        }
        $datos = json_decode($a);
        if ($tipo === 'overdue') {
            $linea = self::item_line($user, $datos->item);
            return $linea->text . ($datos->tutor ? ' · ' . self::str($user, 'alert:tutorof', $datos->tutor) : '');
        }
        if ($tipo === 'alert:weekmissed') {
            $datos->week = self::in_language($user, fn() => \local_flowsupervisor\output\helper::week((int)$datos->week));
            $datos->hours = self::hm((int)$datos->hours);
            $datos->minimum = self::hm((int)$datos->minimum);
        }
        return self::str($user, $tipo, $datos);
    }

    /**
     * Summary of the past week for coordination, on Monday.
     *
     * @param int $now
     * @return int
     */
    private static function summary(int $now): int {
        global $DB;
        if (self::weekday($now) !== 1) {
            return 0;
        }
        $semana = report::last_week($now);
        $clave = 'summary:' . $semana;
        $cursos = tutor_map::running_courses($now);
        $porpersona = [];
        foreach ($cursos as $c) {
            foreach (self::coordinators((int)$c->category) as $u) {
                $porpersona[(int)$u->id]['user'] = $u;
                $porpersona[(int)$u->id]['cats'][(int)$c->category] = true;
            }
        }
        $enviados = 0;
        foreach ($porpersona as $userid => $p) {
            $user = $p['user'];
            if ($user->deleted || $user->suspended || self::sent($userid, $clave)) {
                continue;
            }
            $categorias = array_keys($p['cats']);
            $tutores = report::tutors($now, $categorias);
            $debajo = 0;
            foreach (array_keys($tutores) as $t) {
                $debajo += (int)$DB->record_exists('local_flowsupervisor_week', ['userid' => $t, 'weekstart' => $semana, 'met' => 0]);
            }
            $ids = array_keys(array_filter($cursos, fn($c) => in_array((int)$c->category, $categorias, true)));
            $respuesta = 0;
            $correccion = 0;
            if ($ids) {
                [$in, $params] = $DB->get_in_or_equal($ids);
                foreach (
                    $DB->get_records_select(
                        'local_flowsupervisor_pending',
                        "timeclosed = 0 AND deadline < ? AND courseid $in",
                        array_merge([$now], $params),
                        '',
                        'id, type'
                    ) as $i
                ) {
                    pending::is_response($i->type) ? $respuesta++ : $correccion++;
                }
            }
            $sintutor = count(array_filter(
                tutor_map::courses_without_tutor($now),
                fn($c) => in_array((int)$c->category, $categorias, true)
            ));
            $etiqueta = self::in_language($user, fn() => \local_flowsupervisor\output\helper::week($semana));
            $lineas = [
                self::str($user, 'alert:summary_intro', $etiqueta),
                '• ' . self::str($user, 'alert:summary_tutors', count($tutores)),
                '• ' . self::str($user, 'alert:summary_below', $debajo),
                '• ' . self::str($user, 'alert:summary_unanswered', $respuesta),
                '• ' . self::str($user, 'alert:summary_ungraded', $correccion),
                '• ' . self::str($user, 'alert:summary_notutor', $sintutor),
                self::str($user, 'alert:summary_footer'),
            ];
            self::send(
                $user,
                'weeklysummary',
                self::str($user, 'alert:summary_subject', $etiqueta),
                $lineas,
                new \moodle_url('/local/flowsupervisor/index.php', ['week' => $semana]),
                self::str($user, 'panel:title')
            );
            self::mark($userid, [$clave], $now);
            $enviados++;
        }
        return $enviados;
    }
}
