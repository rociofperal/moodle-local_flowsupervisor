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
 * Tests for the tutor map (phase 2): who tutors which course and group, running courses, load
 * against the 80-learner ratio, courses without a tutor and tutors who never entered.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\local\tutor_map
 */
#[CoversClass(tutor_map::class)]
final class tutor_map_test extends advanced_testcase {
    /** @var int Fixed "now" for every test: Wednesday 18 November 2026, 12:00 UTC. */
    private const AHORA = 1795003200;

    /**
     * A course running at AHORA.
     *
     * @param array $extra
     * @return \stdClass
     */
    private function curso(array $extra = []): \stdClass {
        return $this->getDataGenerator()->create_course($extra + [
            'startdate' => self::AHORA - 30 * DAYSECS,
            'enddate' => self::AHORA + 30 * DAYSECS,
        ]);
    }

    /**
     * Running courses: started, not finished, visible, never the front page.
     *
     * @return void
     */
    public function test_running_courses(): void {
        $this->resetAfterTest();
        $enmarcha = $this->curso();
        $sinfin = $this->curso(['enddate' => 0]);
        $terminado = $this->curso(['startdate' => self::AHORA - 90 * DAYSECS, 'enddate' => self::AHORA - DAYSECS]);
        $futuro = $this->curso(['startdate' => self::AHORA + DAYSECS, 'enddate' => self::AHORA + 90 * DAYSECS]);
        $oculto = $this->curso(['visible' => 0]);

        $ids = array_keys(tutor_map::running_courses(self::AHORA));
        sort($ids);
        $esperado = [(int)$enmarcha->id, (int)$sinfin->id];
        sort($esperado);
        $this->assertEquals($esperado, $ids);
        $this->assertNotContains((int)$terminado->id, $ids);
        $this->assertNotContains((int)$futuro->id, $ids);
        $this->assertNotContains((int)$oculto->id, $ids);
        $this->assertNotContains(SITEID, $ids);
    }

    /**
     * The key case of the specification: a learner in one course who tutors another is a tutor
     * only where they tutor, and their learner activity never makes them a tutor.
     *
     * @return void
     */
    public function test_learner_in_one_course_tutor_in_another(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $a = $this->curso();
        $b = $this->curso();
        $persona = $gen->create_user();
        $gen->enrol_user($persona->id, $a->id, 'student');
        $gen->enrol_user($persona->id, $b->id, 'editingteacher');
        $alumno = $gen->create_user();
        $gen->enrol_user($alumno->id, $b->id, 'student');

        $this->assertArrayNotHasKey((int)$persona->id, tutor_map::course_tutors((int)$a->id));
        $this->assertArrayHasKey((int)$persona->id, tutor_map::course_tutors((int)$b->id));

        $cursos = tutor_map::tutor_courses((int)$persona->id, self::AHORA);
        $this->assertEquals([(int)$b->id], array_keys($cursos));

        // As a tutor of B, their learners are B's learners, never themselves.
        $this->assertEquals([(int)$alumno->id], array_keys(tutor_map::learners((int)$persona->id, (int)$b->id)));
        // And A's teacher would see them as a learner of A.
        $profesora = $gen->create_user();
        $gen->enrol_user($profesora->id, $a->id, 'teacher');
        $this->assertEquals([(int)$persona->id], array_keys(tutor_map::learners((int)$profesora->id, (int)$a->id)));
    }

    /**
     * Only the roles in the tutorroles setting count; a role inherited from the category counts too.
     *
     * @return void
     */
    public function test_tutor_roles_setting_and_category_inheritance(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $categoria = $gen->create_category();
        $curso = $this->curso(['category' => $categoria->id]);
        $gestor = $gen->create_user();
        $gen->enrol_user($gestor->id, $curso->id, 'manager');
        $decategoria = $gen->create_user();
        $roleditor = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        role_assign($roleditor, $decategoria->id, \context_coursecat::instance($categoria->id)->id);

        $tutores = tutor_map::course_tutors((int)$curso->id);
        $this->assertArrayNotHasKey((int)$gestor->id, $tutores, 'manager is not a tutoring role by default');
        $this->assertArrayHasKey((int)$decategoria->id, $tutores, 'a category assignment is inherited');

        $rolgestor = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        set_config('tutorroles', $rolgestor, 'local_flowsupervisor');
        $tutores = tutor_map::course_tutors((int)$curso->id);
        $this->assertArrayHasKey((int)$gestor->id, $tutores);
        $this->assertArrayNotHasKey((int)$decategoria->id, $tutores);
    }

    /**
     * Separate groups: a tutor who belongs to groups only tutors those groups; a tutor in no group
     * tutors the whole course.
     *
     * @return void
     */
    public function test_separate_groups(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $curso = $this->curso(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $ga = $gen->create_group(['courseid' => $curso->id]);
        $gb = $gen->create_group(['courseid' => $curso->id]);
        $tutora = $gen->create_user();
        $tutorb = $gen->create_user();
        $coordinador = $gen->create_user();
        foreach ([$tutora, $tutorb, $coordinador] as $t) {
            $gen->enrol_user($t->id, $curso->id, 'editingteacher');
        }
        $gen->create_group_member(['groupid' => $ga->id, 'userid' => $tutora->id]);
        $gen->create_group_member(['groupid' => $gb->id, 'userid' => $tutorb->id]);
        $alumnos = [];
        foreach ([$ga, $ga, $gb] as $i => $g) {
            $alumnos[$i] = $gen->create_user();
            $gen->enrol_user($alumnos[$i]->id, $curso->id, 'student');
            $gen->create_group_member(['groupid' => $g->id, 'userid' => $alumnos[$i]->id]);
        }

        $dea = array_keys(tutor_map::learners((int)$tutora->id, (int)$curso->id));
        sort($dea);
        $esperado = [(int)$alumnos[0]->id, (int)$alumnos[1]->id];
        sort($esperado);
        $this->assertEquals($esperado, $dea);
        $this->assertEquals([(int)$alumnos[2]->id], array_keys(tutor_map::learners((int)$tutorb->id, (int)$curso->id)));
        $this->assertCount(3, tutor_map::learners((int)$coordinador->id, (int)$curso->id));

        // Without separate groups everybody tutors the whole course.
        $abierto = $this->curso();
        $gen->enrol_user($tutora->id, $abierto->id, 'editingteacher');
        $gen->enrol_user($alumnos[2]->id, $abierto->id, 'student');
        $this->assertCount(1, tutor_map::learners((int)$tutora->id, (int)$abierto->id));
    }

    /**
     * Only active enrolments count as learners.
     *
     * @return void
     */
    public function test_suspended_learners_do_not_count(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $curso = $this->curso();
        $tutor = $gen->create_user();
        $gen->enrol_user($tutor->id, $curso->id, 'teacher');
        $activo = $gen->create_user();
        $suspendido = $gen->create_user();
        $gen->enrol_user($activo->id, $curso->id, 'student');
        $gen->enrol_user($suspendido->id, $curso->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);

        $this->assertEquals([(int)$activo->id], array_keys(tutor_map::learners((int)$tutor->id, (int)$curso->id)));
    }

    /**
     * Load: distinct active learners across all the tutor's running courses, and the 80 ratio.
     *
     * @return void
     */
    public function test_load_and_ratio(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $a = $this->curso();
        $b = $this->curso();
        $terminado = $this->curso(['startdate' => self::AHORA - 90 * DAYSECS, 'enddate' => self::AHORA - DAYSECS]);
        $tutor = $gen->create_user();
        foreach ([$a, $b, $terminado] as $c) {
            $gen->enrol_user($tutor->id, $c->id, 'editingteacher');
        }
        $comun = $gen->create_user();
        $gen->enrol_user($comun->id, $a->id, 'student');
        $gen->enrol_user($comun->id, $b->id, 'student');
        $solob = $gen->create_user();
        $gen->enrol_user($solob->id, $b->id, 'student');
        $delterminado = $gen->create_user();
        $gen->enrol_user($delterminado->id, $terminado->id, 'student');

        // The learner in both courses counts once; the finished course does not count.
        $this->assertSame(2, tutor_map::load((int)$tutor->id, self::AHORA));
        $this->assertFalse(tutor_map::over_ratio((int)$tutor->id, self::AHORA));
        $this->assertSame(80, tutor_map::RATIO);
    }

    /**
     * Over 80 distinct learners is over the ratio.
     *
     * @return void
     */
    public function test_over_ratio(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $curso = $this->curso();
        $tutor = $gen->create_user();
        $gen->enrol_user($tutor->id, $curso->id, 'editingteacher');
        for ($i = 0; $i < tutor_map::RATIO + 1; $i++) {
            $gen->enrol_user($gen->create_user()->id, $curso->id, 'student');
        }
        $this->assertSame(81, tutor_map::load((int)$tutor->id, self::AHORA));
        $this->assertTrue(tutor_map::over_ratio((int)$tutor->id, self::AHORA));
    }

    /**
     * A running course with active learners and no tutor is reported; one with a tutor or without
     * learners is not.
     *
     * @return void
     */
    public function test_courses_without_tutor(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $huerfano = $this->curso();
        $gen->enrol_user($gen->create_user()->id, $huerfano->id, 'student');
        $atendido = $this->curso();
        $gen->enrol_user($gen->create_user()->id, $atendido->id, 'student');
        $gen->enrol_user($gen->create_user()->id, $atendido->id, 'teacher');
        $vacio = $this->curso();

        $ids = array_keys(tutor_map::courses_without_tutor(self::AHORA));
        $this->assertEquals([(int)$huerfano->id], $ids);
        $this->assertNotContains((int)$vacio->id, $ids);
    }

    /**
     * Tutors of a running course who never accessed it.
     *
     * @return void
     */
    public function test_tutors_never_accessed(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $curso = $this->curso();
        $nunca = $gen->create_user();
        $entro = $gen->create_user();
        $gen->enrol_user($nunca->id, $curso->id, 'editingteacher');
        $gen->enrol_user($entro->id, $curso->id, 'editingteacher');
        $DB->insert_record('user_lastaccess', ['userid' => $entro->id, 'courseid' => $curso->id, 'timeaccess' => self::AHORA - HOURSECS]);

        $filas = tutor_map::tutors_never_accessed(self::AHORA);
        $this->assertCount(1, $filas);
        $fila = reset($filas);
        $this->assertSame((int)$nunca->id, (int)$fila->userid);
        $this->assertSame((int)$curso->id, (int)$fila->courseid);
    }

    /**
     * The site-wide list of tutors with their running courses.
     *
     * @return void
     */
    public function test_all_tutors(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $a = $this->curso();
        $b = $this->curso();
        $t1 = $gen->create_user();
        $t2 = $gen->create_user();
        $gen->enrol_user($t1->id, $a->id, 'editingteacher');
        $gen->enrol_user($t1->id, $b->id, 'teacher');
        $gen->enrol_user($t2->id, $b->id, 'editingteacher');
        $gen->enrol_user($gen->create_user()->id, $a->id, 'student');

        $tutores = tutor_map::all_tutors(self::AHORA);
        $this->assertCount(2, $tutores);
        $this->assertEqualsCanonicalizing([(int)$a->id, (int)$b->id], $tutores[(int)$t1->id]);
        $this->assertEquals([(int)$b->id], $tutores[(int)$t2->id]);
    }
}
