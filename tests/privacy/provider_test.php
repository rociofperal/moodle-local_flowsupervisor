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

namespace local_flowsupervisor\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the privacy API (phase 9): tutor-wide data in the system context, data tied to a course
 * in that course; a deleted learner loses their pending items, a deleted tutor is taken out of them.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\privacy\provider
 */
#[CoversClass(provider::class)]
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass Course with the tutor, the learner and a pending item. */
    private $c1;

    /** @var \stdClass Course with a second tutor and another pending item of the learner. */
    private $c2;

    /** @var \stdClass */
    private $tutor;

    /** @var \stdClass */
    private $tutor2;

    /** @var \stdClass */
    private $alumno;

    /** @var int */
    private const T = 1795000000;

    /**
     * Two courses, two tutors and a learner, with a row of every table.
     *
     * @return void
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->c1 = $gen->create_course();
        $this->c2 = $gen->create_course();
        $this->tutor = $gen->create_user();
        $this->tutor2 = $gen->create_user();
        $this->alumno = $gen->create_user();

        $t = (int)$this->tutor->id;
        $DB->insert_record('local_flowsupervisor_session', (object)['userid' => $t, 'timestart' => self::T,
            'timeend' => self::T + 600, 'seconds' => 600, 'ip' => '192.0.2.1', 'source' => 'heartbeat', 'closed' => 1]);
        $DB->insert_record('local_flowsupervisor_flag', (object)['userid' => $t, 'timecreated' => self::T,
            'ip1' => '192.0.2.1', 'ip2' => '192.0.2.2']);
        $semana = $DB->insert_record('local_flowsupervisor_week', (object)['userid' => $t, 'weekstart' => self::T,
            'periodend' => self::T + WEEKSECS, 'seconds' => 600, 'days' => 1, 'minseconds' => 3600, 'mindays' => 3,
            'met' => 0, 'timeclosed' => self::T + WEEKSECS]);
        $DB->insert_record('local_flowsupervisor_periodcourse', (object)['periodid' => $semana, 'courseid' => $this->c1->id,
            'seconds' => 500, 'required' => 0, 'evaluable' => 1, 'maxgap' => 0, 'met' => 1]);
        $DB->insert_record('local_flowsupervisor_minimum', (object)['scope' => 'user', 'instanceid' => $t,
            'minseconds' => 7200, 'mindays' => 2, 'timemodified' => self::T]);
        foreach ([0, (int)$this->c1->id, 999999] as $n => $courseid) {
            $DB->insert_record('local_flowsupervisor_day', (object)['userid' => $t, 'courseid' => $courseid,
                'day' => 20261116 + $n, 'daystart' => self::T + $n * DAYSECS, 'seconds' => 100 + $n, 'sessions' => 1]);
        }
        foreach ([0, (int)$this->c1->id] as $courseid) {
            $DB->insert_record('local_flowsupervisor_index', (object)['userid' => $t, 'courseid' => $courseid,
                'weekstart' => self::T, 'presencescore' => 50, 'responsescore' => 100, 'gradingscore' => null,
                'dynamicscore' => 0, 'wpresence' => 25, 'wresponse' => 35, 'wgrading' => 25, 'wdynamic' => 15,
                'score' => 63.33, 'light' => 'amber', 'timecreated' => self::T]);
        }
        $this->item($this->c1->id, $t, $t);
        $this->item($this->c2->id, (int)$this->tutor2->id, 0);
    }

    /**
     * A pending item of the learner.
     *
     * @param int $courseid
     * @param int $tutorid
     * @param int $closedby
     * @return void
     */
    private function item(int $courseid, int $tutorid, int $closedby): void {
        global $DB;
        $DB->insert_record('local_flowsupervisor_pending', (object)['type' => 'forum', 'courseid' => $courseid, 'cmid' => 0,
            'instanceid' => $courseid, 'itemid' => 1, 'learnerid' => $this->alumno->id, 'tutorid' => $tutorid,
            'timeopened' => self::T, 'deadline' => self::T + DAYSECS, 'timeclosed' => $closedby ? self::T + 3600 : 0,
            'closedby' => $closedby, 'seconds' => $closedby ? 3600 : 0, 'late' => 0]);
    }

    /**
     * Rows of a plugin table matching some conditions.
     *
     * @param string $tabla Without the plugin prefix.
     * @param array $donde
     * @return int
     */
    private function filas(string $tabla, array $donde = []): int {
        global $DB;
        return $DB->count_records('local_flowsupervisor_' . $tabla, $donde);
    }

    /**
     * Context ids of a user, sorted.
     *
     * @param \stdClass $usuario
     * @return int[]
     */
    private function contextos(\stdClass $usuario): array {
        $ids = array_map('intval', provider::get_contexts_for_userid((int)$usuario->id)->get_contextids());
        sort($ids);
        return $ids;
    }

    /**
     * Every table is declared, including the minimum exceptions of a tutor.
     *
     * @return void
     */
    public function test_get_metadata(): void {
        $tablas = [];
        foreach (provider::get_metadata(new collection('local_flowsupervisor'))->get_collection() as $item) {
            $tablas[] = $item->get_name();
        }
        foreach (['session', 'day', 'week', 'periodcourse', 'flag', 'pending', 'index', 'minimum', 'aidraft'] as $t) {
            $this->assertContains('local_flowsupervisor_' . $t, $tablas);
        }
        // The text of a draft goes to the AI provider through the AI subsystem of Moodle.
        $this->assertContains('core_ai', $tablas);
    }

    /**
     * Tutor-wide data and rows of deleted courses are in the system context; the rest in its course.
     *
     * @return void
     */
    public function test_get_contexts_for_userid(): void {
        $sistema = \context_system::instance()->id;
        $c1 = \context_course::instance($this->c1->id)->id;
        $c2 = \context_course::instance($this->c2->id)->id;

        $esperado = [$sistema, $c1];
        sort($esperado);
        $this->assertSame($esperado, $this->contextos($this->tutor));
        $esperado = [$c1, $c2];
        sort($esperado);
        $this->assertSame($esperado, $this->contextos($this->alumno));
        $this->assertSame([$c2], $this->contextos($this->tutor2));
        $this->assertSame([], $this->contextos($this->getDataGenerator()->create_user()));
    }

    /**
     * The export puts each row in its context.
     *
     * @return void
     */
    public function test_export_user_data(): void {
        $sistema = \context_system::instance();
        $c1 = \context_course::instance($this->c1->id);
        $this->export_context_data_for_user((int)$this->tutor->id, $sistema, 'local_flowsupervisor');
        $ruta = [get_string('pluginname', 'local_flowsupervisor')];
        $datos = writer::with_context($sistema)->get_data($ruta);
        $this->assertCount(1, $datos->sessions);
        $this->assertSame('192.0.2.1', $datos->sessions[0]->ip);
        $this->assertCount(1, $datos->flags);
        $this->assertCount(1, $datos->periods);
        $this->assertCount(1, $datos->periods[0]->courses);
        $this->assertEquals(2, $datos->minimum->mindays);
        $this->assertCount(2, $datos->days, 'Platform pages and the deleted course');
        $this->assertCount(1, $datos->index);

        $this->export_context_data_for_user((int)$this->tutor->id, $c1, 'local_flowsupervisor');
        $datos = writer::with_context($c1)->get_data($ruta);
        $this->assertCount(1, $datos->days);
        $this->assertCount(1, $datos->index);
        $this->assertCount(1, $datos->pending);
        $this->assertSame('tutor', $datos->pending[0]->role);

        writer::reset();
        $this->export_context_data_for_user((int)$this->alumno->id, $c1, 'local_flowsupervisor');
        $datos = writer::with_context($c1)->get_data($ruta);
        $this->assertSame('learner', $datos->pending[0]->role);
        $this->assertFalse(property_exists($datos, 'days'));
    }

    /**
     * Deleting a course context removes its rows only; the system context removes the tutor-wide ones.
     *
     * @return void
     */
    public function test_delete_data_for_all_users_in_context(): void {
        provider::delete_data_for_all_users_in_context(\context_course::instance($this->c1->id));
        $this->assertEquals(0, $this->filas('pending', ['courseid' => $this->c1->id]));
        $this->assertEquals(0, $this->filas('day', ['courseid' => $this->c1->id]));
        $this->assertEquals(0, $this->filas('index', ['courseid' => $this->c1->id]));
        $this->assertEquals(1, $this->filas('pending'));
        $this->assertEquals(1, $this->filas('session'));

        provider::delete_data_for_all_users_in_context(\context_system::instance());
        foreach (['session', 'flag', 'week', 'periodcourse', 'minimum', 'day', 'index'] as $tabla) {
            $this->assertEquals(0, $this->filas($tabla), $tabla);
        }
        $this->assertEquals(1, $this->filas('pending', ['courseid' => $this->c2->id]));
    }

    /**
     * A learner loses their items; a tutor loses their own data and is taken out of the learner's
     * items, which stay.
     *
     * @return void
     */
    public function test_delete_data_for_user(): void {
        $c1 = \context_course::instance($this->c1->id);
        $lista = new approved_contextlist($this->alumno, 'local_flowsupervisor', [$c1->id]);
        provider::delete_data_for_user($lista);
        $this->assertEquals(0, $this->filas('pending', ['courseid' => $this->c1->id]));
        $this->assertEquals(1, $this->filas('pending', ['courseid' => $this->c2->id]));

        $this->item($this->c1->id, (int)$this->tutor->id, (int)$this->tutor->id);
        $todos = $this->contextos($this->tutor);
        provider::delete_data_for_user(new approved_contextlist($this->tutor, 'local_flowsupervisor', $todos));
        foreach (['session', 'flag', 'week', 'periodcourse', 'minimum', 'day', 'index'] as $tabla) {
            $this->assertEquals(0, $this->filas($tabla), $tabla);
        }
        $this->assertEquals(1, $this->filas('pending', ['courseid' => $this->c1->id, 'tutorid' => 0, 'closedby' => 0]));
        $this->assertSame([], $this->contextos($this->tutor));
    }

    /**
     * Who has data in each context.
     *
     * @return void
     */
    public function test_get_users_in_context(): void {
        $casos = [
            [\context_system::instance(), [$this->tutor->id]],
            [\context_course::instance($this->c1->id), [$this->tutor->id, $this->alumno->id]],
            [\context_course::instance($this->c2->id), [$this->tutor2->id, $this->alumno->id]],
        ];
        foreach ($casos as [$contexto, $esperados]) {
            $lista = new userlist($contexto, 'local_flowsupervisor');
            provider::get_users_in_context($lista);
            $ids = array_map('intval', $lista->get_userids());
            sort($ids);
            $esperados = array_map('intval', $esperados);
            sort($esperados);
            $this->assertSame($esperados, $ids, $contexto->get_context_name());
        }
    }

    /**
     * Deleting some users of a context: the tutor's rows go and the learner's item loses its tutor;
     * then the learner's item goes.
     *
     * @return void
     */
    public function test_delete_data_for_users(): void {
        $c1 = \context_course::instance($this->c1->id);
        provider::delete_data_for_users(new approved_userlist($c1, 'local_flowsupervisor', [$this->tutor->id]));
        $this->assertEquals(0, $this->filas('day', ['courseid' => $this->c1->id]));
        $this->assertEquals(0, $this->filas('index', ['courseid' => $this->c1->id]));
        $this->assertEquals(1, $this->filas('pending', ['courseid' => $this->c1->id, 'tutorid' => 0, 'closedby' => 0]));
        $this->assertEquals(1, $this->filas('session'));

        provider::delete_data_for_users(new approved_userlist($c1, 'local_flowsupervisor', [$this->alumno->id]));
        $this->assertEquals(0, $this->filas('pending', ['courseid' => $this->c1->id]));

        $sistema = \context_system::instance();
        provider::delete_data_for_users(new approved_userlist($sistema, 'local_flowsupervisor', [$this->tutor->id]));
        $this->assertEquals(0, $this->filas('session'));
        $this->assertEquals(0, $this->filas('minimum'));
        $this->assertEquals(0, $this->filas('day'));
    }

    /**
     * An AI draft: exported in its course to the tutor who asked for it and to the learner it was
     * for, and deleted with either of them.
     *
     * @return void
     */
    public function test_ai_drafts(): void {
        global $DB;
        $c1 = \context_course::instance($this->c1->id);
        $fila = (object)['userid' => $this->tutor->id, 'courseid' => $this->c1->id, 'kind' => 'forum', 'itemid' => 1,
            'learnerid' => $this->alumno->id, 'drafthash' => str_repeat('a', 64), 'timecreated' => self::T,
            'timesent' => self::T + 60, 'sentid' => 5, 'edited' => 1];
        $DB->insert_record('local_flowsupervisor_aidraft', $fila);

        $ruta = [get_string('pluginname', 'local_flowsupervisor')];
        $this->export_context_data_for_user((int)$this->tutor->id, $c1, 'local_flowsupervisor');
        $datos = writer::with_context($c1)->get_data($ruta);
        $this->assertCount(1, $datos->aidrafts);
        $this->assertSame('tutor', $datos->aidrafts[0]->role);

        $lista = new userlist($c1, 'local_flowsupervisor');
        provider::get_users_in_context($lista);
        $this->assertContains((int)$this->tutor->id, array_map('intval', $lista->get_userids()));

        provider::delete_data_for_users(new approved_userlist($c1, 'local_flowsupervisor', [$this->alumno->id]));
        $this->assertEquals(0, $this->filas('aidraft'));

        $DB->insert_record('local_flowsupervisor_aidraft', $fila);
        provider::delete_data_for_user(new approved_contextlist($this->tutor, 'local_flowsupervisor', [$c1->id]));
        $this->assertEquals(0, $this->filas('aidraft'));

        $DB->insert_record('local_flowsupervisor_aidraft', $fila);
        provider::delete_data_for_all_users_in_context($c1);
        $this->assertEquals(0, $this->filas('aidraft'));
    }
}
