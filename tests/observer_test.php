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

use advanced_testcase;
use local_flowsupervisor\local\pending;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the event observers (phase 4): a learner's forum post, private message, assignment
 * submission or quiz with an essay opens a pending item; the tutor's answer or grade closes it.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\observer
 */
#[CoversClass(observer::class)]
final class observer_test extends advanced_testcase {
    /** @var \stdClass */
    private $curso;

    /** @var \stdClass */
    private $tutor;

    /** @var \stdClass */
    private $alumno;

    /**
     * A course with one tutor and one learner.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->curso = $gen->create_course();
        $this->tutor = $gen->create_user();
        $this->alumno = $gen->create_user();
        $gen->enrol_user($this->tutor->id, $this->curso->id, 'editingteacher');
        $gen->enrol_user($this->alumno->id, $this->curso->id, 'student');
    }

    /**
     * The items of one kind.
     *
     * @param string $tipo
     * @return \stdClass[]
     */
    private function items(string $tipo): array {
        global $DB;
        return array_values($DB->get_records('local_flowsupervisor_pending', ['type' => $tipo], 'id'));
    }

    /**
     * Triggers the event of a new post.
     *
     * @param \stdClass $foro
     * @param \stdClass $discusion
     * @param int $postid
     * @return void
     */
    private function mensaje_foro(\stdClass $foro, \stdClass $discusion, int $postid): void {
        $cm = get_coursemodule_from_instance('forum', $foro->id);
        \mod_forum\event\post_created::create([
            'context' => \context_module::instance($cm->id),
            'objectid' => $postid,
            'other' => ['discussionid' => $discusion->id, 'forumid' => $foro->id, 'forumtype' => $foro->type],
        ])->trigger();
    }

    /**
     * A learner's discussion opens an item; the tutor's reply closes it; a tutor's own discussion
     * opens nothing.
     *
     * @return void
     */
    public function test_forum(): void {
        $gen = $this->getDataGenerator();
        $foro = $gen->create_module('forum', ['course' => $this->curso->id]);
        $cm = get_coursemodule_from_instance('forum', $foro->id);
        $fgen = $gen->get_plugin_generator('mod_forum');
        $discusion = $fgen->create_discussion(['course' => $this->curso->id, 'forum' => $foro->id, 'userid' => $this->alumno->id]);

        $this->setUser($this->alumno);
        \mod_forum\event\discussion_created::create([
            'context' => \context_module::instance($cm->id),
            'objectid' => $discusion->id,
            'other' => ['forumid' => $foro->id],
        ])->trigger();
        $items = $this->items(pending::FORUM);
        $this->assertCount(1, $items);
        $this->assertEquals($discusion->id, $items[0]->instanceid);
        $this->assertEquals($cm->id, $items[0]->cmid);
        $this->assertEquals(0, $items[0]->timeclosed);

        $this->setUser($this->tutor);
        $respuesta = $fgen->create_post(['discussion' => $discusion->id, 'userid' => $this->tutor->id]);
        $this->mensaje_foro($foro, $discusion, (int)$respuesta->id);
        $items = $this->items(pending::FORUM);
        $this->assertNotEquals(0, $items[0]->timeclosed);
        $this->assertEquals($this->tutor->id, $items[0]->closedby);

        $propia = $fgen->create_discussion(['course' => $this->curso->id, 'forum' => $foro->id, 'userid' => $this->tutor->id]);
        \mod_forum\event\discussion_created::create([
            'context' => \context_module::instance($cm->id),
            'objectid' => $propia->id,
            'other' => ['forumid' => $foro->id],
        ])->trigger();
        $this->assertCount(1, $this->items(pending::FORUM));
    }

    /**
     * A private message from a learner to their tutor opens an item; the tutor's reply closes it.
     *
     * @return void
     */
    public function test_message(): void {
        // Inside a transaction (the rollback reset of PostgreSQL) Moodle sends messages only on commit.
        $this->preventResetByRollback();
        $this->redirectEmails();
        $conv = \core_message\api::create_conversation(
            \core_message\api::MESSAGE_CONVERSATION_TYPE_INDIVIDUAL,
            [$this->alumno->id, $this->tutor->id]
        );
        $this->setUser($this->alumno);
        \core_message\api::send_message_to_conversation($this->alumno->id, $conv->id, 'Hola', FORMAT_PLAIN);
        $items = $this->items(pending::MESSAGE);
        $this->assertCount(1, $items);
        $this->assertEquals($conv->id, $items[0]->instanceid);
        $this->assertEquals($this->tutor->id, $items[0]->tutorid);
        $this->assertEquals($this->curso->id, $items[0]->courseid);

        $this->setUser($this->tutor);
        \core_message\api::send_message_to_conversation($this->tutor->id, $conv->id, 'Respuesta', FORMAT_PLAIN);
        $items = $this->items(pending::MESSAGE);
        $this->assertNotEquals(0, $items[0]->timeclosed);
        $this->assertEquals($this->tutor->id, $items[0]->closedby);
    }

    /**
     * A submission opens an item; the tutor's grade closes it.
     *
     * @return void
     */
    public function test_assign(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $gen = $this->getDataGenerator();
        $tarea = $gen->create_module('assign', ['course' => $this->curso->id, 'assignsubmission_onlinetext_enabled' => 1]);
        $cm = get_coursemodule_from_instance('assign', $tarea->id);
        $assign = new \assign(\context_module::instance($cm->id), $cm, $this->curso);

        $this->setUser($this->alumno);
        $envio = $assign->get_user_submission($this->alumno->id, true);
        \mod_assign\event\assessable_submitted::create_from_submission($assign, $envio, false)->trigger();
        $items = $this->items(pending::ASSIGN);
        $this->assertCount(1, $items);
        $this->assertEquals($tarea->id, $items[0]->instanceid);
        $this->assertEquals($this->alumno->id, $items[0]->learnerid);

        $this->setUser($this->tutor);
        $nota = $assign->get_user_grade($this->alumno->id, true);
        $nota->grade = 50;
        $assign->update_grade($nota);
        $items = $this->items(pending::ASSIGN);
        $this->assertNotEquals(0, $items[0]->timeclosed);
        $this->assertEquals($this->tutor->id, $items[0]->closedby);
    }

    /**
     * A quiz attempt with an answered essay opens an item; grading the essay closes it. An attempt
     * graded automatically opens nothing.
     *
     * @return void
     */
    public function test_quiz(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $gen = $this->getDataGenerator();
        $qgen = $gen->get_plugin_generator('core_question');
        $quiz = $gen->create_module('quiz', ['course' => $this->curso->id, 'questionsperpage' => 0, 'sumgrades' => 1]);
        $cm = get_coursemodule_from_instance('quiz', $quiz->id);
        $cat = $qgen->create_question_category(['contextid' => \context_module::instance($cm->id)->id]);
        $ensayo = $qgen->create_question('essay', null, ['category' => $cat->id]);
        quiz_add_quiz_question($ensayo->id, $quiz);

        $this->setUser($this->alumno);
        $quizobj = \mod_quiz\quiz_settings::create($quiz->id, $this->alumno->id);
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
        $ahora = time();
        $intento = quiz_create_attempt($quizobj, 1, null, $ahora, false, $this->alumno->id);
        quiz_start_new_attempt($quizobj, $quba, $intento, 1, $ahora);
        quiz_attempt_save_started($quizobj, $quba, $intento);
        $obj = \mod_quiz\quiz_attempt::create($intento->id);
        $obj->process_submitted_actions($ahora, false, [1 => ['answer' => 'Mi respuesta', 'answerformat' => FORMAT_HTML]]);
        if (method_exists($obj, 'process_submit')) {
            $obj->process_submit($ahora, false);
            $obj->process_grade_submission($ahora);
        } else {
            $obj->process_finish($ahora, false);
        }
        $items = $this->items(pending::QUIZ);
        $this->assertCount(1, $items);
        $this->assertEquals($intento->id, $items[0]->instanceid);

        $this->setUser($this->tutor);
        $quba = \question_engine::load_questions_usage_by_activity($obj->get_uniqueid());
        $quba->manual_grade(1, 'Bien', 1, FORMAT_HTML);
        \question_engine::save_questions_usage_by_activity($quba);
        \mod_quiz\event\question_manually_graded::create([
            'objectid' => $ensayo->id,
            'courseid' => $this->curso->id,
            'context' => \context_module::instance($cm->id),
            'other' => ['quizid' => $quiz->id, 'attemptid' => $intento->id, 'slot' => 1],
        ])->trigger();
        $items = $this->items(pending::QUIZ);
        $this->assertNotEquals(0, $items[0]->timeclosed);
        $this->assertEquals($this->tutor->id, $items[0]->closedby);
    }
}
