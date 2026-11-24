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

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the quality index (phase 5): the four dimensions, the weights, the traffic light and the
 * weekly snapshot. The breakdown always adds up to the index.
 *
 * Site in Madrid. Week from Monday 16 to Sunday 22 November 2026, with no holidays.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\local\index
 */
#[CoversClass(index::class)]
final class index_test extends advanced_testcase {
    /** @var \stdClass */
    private $curso;

    /** @var \stdClass */
    private $tutor;

    /** @var \stdClass */
    private $alumno;

    /** @var int */
    private $lunes;

    /** @var int */
    private $finsemana;

    /**
     * Madrid, a fixed weekly minimum of 5 hours on 3 days, and a course with one tutor and one learner.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/Madrid', 'Europe/Madrid');
        set_config('region', 'MD', 'local_flowsupervisor');
        foreach (requirement::DEFAULTS as $clave => $valor) {
            set_config($clave, $valor, 'local_flowsupervisor');
        }
        holidays::reset();
        $gen = $this->getDataGenerator();
        $this->curso = $gen->create_course(['startdate' => $this->t(2026, 9, 1), 'enddate' => $this->t(2027, 6, 30)]);
        $this->tutor = $gen->create_user();
        $this->alumno = $gen->create_user();
        $gen->enrol_user($this->tutor->id, $this->curso->id, 'editingteacher');
        $gen->enrol_user($this->alumno->id, $this->curso->id, 'student');
        $this->lunes = $this->t(2026, 11, 16);
        $this->finsemana = $this->t(2026, 11, 23);
    }

    /**
     * A local time in Madrid.
     *
     * @param int $y
     * @param int $m
     * @param int $d
     * @param int $h
     * @return int
     */
    private function t(int $y, int $m, int $d, int $h = 0): int {
        return make_timestamp($y, $m, $d, $h, 0, 0, 'Europe/Madrid');
    }

    /**
     * Connection time of the tutor in the course on one day of the test week.
     *
     * @param int $dia Day of November 2026.
     * @param int $segundos
     * @return void
     */
    private function conexion(int $dia, int $segundos): void {
        global $DB;
        $DB->insert_record('local_flowsupervisor_day', (object)[
            'userid' => $this->tutor->id,
            'courseid' => $this->curso->id,
            'day' => (int)sprintf('202611%02d', $dia),
            'daystart' => $this->t(2026, 11, $dia),
            'seconds' => $segundos,
            'sessions' => 1,
        ]);
    }

    /**
     * A pending item of the test week, closed by the tutor or still open.
     *
     * @param string $tipo
     * @param int $abierto
     * @param int $plazo
     * @param int $cerrado 0 if still open.
     * @param bool $tarde
     * @return void
     */
    private function pendiente(string $tipo, int $abierto, int $plazo, int $cerrado = 0, bool $tarde = false): void {
        global $DB;
        static $n = 0;
        $n++;
        $DB->insert_record('local_flowsupervisor_pending', (object)[
            'type' => $tipo,
            'courseid' => $this->curso->id,
            'cmid' => 0,
            'instanceid' => 1000 + $n,
            'itemid' => $n,
            'learnerid' => $this->alumno->id,
            'tutorid' => $this->tutor->id,
            'timeopened' => $abierto,
            'deadline' => $plazo,
            'timeclosed' => $cerrado,
            'closedby' => $cerrado ? $this->tutor->id : 0,
            'seconds' => $cerrado ? $cerrado - $abierto : 0,
            'late' => (int)$tarde,
        ]);
    }

    /**
     * Sum of the contributions of a result.
     *
     * @param \stdClass $r
     * @return float
     */
    private function suma(\stdClass $r): float {
        return array_sum(array_map(fn($c) => (float)$c, $r->contributions));
    }

    /**
     * The index is the weighted mean of the dimensions that have data; a dimension without data gives
     * its weight to the others, and the contributions add up to the index.
     *
     * @return void
     */
    public function test_compose(): void {
        $r = index::compose(['presence' => 100, 'response' => 50, 'grading' => null, 'dynamic' => 0], index::weights());
        $this->assertEqualsWithDelta(4250 / 75, $r->index, 0.01);
        $this->assertEqualsWithDelta($r->index, $this->suma($r), 0.01);
        $this->assertNull($r->contributions['grading']);
        $this->assertSame(index::RED, $r->level);

        $r = index::compose(['presence' => 100, 'response' => 100, 'grading' => 60, 'dynamic' => 100], index::weights());
        $this->assertEqualsWithDelta(90, $r->index, 0.01);
        $this->assertSame(index::GREEN, $r->level);
        $this->assertEqualsWithDelta($r->index, $this->suma($r), 0.01);

        $r = index::compose(['presence' => 70, 'response' => 70, 'grading' => 70, 'dynamic' => 70], index::weights());
        $this->assertSame(index::AMBER, $r->level);

        $r = index::compose(['presence' => null, 'response' => null, 'grading' => null, 'dynamic' => null], index::weights());
        $this->assertNull($r->index);
        $this->assertSame('', $r->level);
    }

    /**
     * Weights and thresholds come from the settings.
     *
     * @return void
     */
    public function test_settings(): void {
        $this->assertSame(['presence' => 25, 'response' => 35, 'grading' => 25, 'dynamic' => 15], index::weights());
        set_config('weight_presence', 50, 'local_flowsupervisor');
        set_config('weight_dynamic', 0, 'local_flowsupervisor');
        set_config('green', 90, 'local_flowsupervisor');
        $pesos = index::weights();
        $this->assertSame(50, $pesos['presence']);
        $this->assertSame(0, $pesos['dynamic']);
        $r = index::compose(['presence' => 85, 'response' => 85, 'grading' => 85, 'dynamic' => 0], $pesos);
        $this->assertEqualsWithDelta(85, $r->index, 0.01);
        $this->assertSame(index::AMBER, $r->level);
    }

    /**
     * Presence: half for the hours against the minimum and half for the days, never above 100.
     *
     * @return void
     */
    public function test_presence(): void {
        $tutor = (int)$this->tutor->id;
        $this->assertSame(0.0, index::compute($tutor, 0, $this->lunes, $this->finsemana, $this->finsemana)->presence);

        $this->conexion(17, 9000);
        $r = index::compute($tutor, 0, $this->lunes, $this->finsemana, $this->finsemana);
        $this->assertEqualsWithDelta(50 * 0.5 + 50 / 3, $r->presence, 0.01);

        $this->conexion(18, 9000);
        $this->conexion(19, 9000);
        $r = index::compute($tutor, 0, $this->lunes, $this->finsemana, $this->finsemana);
        $this->assertEqualsWithDelta(100, $r->presence, 0.01);
        $this->assertEqualsWithDelta(100, index::compute($tutor, (int)$this->curso->id, $this->lunes, $this->finsemana,
            $this->finsemana)->presence, 0.01);
    }

    /**
     * Answers and grading: share of items answered on time among those already closed or overdue.
     * Items still in time are not judged yet; with nothing to judge the dimension has no data.
     *
     * @return void
     */
    public function test_response_and_grading(): void {
        $lunes = $this->lunes;
        $fin = $this->finsemana;
        foreach ([1, 2, 3] as $i) {
            $this->pendiente(pending::FORUM, $lunes + $i * HOURSECS, $fin + DAYSECS, $lunes + DAYSECS);
        }
        $this->pendiente(pending::MESSAGE, $lunes + HOURSECS, $lunes + DAYSECS, $lunes + 3 * DAYSECS, true);
        $this->pendiente(pending::MESSAGE, $fin - HOURSECS, $fin + 2 * DAYSECS);
        $this->pendiente(pending::ASSIGN, $lunes + HOURSECS, $lunes + 7 * DAYSECS);

        $r = index::compute((int)$this->tutor->id, (int)$this->curso->id, $lunes, $fin, $fin);
        $this->assertEqualsWithDelta(75, $r->response, 0.01);
        $this->assertNull($r->grading);

        $r = index::compute((int)$this->tutor->id, (int)$this->curso->id, $lunes, $fin, $fin + DAYSECS);
        $this->assertEqualsWithDelta(0, $r->grading, 0.01);
        $this->assertEqualsWithDelta($r->index, $this->suma($r), 0.01);
    }

    /**
     * Engagement: discussions the tutor starts and messages they send on their own, not as a reply to
     * the learner, against the weekly target per course.
     *
     * @return void
     */
    public function test_dynamic(): void {
        global $DB;
        $tutor = (int)$this->tutor->id;
        $curso = (int)$this->curso->id;
        $this->assertSame(0.0, index::compute($tutor, $curso, $this->lunes, $this->finsemana, $this->finsemana)->dynamic);

        $gen = $this->getDataGenerator();
        $foro = $gen->create_module('forum', ['course' => $curso]);
        $discusion = $gen->get_plugin_generator('mod_forum')->create_discussion(
            ['course' => $curso, 'forum' => $foro->id, 'userid' => $tutor]
        );
        $DB->set_field('forum_posts', 'created', $this->t(2026, 11, 17, 10), ['discussion' => $discusion->id]);
        $this->assertEqualsWithDelta(100, index::compute($tutor, $curso, $this->lunes, $this->finsemana,
            $this->finsemana)->dynamic, 0.01);

        set_config('dynamictarget', 2, 'local_flowsupervisor');
        $this->assertEqualsWithDelta(50, index::compute($tutor, $curso, $this->lunes, $this->finsemana,
            $this->finsemana)->dynamic, 0.01);

        $conv = \core_message\api::create_conversation(
            \core_message\api::MESSAGE_CONVERSATION_TYPE_INDIVIDUAL,
            [$this->alumno->id, $tutor]
        );
        $mensaje = function (int $de, int $cuando) use ($DB, $conv) {
            $DB->insert_record('messages', (object)[
                'useridfrom' => $de, 'conversationid' => $conv->id, 'subject' => '', 'fullmessage' => 'x',
                'fullmessageformat' => FORMAT_PLAIN, 'fullmessagehtml' => '', 'smallmessage' => 'x', 'timecreated' => $cuando,
            ]);
        };
        $mensaje((int)$this->alumno->id, $this->t(2026, 11, 18, 9));
        $mensaje($tutor, $this->t(2026, 11, 18, 10));
        $this->assertEqualsWithDelta(50, index::compute($tutor, $curso, $this->lunes, $this->finsemana,
            $this->finsemana)->dynamic, 0.01);

        $mensaje($tutor, $this->t(2026, 11, 20, 10));
        $this->assertEqualsWithDelta(100, index::compute($tutor, $curso, $this->lunes, $this->finsemana,
            $this->finsemana)->dynamic, 0.01);
    }

    /**
     * The weekly snapshot keeps one row per tutor for all their courses and one per course, with the
     * weights used; it never changes once written and never covers weeks before tracking started.
     *
     * @return void
     */
    public function test_snapshot(): void {
        global $DB;
        set_config('trackingsince', $this->t(2026, 11, 1), 'local_flowsupervisor');
        $this->conexion(17, 9000);
        $ahora = $this->t(2026, 11, 24, 3);

        $this->assertGreaterThan(0, index::snapshot_finished_weeks($ahora));
        $filas = $DB->get_records('local_flowsupervisor_index', ['userid' => $this->tutor->id, 'weekstart' => $this->lunes]);
        $this->assertCount(2, $filas);
        $cursos = array_map(fn($f) => (int)$f->courseid, array_values($filas));
        sort($cursos);
        $this->assertSame([0, (int)$this->curso->id], $cursos);
        foreach ($filas as $fila) {
            $r = index::from_record($fila);
            $this->assertEqualsWithDelta((float)$fila->score, $this->suma($r), 0.01);
            $this->assertSame(25, (int)$fila->wpresence);
        }

        $antes = $DB->count_records('local_flowsupervisor_index');
        $this->conexion(18, 9000);
        $this->assertSame(0, index::snapshot_finished_weeks($ahora));
        $this->assertSame($antes, $DB->count_records('local_flowsupervisor_index'));
        $this->assertFalse($DB->record_exists_select('local_flowsupervisor_index', 'weekstart < ?', [$this->t(2026, 11, 1)]));
    }
}
