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
 * Tests for the dedication rules chosen in the set-up wizard: fixed hours, a percentage of the
 * course hours, minutes per learner, the control period, the frequency of connection and whether
 * platform pages count. Times in Europe/Madrid.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\local\requirement
 * @covers     \local_flowsupervisor\local\course_hours
 */
#[CoversClass(requirement::class)]
#[CoversClass(course_hours::class)]
final class requirement_test extends advanced_testcase {
    /** @var int Monday 16 November 2026, 00:00 Europe/Madrid. */
    private const LUNES = 1794783600;

    /** @var int Wednesday 18 November 2026, 10:00 Europe/Madrid. */
    private const MIERCOLES = 1794992400;

    /** @var int Monday 23 November 2026, 00:00 Europe/Madrid. */
    private const LUNES_SIGUIENTE = 1795388400;

    /**
     * Madrid, and only the rules each test switches on.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/Madrid', 'Europe/Madrid');
        set_config('trackingsince', self::LUNES - 60 * DAYSECS, 'local_flowsupervisor');
        foreach (['rule_fixed' => 0, 'rule_percent' => 0, 'rule_perlearner' => 0, 'mindays' => 0, 'maxgapdays' => 0] as $k => $v) {
            set_config($k, $v, 'local_flowsupervisor');
        }
    }

    /**
     * A course from a Monday, so many weeks long, tutored by a new user.
     *
     * @param int $semanas
     * @param float|null $horas Course hours, or null to leave the field empty.
     * @param int $alumnos
     * @return array{0:\stdClass,1:\stdClass} course, tutor
     */
    private function curso(int $semanas, ?float $horas, int $alumnos = 0): array {
        $gen = $this->getDataGenerator();
        $curso = $gen->create_course(['startdate' => self::LUNES, 'enddate' => self::LUNES + $semanas * WEEKSECS]);
        if ($horas !== null) {
            course_hours::set((int)$curso->id, $horas);
        }
        $tutor = $gen->create_user();
        $gen->enrol_user($tutor->id, $curso->id, 'editingteacher');
        for ($i = 0; $i < $alumnos; $i++) {
            $gen->enrol_user($gen->create_user()->id, $curso->id, 'student');
        }
        return [$curso, $tutor];
    }

    /**
     * The course field is created on install and read back.
     *
     * @return void
     */
    public function test_course_hours_field(): void {
        global $DB;
        $this->assertTrue($DB->record_exists('customfield_field', ['shortname' => course_hours::FIELD]));
        $curso = $this->getDataGenerator()->create_course();
        $this->assertNull(course_hours::get((int)$curso->id));
        course_hours::set((int)$curso->id, 300);
        $this->assertSame(300.0, course_hours::get((int)$curso->id));
    }

    /**
     * Percentage of the course hours: 15 % of a 300-hour course over 10 weeks is 4.5 hours a week.
     *
     * @return void
     */
    public function test_percent_of_course_hours(): void {
        set_config('rule_percent', 1, 'local_flowsupervisor');
        set_config('percent', 15, 'local_flowsupervisor');
        [$curso, $tutor] = $this->curso(10, 300);

        $r = requirement::for_period((int)$tutor->id, self::LUNES, self::LUNES_SIGUIENTE);
        $this->assertSame(16200, $r->minseconds);
        $this->assertSame(16200, $r->courses[(int)$curso->id]->required);
        $this->assertTrue($r->courses[(int)$curso->id]->evaluable);

        // A short course weighs less: 30 hours over 2 weeks at 15 % is 2.25 hours a week.
        [$corto, $tutor2] = $this->curso(2, 30);
        $this->assertSame(8100, requirement::for_period((int)$tutor2->id, self::LUNES, self::LUNES_SIGUIENTE)->minseconds);
    }

    /**
     * A course without hours cannot be evaluated by percentage, and is listed to be fixed.
     *
     * @return void
     */
    public function test_course_without_hours(): void {
        set_config('rule_percent', 1, 'local_flowsupervisor');
        set_config('percent', 15, 'local_flowsupervisor');
        [$sinhoras, $tutor] = $this->curso(10, null);
        [$conhoras] = $this->curso(10, 100);

        $r = requirement::for_period((int)$tutor->id, self::LUNES, self::LUNES_SIGUIENTE);
        $this->assertFalse($r->courses[(int)$sinhoras->id]->evaluable);
        $this->assertSame(0, $r->minseconds);
        $ids = array_keys(requirement::courses_without_hours(self::MIERCOLES));
        $this->assertContains((int)$sinhoras->id, $ids);
        $this->assertNotContains((int)$conhoras->id, $ids);

        // Without the percentage rule nobody needs the hours.
        set_config('rule_percent', 0, 'local_flowsupervisor');
        $this->assertSame([], requirement::courses_without_hours(self::MIERCOLES));
    }

    /**
     * Minutes per learner and week scale with the tutor's learners.
     *
     * @return void
     */
    public function test_minutes_per_learner(): void {
        set_config('rule_perlearner', 1, 'local_flowsupervisor');
        set_config('learnerminutes', 3, 'local_flowsupervisor');
        [$curso, $tutor] = $this->curso(10, null, 10);
        $r = requirement::for_period((int)$tutor->id, self::LUNES, self::LUNES_SIGUIENTE);
        $this->assertSame(1800, $r->minseconds);
        $this->assertSame(1800, $r->courses[(int)$curso->id]->required);
    }

    /**
     * The rules add up: fixed hours for the tutor plus what each course asks.
     *
     * @return void
     */
    public function test_rules_add_up(): void {
        set_config('rule_fixed', 1, 'local_flowsupervisor');
        set_config('minhours', 2, 'local_flowsupervisor');
        set_config('rule_percent', 1, 'local_flowsupervisor');
        set_config('percent', 15, 'local_flowsupervisor');
        set_config('rule_perlearner', 1, 'local_flowsupervisor');
        set_config('learnerminutes', 3, 'local_flowsupervisor');
        [$curso, $tutor] = $this->curso(10, 300, 10);

        $r = requirement::for_period((int)$tutor->id, self::LUNES, self::LUNES_SIGUIENTE);
        $this->assertSame(7200, $r->fixedseconds);
        $this->assertSame(16200 + 1800, $r->courses[(int)$curso->id]->required);
        $this->assertSame(7200 + 16200 + 1800, $r->minseconds);
    }

    /**
     * Only the part of the period inside the course dates counts for that course.
     *
     * @return void
     */
    public function test_course_ending_inside_the_period(): void {
        set_config('rule_percent', 1, 'local_flowsupervisor');
        set_config('percent', 10, 'local_flowsupervisor');
        $gen = $this->getDataGenerator();
        // 70 hours over 7 days from Monday to the next Monday at 10 %: 7 hours over 1 week.
        $curso = $gen->create_course(['startdate' => self::LUNES - 4 * DAYSECS, 'enddate' => self::LUNES + 3 * DAYSECS]);
        course_hours::set((int)$curso->id, 70);
        $tutor = $gen->create_user();
        $gen->enrol_user($tutor->id, $curso->id, 'editingteacher');

        // Only Monday to Thursday of this week fall inside the course: 3 of its 7 days.
        $r = requirement::for_period((int)$tutor->id, self::LUNES, self::LUNES_SIGUIENTE);
        $this->assertSame(3 * HOURSECS, $r->courses[(int)$curso->id]->required);
    }

    /**
     * Closing a period stores the result of each course, and platform time counts only if the
     * setting says so.
     *
     * @return void
     */
    public function test_close_period_per_course_and_platform_time(): void {
        global $DB;
        set_config('rule_percent', 1, 'local_flowsupervisor');
        set_config('percent', 15, 'local_flowsupervisor');
        [$curso, $tutor] = $this->curso(10, 300);
        $t = self::MIERCOLES;
        for ($i = 0; $i <= 180; $i++) {
            hours::beat((int)$tutor->id, (int)$curso->id, '10.0.0.1', $t + 60 * $i);
        }
        for ($i = 1; $i <= 90; $i++) {
            hours::beat((int)$tutor->id, 0, '10.0.0.1', $t + 10800 + 60 * $i);
        }
        // 3 hours in the course and 1.5 on platform pages; the course asks 4.5 hours.
        set_config('countplatform', 0, 'local_flowsupervisor');
        $semana = hours::close_week((int)$tutor->id, self::LUNES);
        $this->assertSame(10800, (int)$semana->seconds);
        $this->assertSame(0, (int)$semana->met);
        $fila = $DB->get_record('local_flowsupervisor_periodcourse', ['periodid' => $semana->id, 'courseid' => $curso->id]);
        $this->assertSame(10800, (int)$fila->seconds);
        $this->assertSame(16200, (int)$fila->required);
        $this->assertSame(0, (int)$fila->met);

        // Counting platform pages, the total reaches 4.5 hours; the course alone still does not.
        $DB->delete_records('local_flowsupervisor_week');
        $DB->delete_records('local_flowsupervisor_periodcourse');
        set_config('countplatform', 1, 'local_flowsupervisor');
        $semana = hours::close_week((int)$tutor->id, self::LUNES);
        $this->assertSame(16200, (int)$semana->seconds);
        $this->assertSame(1, (int)$semana->met);
    }

    /**
     * Monthly period: from the first to the last day of the local month.
     *
     * @return void
     */
    public function test_month_period(): void {
        set_config('period', 'month', 'local_flowsupervisor');
        [$inicio, $fin] = requirement::period_bounds(self::MIERCOLES);
        $this->assertSame(make_timestamp(2026, 11, 1, 0, 0, 0, 'Europe/Madrid'), $inicio);
        $this->assertSame(make_timestamp(2026, 12, 1, 0, 0, 0, 'Europe/Madrid'), $fin);

        set_config('period', 'week', 'local_flowsupervisor');
        $this->assertSame([self::LUNES, self::LUNES_SIGUIENTE], requirement::period_bounds(self::MIERCOLES));
    }

    /**
     * Fixed hours and minimum days are per week: a month asks for them in proportion to its weeks.
     *
     * @return void
     */
    public function test_month_scales_weekly_values(): void {
        set_config('rule_fixed', 1, 'local_flowsupervisor');
        set_config('minhours', 7, 'local_flowsupervisor');
        set_config('mindays', 3, 'local_flowsupervisor');
        $tutor = $this->getDataGenerator()->create_user();
        // November 2026 has 30 days: 30/7 weeks.
        [$inicio, $fin] = [mktime(0, 0, 0, 11, 1, 2026), mktime(0, 0, 0, 12, 1, 2026)];
        $r = requirement::for_period((int)$tutor->id, $inicio, $fin);
        $this->assertSame((int)round(7 * HOURSECS * 30 / 7), $r->minseconds);
        $this->assertSame((int)round(3 * 30 / 7), $r->mindays);
    }

    /**
     * Longest run of working days without entering a course, inside the period and the course dates.
     *
     * @return void
     */
    public function test_longest_gap_in_working_days(): void {
        [$curso, $tutor] = $this->curso(10, null, 1);
        // Enters on Monday and on Friday: Tuesday, Wednesday and Thursday without entering.
        hours::beat((int)$tutor->id, (int)$curso->id, '10.0.0.1', self::LUNES + 9 * HOURSECS);
        hours::beat((int)$tutor->id, (int)$curso->id, '10.0.0.1', self::LUNES + 4 * DAYSECS + 9 * HOURSECS);
        $this->assertSame(3, requirement::longest_gap((int)$tutor->id, (int)$curso->id, self::LUNES, self::LUNES_SIGUIENTE));

        // A week with no entry at all: five working days.
        [$otro, $tutor2] = $this->curso(10, null, 1);
        $this->assertSame(5, requirement::longest_gap((int)$tutor2->id, (int)$otro->id, self::LUNES, self::LUNES_SIGUIENTE));
    }

    /**
     * With a maximum of working days without entering, a longer gap fails the course in the period.
     *
     * @return void
     */
    public function test_max_gap_rule(): void {
        global $DB;
        set_config('maxgapdays', 2, 'local_flowsupervisor');
        [$curso, $tutor] = $this->curso(10, null, 1);
        hours::beat((int)$tutor->id, (int)$curso->id, '10.0.0.1', self::LUNES + 9 * HOURSECS);
        hours::beat((int)$tutor->id, (int)$curso->id, '10.0.0.1', self::LUNES + 4 * DAYSECS + 9 * HOURSECS);
        $semana = hours::close_week((int)$tutor->id, self::LUNES);
        $fila = $DB->get_record('local_flowsupervisor_periodcourse', ['periodid' => $semana->id, 'courseid' => $curso->id]);
        $this->assertSame(3, (int)$fila->maxgap);
        $this->assertSame(0, (int)$fila->met);
        $this->assertSame(0, (int)$semana->met);
    }

    /**
     * The templates decided by FormaFlow on 23 November 2026.
     *
     * @return void
     */
    public function test_presets(): void {
        $cert = requirement::PRESETS['certificados'];
        $this->assertSame(
            ['1', '30', '0', '0'],
            [$cert['rule_perlearner'], $cert['learnerminutes'], $cert['rule_fixed'], $cert['rule_percent']]
        );

        $fundae = requirement::PRESETS['fundae'];
        $this->assertSame(
            ['1', '25', '2', '0', '0'],
            [$fundae['rule_percent'], $fundae['percent'], $fundae['mindays'], $fundae['rule_fixed'], $fundae['rule_perlearner']]
        );

        $privada = requirement::PRESETS['privada'];
        $this->assertSame(['1', '2', '1', '0', '0', 'week'], [
            $privada['rule_fixed'], $privada['minhours'], $privada['mindays'],
            $privada['rule_percent'], $privada['rule_perlearner'], $privada['period'],
        ]);

        // Every template fills every rule setting, so loading one never mixes with old answers.
        foreach (requirement::PRESETS as $nombre => $valores) {
            $this->assertSame([], array_diff(array_keys(requirement::DEFAULTS), array_keys($valores)), $nombre);
        }

        // 30 minutes per learner and week is 10 hours a week for 20 learners.
        foreach ($cert as $clave => $valor) {
            set_config($clave, $valor, 'local_flowsupervisor');
        }
        $gen = $this->getDataGenerator();
        $curso = $gen->create_course(['startdate' => self::LUNES, 'enddate' => self::LUNES + 10 * WEEKSECS]);
        $tutor = $gen->create_user();
        $gen->enrol_user($tutor->id, $curso->id, 'editingteacher');
        for ($i = 0; $i < 20; $i++) {
            $gen->enrol_user($gen->create_user()->id, $curso->id, 'student');
        }
        $this->assertSame(10 * HOURSECS, requirement::for_period((int)$tutor->id, self::LUNES, self::LUNES_SIGUIENTE)->minseconds);
    }
}
