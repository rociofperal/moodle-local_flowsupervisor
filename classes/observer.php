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

namespace local_flowsupervisor;

use local_flowsupervisor\local\pending;
use local_flowsupervisor\local\tutor_map;

/**
 * Event observers that open and close pending items. They keep recording without a licence, so
 * the history has no gaps, and they never stop what the user is doing: any error is only reported
 * to the developer debugging output.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer {
    /**
     * Runs a handler only when the plugin is installed and not being installed or upgraded.
     *
     * @param callable $accion
     * @return void
     */
    private static function run(callable $accion): void {
        global $CFG;
        if (during_initial_install() || !empty($CFG->upgraderunning) || !get_config('local_flowsupervisor', 'version')) {
            return;
        }
        try {
            $accion();
        } catch (\Throwable $e) {
            debugging('local_flowsupervisor: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Whether someone is a tutor of a course.
     *
     * @param int $userid
     * @param int $courseid
     * @return bool
     */
    private static function is_tutor(int $userid, int $courseid): bool {
        return isset(tutor_map::course_tutors($courseid)[$userid]);
    }

    /**
     * A post in a forum discussion: the tutor's closes the item, a learner's opens it.
     *
     * @param int $userid
     * @param int $courseid
     * @param int $cmid
     * @param int $discusion
     * @param int $postid
     * @param int $cuando
     * @return void
     */
    private static function forum_post(int $userid, int $courseid, int $cmid, int $discusion, int $postid, int $cuando): void {
        if (self::is_tutor($userid, $courseid)) {
            pending::close(pending::FORUM, $discusion, null, $userid, $cuando);
        } else {
            pending::open(pending::FORUM, $courseid, $cmid, $discusion, $userid, $postid, $cuando);
        }
    }

    /**
     * A new forum discussion.
     *
     * @param \mod_forum\event\discussion_created $event
     * @return void
     */
    public static function discussion_created(\mod_forum\event\discussion_created $event): void {
        self::run(function () use ($event) {
            global $DB;
            $primero = (int)$DB->get_field('forum_discussions', 'firstpost', ['id' => $event->objectid]);
            self::forum_post(
                (int)$event->userid,
                (int)$event->courseid,
                (int)$event->contextinstanceid,
                (int)$event->objectid,
                $primero,
                (int)$event->timecreated
            );
        });
    }

    /**
     * A reply in a forum discussion.
     *
     * @param \mod_forum\event\post_created $event
     * @return void
     */
    public static function post_created(\mod_forum\event\post_created $event): void {
        self::run(function () use ($event) {
            self::forum_post(
                (int)$event->userid,
                (int)$event->courseid,
                (int)$event->contextinstanceid,
                (int)$event->other['discussionid'],
                (int)$event->objectid,
                (int)$event->timecreated
            );
        });
    }

    /**
     * A private message between two people: from a learner to their tutor it opens an item in the
     * first running course they share; from the tutor it closes the item of that conversation.
     *
     * @param \core\event\message_sent $event
     * @return void
     */
    public static function message_sent(\core\event\message_sent $event): void {
        self::run(function () use ($event) {
            global $DB;
            $de = (int)$event->userid;
            $para = (int)$event->relateduserid;
            if ($de <= 0 || $para <= 0) {
                return;
            }
            $conversacion = (int)$DB->get_field('messages', 'conversationid', ['id' => $event->objectid]);
            if (!$conversacion) {
                return;
            }
            $cuando = (int)$event->timecreated;
            pending::close(pending::MESSAGE, $conversacion, null, $de, $cuando);
            foreach (tutor_map::tutor_courses($para, $cuando) as $courseid => $curso) {
                if (isset(tutor_map::learners($para, $courseid)[$de])) {
                    pending::open(pending::MESSAGE, $courseid, 0, $conversacion, $de, (int)$event->objectid, $cuando, $para);
                    return;
                }
            }
        });
    }

    /**
     * A submission sent for grading. Team submissions without a learner are left out.
     *
     * @param \mod_assign\event\assessable_submitted $event
     * @return void
     */
    public static function assessable_submitted(\mod_assign\event\assessable_submitted $event): void {
        self::run(function () use ($event) {
            global $DB;
            $envio = $DB->get_record('assign_submission', ['id' => $event->objectid], 'id, assignment, userid');
            if (!$envio || !(int)$envio->userid) {
                return;
            }
            pending::open(
                pending::ASSIGN,
                (int)$event->courseid,
                (int)$event->contextinstanceid,
                (int)$envio->assignment,
                (int)$envio->userid,
                (int)$envio->id,
                (int)$event->timecreated
            );
        });
    }

    /**
     * A submission graded.
     *
     * @param \mod_assign\event\submission_graded $event
     * @return void
     */
    public static function submission_graded(\mod_assign\event\submission_graded $event): void {
        self::run(function () use ($event) {
            global $DB;
            $tarea = (int)$DB->get_field('assign_grades', 'assignment', ['id' => $event->objectid]);
            if ($tarea) {
                pending::close(pending::ASSIGN, $tarea, (int)$event->relateduserid, (int)$event->userid, (int)$event->timecreated);
            }
        });
    }

    /**
     * A finished quiz attempt: an item only if some answer has to be graded by hand. Since Moodle
     * 5.0 the automatic grading can come after the submission (attempt_graded), so both events are
     * observed; the item opens at the time the learner finished.
     *
     * @param \core\event\base $event attempt_submitted or attempt_graded.
     * @return void
     */
    public static function attempt_finished(\core\event\base $event): void {
        self::run(function () use ($event) {
            global $DB;
            $intento = $DB->get_record('quiz_attempts', ['id' => $event->objectid], 'id, userid, timefinish');
            if (!$intento || !pending::needs_grading((int)$intento->id)) {
                return;
            }
            pending::open(
                pending::QUIZ,
                (int)$event->courseid,
                (int)$event->contextinstanceid,
                (int)$intento->id,
                (int)$intento->userid,
                (int)$intento->id,
                (int)$intento->timefinish ?: (int)$event->timecreated
            );
        });
    }

    /**
     * A question graded by hand: the attempt is closed when nothing is left to grade.
     *
     * @param \mod_quiz\event\question_manually_graded $event
     * @return void
     */
    public static function question_manually_graded(\mod_quiz\event\question_manually_graded $event): void {
        self::run(function () use ($event) {
            $intento = (int)$event->other['attemptid'];
            if (!pending::needs_grading($intento)) {
                pending::close(pending::QUIZ, $intento, null, (int)$event->userid, (int)$event->timecreated);
            }
        });
    }
}
