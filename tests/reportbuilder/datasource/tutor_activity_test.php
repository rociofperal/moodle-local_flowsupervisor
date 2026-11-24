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

namespace local_flowsupervisor\reportbuilder\datasource;

use core_reportbuilder\tests\core_reportbuilder_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the report builder source "Tutor activity" (phase 8).
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\reportbuilder\datasource\tutor_activity
 */
#[CoversClass(tutor_activity::class)]
final class tutor_activity_test extends core_reportbuilder_testcase {
    /** @var \stdClass */
    private $tutor;

    /** @var \stdClass */
    private $curso;

    /** @var int */
    private $lunes;

    /**
     * A tutor with a closed week, the index of that week for all their courses and for one course.
     *
     * @return void
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->tutor = $this->getDataGenerator()->create_user(['firstname' => 'Lucía', 'lastname' => 'Martín']);
        $this->curso = $this->getDataGenerator()->create_course(['fullname' => 'Gestión administrativa']);
        $this->lunes = make_timestamp(2026, 11, 16, 0, 0, 0, 'Europe/Madrid');
        $DB->insert_record('local_flowsupervisor_week', ['userid' => $this->tutor->id, 'weekstart' => $this->lunes,
            'periodend' => $this->lunes + WEEKSECS, 'seconds' => 7 * HOURSECS + 30 * MINSECS, 'days' => 3,
            'minseconds' => 5 * HOURSECS, 'mindays' => 2, 'met' => 1, 'timeclosed' => $this->lunes + WEEKSECS]);
        foreach ([0, (int)$this->curso->id] as $courseid) {
            $DB->insert_record('local_flowsupervisor_index', ['userid' => $this->tutor->id, 'courseid' => $courseid,
                'weekstart' => $this->lunes, 'presencescore' => 100, 'responsescore' => 60, 'gradingscore' => null,
                'dynamicscore' => 40, 'wpresence' => 25, 'wresponse' => 35, 'wgrading' => 25, 'wdynamic' => 15,
                'score' => 68.67, 'light' => 'amber', 'timecreated' => $this->lunes + WEEKSECS]);
        }
    }

    /**
     * The default report: the index for all the courses of each tutor, with the closed week.
     *
     * @return void
     */
    public function test_datasource_default(): void {
        $generador = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder');
        $informe = $generador->create_report(['name' => 'Tutores', 'source' => tutor_activity::class, 'default' => 1]);
        $contenido = $this->get_custom_report_content($informe->get('id'));
        $this->assertCount(1, $contenido);
        [$nombre, $curso, , $horas, $minimo, $cumple, $indice, $luz] = array_values($contenido[0]);
        $this->assertSame('Lucía Martín', $nombre);
        $this->assertEmpty($curso);
        $this->assertSame(format_float(7.5, 2), $horas);
        $this->assertSame(format_float(5, 2), $minimo);
        $this->assertSame(get_string('yes'), $cumple);
        $this->assertSame('69', $indice);
        $this->assertSame(get_string('light:amber', 'local_flowsupervisor'), $luz);
    }

    /**
     * With the condition off, one row per scope: all the courses and the one course.
     *
     * @return void
     */
    public function test_datasource_courses(): void {
        $generador = $this->getDataGenerator()->get_plugin_generator('core_reportbuilder');
        $informe = $generador->create_report(['name' => 'Tutores', 'source' => tutor_activity::class, 'default' => 0]);
        $generador->create_column(['reportid' => $informe->get('id'), 'uniqueidentifier' => 'course:fullname']);
        $generador->create_column(['reportid' => $informe->get('id'), 'uniqueidentifier' => 'tutor_index:presence']);
        $contenido = $this->get_custom_report_content($informe->get('id'));
        $this->assertCount(2, $contenido);
        $this->assertEqualsCanonicalizing(['', 'Gestión administrativa'], array_map(fn($f) => (string)reset($f), $contenido));
        $this->assertSame(['100', '100'], array_column(array_map('array_values', $contenido), 1));
    }

    /**
     * Only those who may see every tutor get the source.
     *
     * @return void
     */
    public function test_available(): void {
        $this->assertTrue(tutor_activity::is_available());
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertFalse(tutor_activity::is_available());
    }

    /**
     * Every column, aggregation and condition of the source works.
     *
     * @return void
     */
    public function test_stress_datasource(): void {
        $this->datasource_stress_test_columns(tutor_activity::class);
        $this->datasource_stress_test_columns_aggregation(tutor_activity::class);
        $this->datasource_stress_test_conditions(tutor_activity::class, 'tutor_index:score');
    }
}
