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
use local_flowsupervisor\output\course_view;
use local_flowsupervisor\output\helper;
use local_flowsupervisor\output\panel;
use local_flowsupervisor\output\tutor_record;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the screens (phase 6): who sees which tutors, the row of the panel, the pending items
 * of a tutor and the three templates rendered with real data.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\local\report
 */
#[CoversClass(report::class)]
final class report_test extends advanced_testcase {
    /** @var \stdClass */
    private $cat;

    /** @var \stdClass */
    private $otra;

    /** @var \stdClass */
    private $curso;

    /** @var \stdClass */
    private $tutor;

    /** @var \stdClass */
    private $alumno;

    /** @var int */
    private $ahora;

    /**
     * Two categories; a running course in the first one with a tutor and a learner.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/Madrid', 'Europe/Madrid');
        foreach (requirement::DEFAULTS as $clave => $valor) {
            set_config($clave, $valor, 'local_flowsupervisor');
        }
        set_config('ownactivity', 1, 'local_flowsupervisor');
        $gen = $this->getDataGenerator();
        $this->ahora = make_timestamp(2026, 11, 25, 12, 0, 0, 'Europe/Madrid');
        $this->cat = $gen->create_category();
        $this->otra = $gen->create_category();
        $this->tutor = $gen->create_user(['firstname' => 'Isabel', 'lastname' => 'Sanz']);
        $this->alumno = $gen->create_user(['firstname' => 'Carmen', 'lastname' => 'Ortega']);
        $this->curso = $gen->create_course(['category' => $this->cat->id, 'startdate' => $this->ahora - 60 * DAYSECS,
            'enddate' => $this->ahora + 60 * DAYSECS]);
        $gen->enrol_user($this->tutor->id, $this->curso->id, 'editingteacher');
        $gen->enrol_user($this->alumno->id, $this->curso->id, 'student');
    }

    /**
     * A pending item of the learner in the course.
     *
     * @param string $tipo
     * @param int $abierto
     * @param int $instancia
     * @return void
     */
    private function pendiente(string $tipo, int $abierto, int $instancia): void {
        pending::open($tipo, (int)$this->curso->id, 0, $instancia, (int)$this->alumno->id, $instancia, $abierto);
    }

    /**
     * Managers see every category; a coordinator only the category where they hold the role; anyone
     * else none.
     *
     * @return void
     */
    public function test_allowed_categories(): void {
        $gen = $this->getDataGenerator();
        $admin = get_admin();
        $this->assertNull(report::allowed_categories((int)$admin->id));

        $coord = $gen->create_user();
        $rol = $gen->create_role();
        assign_capability('local/flowsupervisor:viewcategory', CAP_ALLOW, $rol, \context_system::instance()->id);
        role_assign($rol, $coord->id, \context_coursecat::instance($this->cat->id)->id);
        $this->assertSame([(int)$this->cat->id], report::allowed_categories((int)$coord->id));
        $this->assertTrue(report::can_view_tutor((int)$coord->id, (int)$this->tutor->id, $this->ahora));

        $nadie = $gen->create_user();
        $this->assertSame([], report::allowed_categories((int)$nadie->id));
        $this->assertFalse(report::can_view_tutor((int)$nadie->id, (int)$this->tutor->id, $this->ahora));

        $this->assertArrayHasKey((int)$this->tutor->id, report::tutors($this->ahora, [(int)$this->cat->id]));
        $this->assertSame([], report::tutors($this->ahora, [(int)$this->otra->id]));
    }

    /**
     * The row of a tutor: learners, hours of this week, pending items split by kind and overdue, and
     * whether they are also a learner somewhere.
     *
     * @return void
     */
    public function test_tutor_row(): void {
        $this->pendiente(pending::FORUM, $this->ahora - 10 * DAYSECS, 11);
        $this->pendiente(pending::ASSIGN, $this->ahora - DAYSECS, 12);
        $semana = report::last_week($this->ahora);
        $this->assertSame(make_timestamp(2026, 11, 16, 0, 0, 0, 'Europe/Madrid'), $semana);

        $r = report::tutor_row((int)$this->tutor->id, [(int)$this->curso->id], $semana, $this->ahora);
        $this->assertSame(1, $r->learners);
        $this->assertSame(2, $r->open);
        $this->assertSame(1, $r->overdueresponse);
        $this->assertSame(0, $r->overduegrading);
        $this->assertFalse($r->alsolearner);
        $this->assertNull($r->selweek);

        $otro = $this->getDataGenerator()->create_course(['startdate' => $this->ahora - DAYSECS]);
        $this->getDataGenerator()->enrol_user($this->tutor->id, $otro->id, 'student');
        $this->assertTrue(report::also_learner((int)$this->tutor->id, $this->ahora));
    }

    /**
     * Each tutor sees only the items they answer for, oldest first.
     *
     * @return void
     */
    public function test_open_items(): void {
        $otro = $this->getDataGenerator()->create_user();
        $this->pendiente(pending::MESSAGE, $this->ahora - 2 * DAYSECS, 21);
        $this->pendiente(pending::FORUM, $this->ahora - 3 * DAYSECS, 22);
        $items = report::open_items((int)$this->tutor->id, $this->ahora);
        $this->assertCount(2, $items);
        $this->assertSame(pending::FORUM, $items[0]->type);
        $this->assertSame([], report::open_items((int)$otro->id, $this->ahora));
        $this->assertCount(2, report::course_items((int)$this->curso->id, $this->ahora));
    }

    /**
     * Hours and minutes for people, and the breakdown of the index adding up.
     *
     * @return void
     */
    public function test_helper(): void {
        $this->assertSame('7 h 20', helper::hm(7 * HOURSECS + 20 * MINSECS));
        $this->assertSame('96 h', helper::hm(96 * HOURSECS));
        $this->assertSame('0 h 40', helper::hm(40 * MINSECS));
        $this->assertSame('1 day', helper::count_str('record:days', 1));
        $this->assertSame('3 days', helper::count_str('record:days', 3));
        $this->assertSame('1 day without a grade', helper::count_str('item:days', 1));
        $this->assertSame('1 learner', helper::count_str('record:learners', 1));
        $r = index::compose(['presence' => 40, 'response' => 20, 'grading' => null, 'dynamic' => 100], index::weights());
        $puntos = array_sum(array_map(fn($f) => $f['points'] === '–' ? 0 : unformat_float($f['points']), helper::breakdown($r)));
        $this->assertEqualsWithDelta($r->index, $puntos, 0.2);
    }

    /**
     * The panel, the record (also as "My activity") and the course view render with real data.
     *
     * @return void
     */
    public function test_templates(): void {
        global $PAGE;
        $PAGE->set_url('/local/flowsupervisor/index.php');
        $output = $PAGE->get_renderer('core');
        $this->setAdminUser();
        $this->pendiente(pending::FORUM, $this->ahora - 3 * DAYSECS, 31);
        $semana = report::last_week($this->ahora);

        $html = $output->render_from_template(
            'local_flowsupervisor/panel',
            (new panel($this->ahora, $semana, null))->export_for_template($output)
        );
        $this->assertStringContainsString('Isabel Sanz', $html);
        // What tutors and coordinators see says "Tutor supervision", never the product name.
        $this->assertStringContainsString(get_string('nav:title', 'local_flowsupervisor'), $html);
        $this->assertStringNotContainsString('Supervisor Flow', $html);

        $html = $output->render_from_template(
            'local_flowsupervisor/tutor',
            (new tutor_record((int)$this->tutor->id, $this->ahora, $semana))->export_for_template($output)
        );
        $this->assertStringContainsString('Carmen Ortega', $html);

        $html = $output->render_from_template(
            'local_flowsupervisor/tutor',
            (new tutor_record((int)$this->tutor->id, $this->ahora, $semana, true))->export_for_template($output)
        );
        $this->assertStringContainsString('sfv-heat', $html);

        $html = $output->render_from_template(
            'local_flowsupervisor/course',
            (new course_view($this->curso, $this->ahora, (int)get_admin()->id))->export_for_template($output)
        );
        $this->assertStringContainsString('Isabel Sanz', $html);
    }
}
