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

use advanced_testcase;
use core_ai\aiactions\generate_text;
use core_ai\aiactions\responses\response_generate_text;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the AI reply drafts of the tutor: the tutor asks for a draft of an answer to a forum
 * post, a private message or a submission, or of a message to a learner who has stopped coming,
 * edits it and sends it. Nothing is sent alone, no grade or grading feedback is proposed, and
 * every message that started as a draft is recorded.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\local\ai_drafts
 */
#[CoversClass(ai_drafts::class)]
final class ai_drafts_test extends advanced_testcase {
    /** @var \stdClass */
    private $curso;

    /** @var \stdClass */
    private $tutor;

    /** @var \stdClass */
    private $alumno;

    /** @var string[] Prompts the fake AI received. */
    private $prompts = [];

    /**
     * A course with one tutor and one learner, drafts on in every course, the policy accepted and a
     * fake AI provider that answers with a fixed text.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        if (!class_exists(\core_ai\manager::class)) {
            $this->markTestSkipped('This Moodle has no AI subsystem.');
        }
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->curso = $gen->create_course(['fullname' => 'Prevención de riesgos']);
        $this->tutor = $gen->create_user(['firstname' => 'Marta', 'lastname' => 'Gil']);
        $this->alumno = $gen->create_user(['firstname' => 'Luis', 'lastname' => 'Pardo Secreto',
            'email' => 'luis.pardo@example.com']);
        $gen->enrol_user($this->tutor->id, $this->curso->id, 'editingteacher');
        $gen->enrol_user($this->alumno->id, $this->curso->id, 'student');
        set_config('aidrafts', ai_drafts::ALL, 'local_flowsupervisor');
        \core_ai\manager::user_policy_accepted((int)$this->tutor->id, \context_system::instance()->id);
        $this->fake_ai('Hola Luis, gracias por tu pregunta.');
    }

    /**
     * Replaces the AI manager with one that answers every generate_text with a fixed text.
     *
     * @param string $texto
     * @param bool $ok
     * @return void
     */
    private function fake_ai(string $texto, bool $ok = true): void {
        // In Moodle 4.5 is_action_available is static and cannot be mocked: there, a provider is enabled instead.
        $estatico = (new \ReflectionMethod(\core_ai\manager::class, 'is_action_available'))->isStatic();
        $gestor = $this->getMockBuilder(\core_ai\manager::class)
            ->disableOriginalConstructor()
            ->onlyMethods($estatico ? ['process_action'] : ['process_action', 'is_action_available'])
            ->getMock();
        if ($estatico) {
            set_config('apikey', 'test', 'aiprovider_openai');
            \core\plugininfo\aiprovider::enable_plugin('openai', 1);
        } else {
            $gestor->method('is_action_available')->willReturn(true);
        }
        $gestor->method('process_action')->willReturnCallback(function (generate_text $accion) use ($texto, $ok) {
            $this->prompts[] = $accion->get_configuration('prompttext');
            $fallo = $ok ? [] : ['errorcode' => 500, 'errormessage' => 'Fallo'];
            if (!$ok && method_exists(response_generate_text::class, 'get_error')) {
                // Since Moodle 5.1 the short error is a separate, required argument.
                $fallo['error'] = 'Fallo';
            }
            $r = new response_generate_text(...['success' => $ok] + $fallo);
            if ($ok) {
                $r->set_response_data(['id' => 'x', 'fingerprint' => 'f', 'generatedcontent' => $texto,
                    'finishreason' => 'stop']);
            }
            return $r;
        });
        \core\di::set(\core_ai\manager::class, $gestor);
    }

    /**
     * A forum discussion of the learner, with its pending item.
     *
     * @return \stdClass The pending item.
     */
    private function pregunta_foro(): \stdClass {
        global $DB;
        $gen = $this->getDataGenerator();
        $foro = $gen->create_module('forum', ['course' => $this->curso->id, 'name' => 'Dudas del módulo 1']);
        $cm = get_coursemodule_from_instance('forum', $foro->id);
        $discusion = $gen->get_plugin_generator('mod_forum')->create_discussion([
            'course' => $this->curso->id,
            'forum' => $foro->id,
            'userid' => $this->alumno->id,
            'name' => 'Plazo del examen',
            'message' => '¿Hasta cuándo puedo hacer el cuestionario final?',
        ]);
        $this->setUser($this->alumno);
        \mod_forum\event\discussion_created::create([
            'context' => \context_module::instance($cm->id),
            'objectid' => $discusion->id,
            'other' => ['forumid' => $foro->id],
        ])->trigger();
        return $DB->get_record('local_flowsupervisor_pending', ['type' => pending::FORUM], '*', MUST_EXIST);
    }

    /**
     * The three modes of the site setting and the course field.
     *
     * @return void
     */
    public function test_enabled(): void {
        $otro = $this->getDataGenerator()->create_course();
        $this->assertTrue(ai_drafts::course_enabled((int)$this->curso->id));

        set_config('aidrafts', ai_drafts::OFF, 'local_flowsupervisor');
        $this->assertFalse(ai_drafts::course_enabled((int)$this->curso->id));

        set_config('aidrafts', ai_drafts::CHOSEN, 'local_flowsupervisor');
        $this->assertFalse(ai_drafts::course_enabled((int)$this->curso->id));
        ai_drafts::set_course((int)$this->curso->id, true);
        $this->assertTrue(ai_drafts::course_enabled((int)$this->curso->id));
        $this->assertFalse(ai_drafts::course_enabled((int)$otro->id));

        // The tutor may draft in their course; the learner may not.
        $this->assertTrue(ai_drafts::can_draft((int)$this->tutor->id, (int)$this->curso->id));
        $this->assertFalse(ai_drafts::can_draft((int)$this->alumno->id, (int)$this->curso->id));
        $this->assertFalse(ai_drafts::can_draft((int)$this->tutor->id, (int)$otro->id));
    }

    /**
     * Without the AI policy of Moodle accepted, nothing is sent to the AI.
     *
     * @return void
     */
    public function test_policy(): void {
        global $DB;
        $item = $this->pregunta_foro();
        $DB->delete_records('ai_policy_register', ['userid' => $this->tutor->id]);
        \cache::make('core', 'ai_policy')->purge();
        $this->setUser($this->tutor);
        try {
            ai_drafts::generate(pending::FORUM, (int)$item->id, (int)$this->tutor->id);
            $this->fail('A draft without the policy accepted.');
        } catch (\moodle_exception $e) {
            $this->assertEquals('ai:nopolicy', $e->errorcode);
        }
        $this->assertSame([], $this->prompts);
    }

    /**
     * The prompt of a forum question: the question and the course go; the surname and the email
     * of the learner do not; the AI is told not to grade.
     *
     * @return void
     */
    public function test_prompt_forum(): void {
        $item = $this->pregunta_foro();
        $this->setUser($this->tutor);
        $prompt = ai_drafts::prompt(pending::FORUM, (int)$item->id, (int)$this->tutor->id);
        $this->assertStringContainsString('¿Hasta cuándo puedo hacer el cuestionario final?', $prompt);
        $this->assertStringContainsString('Prevención de riesgos', $prompt);
        $this->assertStringContainsString('Luis', $prompt);
        $this->assertStringNotContainsString('Pardo', $prompt);
        $this->assertStringNotContainsString('example.com', $prompt);
        $this->assertStringContainsString('grade', $prompt);
    }

    /**
     * A submission: the draft is a message to the learner, never feedback for grading, and the work
     * itself is not sent to the AI.
     *
     * @return void
     */
    public function test_prompt_assign(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $tarea = $gen->create_module('assign', ['course' => $this->curso->id, 'name' => 'Caso práctico 2',
            'assignsubmission_onlinetext_enabled' => 1]);
        $cm = get_coursemodule_from_instance('assign', $tarea->id);
        $envio = (object)['assignment' => $tarea->id, 'userid' => $this->alumno->id, 'status' => 'submitted',
            'timecreated' => time(), 'timemodified' => time(), 'attemptnumber' => 0, 'latest' => 1, 'groupid' => 0];
        $envio->id = $DB->insert_record('assign_submission', $envio);
        $DB->insert_record('assignsubmission_onlinetext', (object)['assignment' => $tarea->id, 'submission' => $envio->id,
            'onlinetext' => 'TEXTO DEL TRABAJO QUE NO DEBE SALIR', 'onlineformat' => FORMAT_HTML]);
        pending::open(
            pending::ASSIGN,
            (int)$this->curso->id,
            (int)$cm->id,
            (int)$tarea->id,
            (int)$this->alumno->id,
            (int)$envio->id,
            time()
        );
        $item = $DB->get_record('local_flowsupervisor_pending', ['type' => pending::ASSIGN], '*', MUST_EXIST);

        $this->setUser($this->tutor);
        $prompt = ai_drafts::prompt(pending::ASSIGN, (int)$item->id, (int)$this->tutor->id);
        $this->assertStringContainsString('Caso práctico 2', $prompt);
        $this->assertStringNotContainsString('TEXTO DEL TRABAJO', $prompt);
        $this->assertStringContainsString('Do not assess', $prompt);
    }

    /**
     * Another tutor, or a learner, cannot ask for a draft of an item that is not theirs.
     *
     * @return void
     */
    public function test_only_own(): void {
        $item = $this->pregunta_foro();
        $otro = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($otro->id, $this->getDataGenerator()->create_course()->id, 'editingteacher');
        $this->setUser($otro);
        $this->expectException(\required_capability_exception::class);
        ai_drafts::generate(pending::FORUM, (int)$item->id, (int)$otro->id);
    }

    /**
     * The tutor asks for a draft, edits it and sends it as a forum reply: the reply is theirs, the
     * pending item closes, and the record says the message started as an AI draft and was edited.
     *
     * @return void
     */
    public function test_forum_draft_sent(): void {
        global $DB;
        $item = $this->pregunta_foro();
        $this->setUser($this->tutor);
        $sink = $this->redirectEvents();

        $borrador = ai_drafts::generate(pending::FORUM, (int)$item->id, (int)$this->tutor->id);
        $this->assertSame('Hola Luis, gracias por tu pregunta.', $borrador->text);
        $this->assertCount(1, $this->prompts);
        $fila = $DB->get_record('local_flowsupervisor_aidraft', ['id' => $borrador->id], '*', MUST_EXIST);
        $this->assertEquals(0, $fila->timesent);

        $enviado = ai_drafts::send((int)$borrador->id, 'Hola Luis, puedes hacerlo hasta el día 30.', (int)$this->tutor->id);
        $sink->close();

        $post = $DB->get_record('forum_posts', ['id' => $enviado->sentid], '*', MUST_EXIST);
        $this->assertEquals($this->tutor->id, $post->userid);
        $this->assertStringContainsString('hasta el día 30', $post->message);
        $fila = $DB->get_record('local_flowsupervisor_aidraft', ['id' => $borrador->id]);
        $this->assertNotEquals(0, $fila->timesent);
        $this->assertEquals($post->id, $fila->sentid);
        $this->assertEquals(1, $fila->edited);
        $this->assertEquals($this->alumno->id, $fila->learnerid);

        // A draft is sent once.
        $this->expectException(\moodle_exception::class);
        ai_drafts::send((int)$borrador->id, 'Otra vez', (int)$this->tutor->id);
    }

    /**
     * A draft sent without changes is recorded as not edited, and the log has the event.
     *
     * @return void
     */
    public function test_unedited_and_logged(): void {
        global $DB;
        $item = $this->pregunta_foro();
        $this->setUser($this->tutor);
        $borrador = ai_drafts::generate(pending::FORUM, (int)$item->id, (int)$this->tutor->id);
        $sink = $this->redirectEvents();
        ai_drafts::send((int)$borrador->id, $borrador->text, (int)$this->tutor->id);
        $eventos = array_filter($sink->get_events(), fn($e) => $e instanceof \local_flowsupervisor\event\ai_draft_sent);
        $sink->close();
        $this->assertCount(1, $eventos);
        $this->assertEquals(0, $DB->get_field('local_flowsupervisor_aidraft', 'edited', ['id' => $borrador->id]));
    }

    /**
     * A message to a learner who has not come in for days: listed for their tutor, drafted with the
     * days without entering, sent as a private message.
     *
     * @return void
     */
    public function test_inactive_learner(): void {
        global $DB;
        $this->preventResetByRollback();
        $this->redirectMessages();
        $ahora = time();
        $DB->insert_record('user_lastaccess', (object)['userid' => $this->alumno->id, 'courseid' => $this->curso->id,
            'timeaccess' => $ahora - 12 * DAYSECS]);
        set_config('inactivedays', 7, 'local_flowsupervisor');

        $lista = ai_drafts::inactive_learners((int)$this->tutor->id, $ahora);
        $this->assertCount(1, $lista);
        $this->assertEquals($this->alumno->id, $lista[0]->learnerid);
        $this->assertEquals(12, $lista[0]->days);

        $this->setUser($this->tutor);
        $prompt = ai_drafts::prompt(
            ai_drafts::INACTIVE,
            (int)$this->alumno->id,
            (int)$this->tutor->id,
            (int)$this->curso->id
        );
        $this->assertStringContainsString('12', $prompt);
        $borrador = ai_drafts::generate(
            ai_drafts::INACTIVE,
            (int)$this->alumno->id,
            (int)$this->tutor->id,
            (int)$this->curso->id
        );
        $enviado = ai_drafts::send((int)$borrador->id, 'Hola Luis, ¿cómo vas?', (int)$this->tutor->id);
        $mensaje = $DB->get_record('messages', ['id' => $enviado->sentid], '*', MUST_EXIST);
        $this->assertEquals($this->tutor->id, $mensaje->useridfrom);

        // A learner who came in yesterday is not listed.
        $DB->set_field('user_lastaccess', 'timeaccess', $ahora - DAYSECS, ['userid' => $this->alumno->id]);
        $this->assertSame([], ai_drafts::inactive_learners((int)$this->tutor->id, $ahora));
    }

    /**
     * When the AI fails, the tutor gets an error and nothing is recorded as a draft.
     *
     * @return void
     */
    public function test_ai_failure(): void {
        global $DB;
        $item = $this->pregunta_foro();
        $this->fake_ai('', false);
        $this->setUser($this->tutor);
        try {
            ai_drafts::generate(pending::FORUM, (int)$item->id, (int)$this->tutor->id);
            $this->fail('No error when the AI fails.');
        } catch (\moodle_exception $e) {
            $this->assertEquals('ai:failed', $e->errorcode);
        }
        $this->assertEquals(0, $DB->count_records('local_flowsupervisor_aidraft'));
    }
}
