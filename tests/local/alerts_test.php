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
 * Tests for the alerts (phase 7): to the tutor halfway to the deadline and on Thursday if the week
 * is behind; to coordination when a deadline passes, a tutor stops entering a course, a course has
 * no tutor, and on Monday a summary. Never outside working hours, and never twice.
 *
 * Site in Madrid. Week from Monday 16 to Sunday 22 November 2026, with no holidays; Tuesday 8
 * December 2026 is a holiday in Madrid.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\local\alerts
 */
#[CoversClass(alerts::class)]
final class alerts_test extends advanced_testcase {
    /** @var \stdClass */
    private $cat;

    /** @var \stdClass */
    private $curso;

    /** @var \stdClass */
    private $tutor;

    /** @var \stdClass */
    private $alumno;

    /** @var \stdClass */
    private $coord;

    /**
     * Madrid; a course with a tutor and a learner in a category with a coordinator.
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
        $this->cat = $gen->create_category();
        $this->curso = $gen->create_course(['category' => $this->cat->id, 'startdate' => $this->t(2026, 9, 1),
            'enddate' => $this->t(2027, 6, 30)]);
        $this->tutor = $gen->create_user();
        $this->alumno = $gen->create_user();
        $this->coord = $gen->create_user();
        $gen->enrol_user($this->tutor->id, $this->curso->id, 'editingteacher');
        $gen->enrol_user($this->alumno->id, $this->curso->id, 'student');
        $rol = $gen->create_role();
        assign_capability('local/flowsupervisor:receivealerts', CAP_ALLOW, $rol, \context_system::instance()->id);
        role_assign($rol, $this->coord->id, \context_coursecat::instance($this->cat->id)->id);
        set_config('trackingsince', $this->t(2026, 9, 1), 'local_flowsupervisor');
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
     * Connection of the tutor in the course on a day.
     *
     * @param int $momento
     * @return void
     */
    private function conexion(int $momento): void {
        global $DB;
        $DB->insert_record('local_flowsupervisor_day', (object)[
            'userid' => $this->tutor->id, 'courseid' => $this->curso->id, 'day' => hours::day_key($momento),
            'daystart' => hours::day_start($momento), 'seconds' => 3 * HOURSECS, 'sessions' => 1,
        ]);
    }

    /**
     * Messages sent to one person.
     *
     * @param \stdClass[] $mensajes
     * @param \stdClass $usuario
     * @param string $tipo Provider name.
     * @return \stdClass[]
     */
    private function para(array $mensajes, \stdClass $usuario, string $tipo): array {
        return array_values(array_filter($mensajes, fn($m) => (int)$m->useridto === (int)$usuario->id
            && $m->eventtype === $tipo));
    }

    /**
     * Alerts go out only on working days that are not holidays, inside the alert hours.
     *
     * @return void
     */
    public function test_in_hours(): void {
        $this->assertTrue(alerts::in_hours($this->t(2026, 11, 16, 10)));
        $this->assertFalse(alerts::in_hours($this->t(2026, 11, 16, 8)));
        $this->assertFalse(alerts::in_hours($this->t(2026, 11, 16, 19)));
        $this->assertFalse(alerts::in_hours($this->t(2026, 11, 21, 10)));
        $this->assertFalse(alerts::in_hours($this->t(2026, 12, 8, 10)));
        set_config('alertfrom', 7, 'local_flowsupervisor');
        $this->assertTrue(alerts::in_hours($this->t(2026, 11, 16, 8)));
    }

    /**
     * A question waiting half the deadline: one reminder to its tutor, never repeated, and none
     * outside working hours.
     *
     * @return void
     */
    public function test_tutor_reminder(): void {
        $this->conexion($this->t(2026, 11, 16, 9));
        $this->conexion($this->t(2026, 11, 17, 9));
        $this->conexion($this->t(2026, 11, 18, 9));
        pending::open(pending::FORUM, (int)$this->curso->id, 0, 51, (int)$this->alumno->id, 1, $this->t(2026, 11, 16, 9));

        $sink = $this->redirectMessages();
        alerts::run($this->t(2026, 11, 17, 7));
        $this->assertCount(0, $sink->get_messages());

        alerts::run($this->t(2026, 11, 17, 10));
        $mios = $this->para($sink->get_messages(), $this->tutor, 'tutorreminder');
        $this->assertCount(1, $mios);
        $this->assertStringContainsString('51', $mios[0]->contexturl);

        $sink->clear();
        alerts::run($this->t(2026, 11, 17, 11));
        $this->assertCount(0, $this->para($sink->get_messages(), $this->tutor, 'tutorreminder'));
    }

    /**
     * On Thursday, a tutor behind the weekly minimum gets one reminder with what is missing.
     *
     * @return void
     */
    public function test_thursday(): void {
        $sink = $this->redirectMessages();
        alerts::run($this->t(2026, 11, 18, 10));
        $this->assertCount(0, $this->para($sink->get_messages(), $this->tutor, 'tutorreminder'));

        alerts::run($this->t(2026, 11, 19, 10));
        $mios = $this->para($sink->get_messages(), $this->tutor, 'tutorreminder');
        $this->assertCount(1, $mios);
        $this->assertStringContainsString('5 h', $mios[0]->fullmessage);

        set_config('alertstutor', 0, 'local_flowsupervisor');
        $sink->clear();
        alerts::run($this->t(2026, 11, 26, 10));
        $this->assertCount(0, $this->para($sink->get_messages(), $this->tutor, 'tutorreminder'));
    }

    /**
     * Coordination hears once about a deadline passed, a tutor who stopped entering a course and a
     * course with learners and no tutor; the tutor gets none of these.
     *
     * @return void
     */
    public function test_coordination(): void {
        $gen = $this->getDataGenerator();
        pending::open(pending::FORUM, (int)$this->curso->id, 0, 61, (int)$this->alumno->id, 1, $this->t(2026, 11, 16, 9));
        $huerfano = $gen->create_course(['category' => $this->cat->id, 'startdate' => $this->t(2026, 9, 1),
            'fullname' => 'Curso sin tutor']);
        $gen->enrol_user($gen->create_user()->id, $huerfano->id, 'student');
        $this->conexion($this->t(2026, 11, 10, 10));

        $sink = $this->redirectMessages();
        alerts::run($this->t(2026, 11, 19, 10));
        $aviso = $this->para($sink->get_messages(), $this->coord, 'coordination');
        $this->assertCount(1, $aviso);
        $texto = $aviso[0]->fullmessage;
        $this->assertStringContainsString(fullname($this->tutor), $texto);
        $this->assertStringContainsString('Curso sin tutor', $texto);
        $this->assertCount(0, $this->para($sink->get_messages(), $this->tutor, 'coordination'));

        $sink->clear();
        alerts::run($this->t(2026, 11, 19, 12));
        $this->assertCount(0, $this->para($sink->get_messages(), $this->coord, 'coordination'));
    }

    /**
     * On Monday, coordination gets the summary of the past week once.
     *
     * @return void
     */
    public function test_monday_summary(): void {
        $sink = $this->redirectMessages();
        alerts::run($this->t(2026, 11, 23, 10));
        $resumen = $this->para($sink->get_messages(), $this->coord, 'weeklysummary');
        $this->assertCount(1, $resumen);
        $this->assertStringContainsString('/local/flowsupervisor/index.php', $resumen[0]->contexturl);

        $sink->clear();
        alerts::run($this->t(2026, 11, 23, 11));
        $this->assertCount(0, $this->para($sink->get_messages(), $this->coord, 'weeklysummary'));
    }

    /**
     * Working days in a row without entering a course, counted back from yesterday.
     *
     * @return void
     */
    public function test_days_away(): void {
        $this->conexion($this->t(2026, 11, 10, 10));
        $this->assertSame(6, alerts::days_away((int)$this->tutor->id, (int)$this->curso->id, $this->t(2026, 11, 19, 10)));
        $this->conexion($this->t(2026, 11, 18, 10));
        $this->assertSame(0, alerts::days_away((int)$this->tutor->id, (int)$this->curso->id, $this->t(2026, 11, 19, 10)));
    }
}
