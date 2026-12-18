<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_flowsupervisor\local;

use core_ai\aiactions\generate_text;

/**
 * AI reply drafts of the tutor.
 *
 * In each of their pending items (a forum post, a private message, a submission) and for each of
 * their learners who have stopped coming in, a tutor may ask for a draft. The draft is written by
 * the AI subsystem of Moodle (core_ai, generate_text), only after the tutor has accepted the AI
 * policy of Moodle. The tutor reads it, changes what they want and sends it from their own account:
 * nothing is ever sent alone.
 *
 * To stay out of the high-risk uses of the EU AI Act (annex III, 3.b and 4.b):
 *  - the AI never proposes a grade or feedback that counts for grading, and the work of a learner
 *    is never sent to it;
 *  - the quality index of the tutors does not use AI, and drafts do not change it;
 *  - every message that started as a draft is recorded (who, when, which message, whether the tutor
 *    changed the text), and only a fingerprint of the draft is kept.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_drafts {
    /** @var int Drafts off on the whole site. */
    public const OFF = 0;

    /** @var int Drafts only in the courses that switch them on. */
    public const CHOSEN = 1;

    /** @var int Drafts in every course. */
    public const ALL = 2;

    /** @var string Kind of a message to a learner who has stopped coming in. */
    public const INACTIVE = 'inactive';

    /** @var string[] Kinds of draft. */
    public const KINDS = [pending::FORUM, pending::MESSAGE, pending::ASSIGN, self::INACTIVE];

    /** @var string Course custom field that switches the drafts on in one course. */
    public const FIELD = 'flowsupervisor_aidrafts';

    /** @var int Longest text of a learner sent to the AI, in characters. */
    private const MAXCHARS = 3000;

    /** @var int Messages of a conversation given as context. */
    private const MESSAGES = 6;

    /**
     * The site setting.
     *
     * @return int OFF, CHOSEN or ALL.
     */
    public static function mode(): int {
        return (int)get_config('local_flowsupervisor', 'aidrafts');
    }

    /**
     * Creates the course field "AI reply drafts" in the section of the course hours, if missing.
     *
     * @return void
     */
    public static function ensure_field(): void {
        global $DB;
        if ($DB->record_exists('customfield_field', ['shortname' => self::FIELD])) {
            return;
        }
        course_hours::ensure_field();
        $categoriaid = (int)$DB->get_field('customfield_field', 'categoryid', ['shortname' => course_hours::FIELD]);
        $categoria = \core_customfield\category_controller::create($categoriaid);
        $campo = \core_customfield\field_controller::create(0, (object)['type' => 'checkbox'], $categoria);
        \core_customfield\api::save_field_configuration($campo, (object)[
            'shortname' => self::FIELD,
            'name' => get_string('aidraftsfield', 'local_flowsupervisor'),
            'description' => get_string('aidraftsfield_help', 'local_flowsupervisor'),
            'descriptionformat' => FORMAT_HTML,
            'configdata' => [
                'required' => 0,
                'uniquevalues' => 0,
                'locked' => 0,
                'visibility' => \core_course\customfield\course_handler::NOTVISIBLE,
                'checkbydefault' => 0,
            ],
        ]);
    }

    /**
     * Switches the drafts on or off in one course (used when the site setting is CHOSEN).
     *
     * @param int $courseid
     * @param bool $on
     * @return void
     */
    public static function set_course(int $courseid, bool $on): void {
        self::ensure_field();
        $handler = \core_course\customfield\course_handler::create();
        $handler->instance_form_save((object)['id' => $courseid, 'customfield_' . self::FIELD => (int)$on]);
    }

    /**
     * Whether the drafts are on in a course: by the site setting, the course field and the course
     * setting of Moodle that switches AI tools off.
     *
     * @param int $courseid
     * @return bool
     */
    public static function course_enabled(int $courseid): bool {
        global $DB;
        $modo = self::mode();
        if ($modo === self::OFF) {
            return false;
        }
        if ($modo === self::CHOSEN) {
            $sql = "SELECT d.intvalue
                      FROM {customfield_data} d
                      JOIN {customfield_field} f ON f.id = d.fieldid
                     WHERE f.shortname = :campo AND d.instanceid = :curso";
            if (!(int)$DB->get_field_sql($sql, ['campo' => self::FIELD, 'curso' => $courseid])) {
                return false;
            }
        }
        if (class_exists(\core_ai\manager::class) && method_exists(\core_ai\manager::class, 'is_ai_tools_enabled_in_course')) {
            $contexto = \context_course::instance($courseid, IGNORE_MISSING);
            if (!$contexto || !\core_ai\manager::is_ai_tools_enabled_in_course($contexto)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Whether this Moodle has an AI provider able to generate text.
     *
     * @return bool
     */
    public static function ai_available(): bool {
        if (!class_exists(\core_ai\manager::class) || !class_exists(generate_text::class)) {
            return false;
        }
        try {
            return (bool)\core\di::get(\core_ai\manager::class)->is_action_available(generate_text::class);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Whether a user may ask for drafts in a course: drafts on, AI available, the capability and
     * being a tutor of the course.
     *
     * @param int $userid
     * @param int $courseid
     * @return bool
     */
    public static function can_draft(int $userid, int $courseid): bool {
        if (!self::course_enabled($courseid) || !self::ai_available()) {
            return false;
        }
        $contexto = \context_course::instance($courseid, IGNORE_MISSING);
        return $contexto && has_capability('local/flowsupervisor:aidraft', $contexto, $userid)
            && isset(tutor_map::course_tutors($courseid)[$userid]);
    }

    /**
     * The learners of a tutor who have not entered one of their courses for the set number of days,
     * longest first.
     *
     * @param int $tutorid
     * @param int $now
     * @return \stdClass[] {learnerid, courseid, days, lastaccess}
     */
    public static function inactive_learners(int $tutorid, int $now): array {
        $dias = max(1, (int)get_config('local_flowsupervisor', 'inactivedays') ?: 7);
        $lista = [];
        foreach (tutor_map::tutor_courses($tutorid, $now) as $courseid => $curso) {
            foreach (array_keys(tutor_map::learners($tutorid, (int)$courseid)) as $learnerid) {
                $ultimo = self::last_access((int)$learnerid, (int)$courseid);
                $sin = (int)floor(($now - $ultimo) / DAYSECS);
                if ($sin >= $dias) {
                    $lista[] = (object)['learnerid' => (int)$learnerid, 'courseid' => (int)$courseid, 'days' => $sin,
                        'lastaccess' => $ultimo];
                }
            }
        }
        usort($lista, fn($a, $b) => $b->days <=> $a->days ?: $a->learnerid <=> $b->learnerid);
        return $lista;
    }

    /**
     * Last time a learner entered a course; if never, when they were enrolled.
     *
     * @param int $learnerid
     * @param int $courseid
     * @return int
     */
    private static function last_access(int $learnerid, int $courseid): int {
        global $DB;
        $ultimo = (int)$DB->get_field('user_lastaccess', 'timeaccess', ['userid' => $learnerid, 'courseid' => $courseid]);
        if ($ultimo) {
            return $ultimo;
        }
        $sql = "SELECT MAX(CASE WHEN ue.timestart > 0 THEN ue.timestart ELSE ue.timecreated END)
                  FROM {user_enrolments} ue
                  JOIN {enrol} e ON e.id = ue.enrolid
                 WHERE ue.userid = :u AND e.courseid = :c";
        return (int)$DB->get_field_sql($sql, ['u' => $learnerid, 'c' => $courseid]);
    }

    /**
     * What a draft is about, after checking that the user may ask for it.
     *
     * @param string $kind
     * @param int $itemid Pending item, or the learner for INACTIVE.
     * @param int $tutorid
     * @param int $courseid Only for INACTIVE.
     * @return \stdClass {kind, courseid, learnerid, item: ?\stdClass}
     */
    private static function target(string $kind, int $itemid, int $tutorid, int $courseid): \stdClass {
        global $DB;
        if (!in_array($kind, self::KINDS, true)) {
            throw new \invalid_parameter_exception('kind');
        }
        $item = null;
        if ($kind === self::INACTIVE) {
            $learnerid = $itemid;
        } else {
            $item = $DB->get_record('local_flowsupervisor_pending', ['id' => $itemid, 'type' => $kind], '*', MUST_EXIST);
            $courseid = (int)$item->courseid;
            $learnerid = (int)$item->learnerid;
        }
        $contexto = \context_course::instance($courseid);
        require_capability('local/flowsupervisor:aidraft', $contexto, $tutorid);
        if (!self::course_enabled($courseid) || !self::ai_available()) {
            throw new \moodle_exception('ai:disabled', 'local_flowsupervisor');
        }
        if (!pending::answers_for($tutorid, $courseid, $learnerid)) {
            throw new \moodle_exception('ai:notyours', 'local_flowsupervisor');
        }
        if ($item && (int)$item->timeclosed) {
            throw new \moodle_exception('ai:closed', 'local_flowsupervisor');
        }
        return (object)['kind' => $kind, 'courseid' => $courseid, 'learnerid' => $learnerid, 'item' => $item];
    }

    /**
     * Plain text of some HTML, shortened.
     *
     * @param string $texto
     * @param int $formato
     * @return string
     */
    private static function plain(string $texto, int $formato = FORMAT_HTML): string {
        $texto = trim(content_to_text($texto, $formato));
        return \core_text::strlen($texto) > self::MAXCHARS ? \core_text::substr($texto, 0, self::MAXCHARS) . '…' : $texto;
    }

    /**
     * The prompt sent to the AI. Only the first name of the learner goes, never their surname or
     * email, and never the work they submitted.
     *
     * @param string $kind
     * @param int $itemid
     * @param int $tutorid
     * @param int $courseid Only for INACTIVE.
     * @return string
     */
    public static function prompt(string $kind, int $itemid, int $tutorid, int $courseid = 0): string {
        global $DB;
        $t = self::target($kind, $itemid, $tutorid, $courseid);
        $alumno = \core_user::get_user($t->learnerid, 'id, firstname', MUST_EXIST);
        $nombre = trim(strip_tags($alumno->firstname));
        $curso = trim(strip_tags(format_string(get_course($t->courseid)->fullname)));

        $l = [];
        $l[] = "You help the tutor of the online course \"{$curso}\" write a message to a learner. "
            . 'The tutor will read the draft, change what they want and send it themselves.';
        $l[] = 'Write in ' . get_string('thislanguage', 'langconfig') . '. If it is Spanish, use the Spanish of Spain '
            . 'and address the learner as "tú".';
        $l[] = "Call the learner by their first name, {$nombre}. Be warm, clear and brief: no more than 150 words.";
        $l[] = 'Use only the facts given here. If the message needs a date, a link or any other fact that is not given, '
            . 'write a placeholder in square brackets for the tutor to fill in, such as [date].';
        $l[] = 'Do not propose, mention or estimate any grade, mark or score, and do not write feedback that assesses '
            . 'the work of the learner: grading is the job of the tutor.';
        $l[] = 'Do not sign the message and do not add a subject. Answer with the text of the message only.';
        $l[] = '';

        switch ($kind) {
            case pending::FORUM:
                $post = $DB->get_record('forum_posts', ['id' => $t->item->itemid], '*', MUST_EXIST);
                $discusion = $DB->get_record('forum_discussions', ['id' => $post->discussion], 'id, name, forum', MUST_EXIST);
                $foro = trim(strip_tags(format_string((string)$DB->get_field('forum', 'name', ['id' => $discusion->forum]))));
                if ((int)$post->parent) {
                    $padre = $DB->get_record('forum_posts', ['id' => $post->parent], 'message, messageformat');
                    if ($padre) {
                        $l[] = 'Earlier post in the discussion:';
                        $l[] = '"""' . self::plain($padre->message, (int)$padre->messageformat) . '"""';
                    }
                }
                $l[] = "The learner wrote in the forum \"{$foro}\", discussion \"" . trim(strip_tags($discusion->name)) . '":';
                $l[] = '"""' . trim(strip_tags($post->subject)) . "\n"
                    . self::plain($post->message, (int)$post->messageformat) . '"""';
                $l[] = 'Write the reply of the tutor to this post.';
                break;

            case pending::MESSAGE:
                $mensajes = $DB->get_records(
                    'messages',
                    ['conversationid' => $t->item->instanceid],
                    'timecreated DESC, id DESC',
                    'id, useridfrom, fullmessage, fullmessageformat, smallmessage',
                    0,
                    self::MESSAGES
                );
                $l[] = 'Private conversation, oldest first:';
                foreach (array_reverse($mensajes) as $m) {
                    $quien = (int)$m->useridfrom === $t->learnerid ? 'Learner' : 'Tutor';
                    $texto = (string)($m->fullmessage ?: $m->smallmessage);
                    $l[] = $quien . ': """' . self::plain($texto, (int)$m->fullmessageformat) . '"""';
                }
                $l[] = 'Write the reply of the tutor to the last message of the learner.';
                break;

            case pending::ASSIGN:
                $tarea = $DB->get_record(
                    'assign',
                    ['id' => $t->item->instanceid],
                    'id, name, intro, introformat, duedate',
                    MUST_EXIST
                );
                $l[] = 'Assignment: "' . trim(strip_tags(format_string($tarea->name))) . '".';
                if (trim(strip_tags($tarea->intro)) !== '') {
                    $l[] = 'What the assignment asks: """' . self::plain($tarea->intro, (int)$tarea->introformat) . '"""';
                }
                $l[] = 'The learner submitted it on ' . userdate(
                    (int)$t->item->timeopened,
                    get_string('strftimedatefullshort', 'langconfig')
                ) . '.';
                $dias = (int)get_config('local_flowsupervisor', 'gradingdays');
                if ($dias > 0) {
                    $l[] = "The centre grades submissions within {$dias} days.";
                }
                $l[] = 'Write a short message to tell the learner that their submission has arrived and what comes next. '
                    . 'Do not assess the work: its content is not given to you on purpose.';
                break;

            case self::INACTIVE:
                $sin = (int)floor((time() - self::last_access($t->learnerid, $t->courseid)) / DAYSECS);
                $l[] = "The learner has not entered the course for {$sin} days.";
                $fin = (int)get_course($t->courseid)->enddate;
                if ($fin) {
                    $l[] = 'The course ends on ' . userdate($fin, get_string('strftimedatefullshort', 'langconfig')) . '.';
                }
                $l[] = 'Write a message that invites the learner to come back and asks whether they need help. '
                    . 'Do not scold them.';
                break;
        }
        return implode("\n", $l);
    }

    /**
     * Asks the AI for a draft and records it.
     *
     * @param string $kind
     * @param int $itemid Pending item, or the learner for INACTIVE.
     * @param int $tutorid
     * @param int $courseid Only for INACTIVE.
     * @return \stdClass {id, text}
     */
    public static function generate(string $kind, int $itemid, int $tutorid, int $courseid = 0): \stdClass {
        global $DB;
        $t = self::target($kind, $itemid, $tutorid, $courseid);
        if (!\core_ai\manager::get_user_policy_status($tutorid)) {
            throw new \moodle_exception('ai:nopolicy', 'local_flowsupervisor');
        }
        $accion = new generate_text(
            contextid: \context_course::instance($t->courseid)->id,
            userid: $tutorid,
            prompttext: self::prompt($kind, $itemid, $tutorid, $courseid),
        );
        $respuesta = \core\di::get(\core_ai\manager::class)->process_action($accion);
        $texto = trim((string)($respuesta->get_response_data()['generatedcontent'] ?? ''));
        if (!$respuesta->get_success() || $texto === '') {
            throw new \moodle_exception('ai:failed', 'local_flowsupervisor', '', s($respuesta->get_errormessage()));
        }
        $id = $DB->insert_record('local_flowsupervisor_aidraft', (object)[
            'userid' => $tutorid,
            'courseid' => $t->courseid,
            'kind' => $kind,
            'itemid' => $itemid,
            'learnerid' => $t->learnerid,
            'drafthash' => hash('sha256', $texto),
            'timecreated' => time(),
            'timesent' => 0,
            'sentid' => 0,
            'edited' => 0,
        ]);
        return (object)['id' => (int)$id, 'text' => $texto];
    }

    /**
     * Sends a draft, as the tutor edited it, from the tutor's own account: a forum reply or a
     * private message. Records which message it became and whether the tutor changed it.
     *
     * @param int $draftid
     * @param string $text
     * @param int $tutorid
     * @return \stdClass {sentid, url}
     */
    public static function send(int $draftid, string $text, int $tutorid): \stdClass {
        global $DB;
        $fila = $DB->get_record('local_flowsupervisor_aidraft', ['id' => $draftid], '*', MUST_EXIST);
        if ((int)$fila->userid !== $tutorid) {
            throw new \moodle_exception('ai:notyours', 'local_flowsupervisor');
        }
        if ((int)$fila->timesent) {
            throw new \moodle_exception('ai:alreadysent', 'local_flowsupervisor');
        }
        $contexto = \context_course::instance((int)$fila->courseid);
        require_capability('local/flowsupervisor:aidraft', $contexto, $tutorid);
        $text = trim($text);
        if ($text === '') {
            throw new \moodle_exception('ai:empty', 'local_flowsupervisor');
        }
        $editado = (int)(hash('sha256', $text) !== $fila->drafthash);
        $final = $text;
        if (get_config('local_flowsupervisor', 'aidisclose')) {
            $idioma = (string)$DB->get_field('user', 'lang', ['id' => $fila->learnerid]);
            $final .= "\n\n" . get_string_manager()->get_string(
                'ai:disclosure',
                'local_flowsupervisor',
                null,
                $idioma ?: null
            );
        }

        if ($fila->kind === pending::FORUM) {
            $postid = (int)$DB->get_field('local_flowsupervisor_pending', 'itemid', ['id' => $fila->itemid], MUST_EXIST);
            $post = $DB->get_record('forum_posts', ['id' => $postid], 'id, subject, discussion', MUST_EXIST);
            $asunto = \core_text::substr('Re: ' . preg_replace('/^Re:\s*/i', '', $post->subject), 0, 255);
            $r = self::call('mod_forum_add_discussion_post', [$postid, $asunto, $final, [], FORMAT_MOODLE]);
            $enviado = (int)$r['postid'];
            $url = new \moodle_url('/mod/forum/discuss.php', ['d' => $post->discussion], 'p' . $enviado);
        } else if ($fila->kind === pending::MESSAGE) {
            $conversacion = (int)$DB->get_field(
                'local_flowsupervisor_pending',
                'instanceid',
                ['id' => $fila->itemid],
                MUST_EXIST
            );
            $r = self::call('core_message_send_messages_to_conversation', [$conversacion,
                [['text' => $final, 'textformat' => FORMAT_MOODLE]]]);
            $enviado = (int)($r[0]['id'] ?? 0);
            $url = new \moodle_url('/message/index.php', ['id' => $fila->learnerid]);
        } else {
            $r = self::call('core_message_send_instant_messages', [[['touserid' => (int)$fila->learnerid,
                'text' => $final, 'textformat' => FORMAT_MOODLE, 'clientmsgid' => 'flowsupervisor' . $draftid]]]);
            $enviado = (int)($r[0]['msgid'] ?? -1);
            if ($enviado <= 0) {
                throw new \moodle_exception('ai:sendfailed', 'local_flowsupervisor', '', s($r[0]['errormessage'] ?? ''));
            }
            $url = new \moodle_url('/message/index.php', ['id' => $fila->learnerid]);
        }

        $DB->update_record('local_flowsupervisor_aidraft', (object)['id' => $fila->id, 'timesent' => time(),
            'sentid' => $enviado, 'edited' => $editado]);
        \local_flowsupervisor\event\ai_draft_sent::create([
            'context' => $contexto,
            'objectid' => $fila->id,
            'relateduserid' => (int)$fila->learnerid,
            'other' => ['kind' => $fila->kind, 'sentid' => $enviado, 'edited' => $editado],
        ])->trigger();
        return (object)['sentid' => $enviado, 'url' => $url->out(false)];
    }

    /**
     * Calls a web service function of Moodle as the current user, so its checks, events and
     * notifications are the ones of the normal pages.
     *
     * @param string $funcion Name of the function.
     * @param array $args Arguments, in the order of its parameters.
     * @return mixed The cleaned result.
     */
    private static function call(string $funcion, array $args) {
        $info = \core_external\external_api::external_function_info($funcion);
        try {
            $r = call_user_func_array([$info->classname, $info->methodname], $args);
            return \core_external\external_api::clean_returnvalue($info->returns_desc, $r);
        } catch (\moodle_exception $e) {
            throw new \moodle_exception('ai:sendfailed', 'local_flowsupervisor', '', s($e->getMessage()));
        }
    }
}
