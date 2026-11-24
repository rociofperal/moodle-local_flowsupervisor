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
 * Tests for pending items (phase 4): deadlines and times in business hours for forums and
 * messages, in calendar days for assignments and quizzes, who answers for each item and the
 * summary per tutor.
 *
 * Site in Madrid. Friday 4 December 2026; Monday 7 and Tuesday 8 are holidays in Madrid.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\local\pending
 */
#[CoversClass(pending::class)]
final class pending_test extends advanced_testcase {
    /** @var \stdClass */
    private $curso;

    /** @var \stdClass */
    private $tutor;

    /** @var \stdClass */
    private $alumno;

    /**
     * Madrid, and a course with one tutor and one learner.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/Madrid', 'Europe/Madrid');
        set_config('region', 'MD', 'local_flowsupervisor');
        holidays::reset();
        $gen = $this->getDataGenerator();
        $this->curso = $gen->create_course(['startdate' => $this->t(2026, 9, 1), 'enddate' => $this->t(2027, 6, 30)]);
        $this->tutor = $gen->create_user();
        $this->alumno = $gen->create_user();
        $gen->enrol_user($this->tutor->id, $this->curso->id, 'editingteacher');
        $gen->enrol_user($this->alumno->id, $this->curso->id, 'student');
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
     * Opens a forum item for the learner of the course.
     *
     * @param int $discusion
     * @param int $cuando
     * @return int|null
     */
    private function abrir_foro(int $discusion, int $cuando): ?int {
        return pending::open(pending::FORUM, (int)$this->curso->id, 0, $discusion, (int)$this->alumno->id, 1, $cuando);
    }

    /**
     * A forum post on Friday at 16:00 is due 48 business hours later, on Thursday at 16:00 in Madrid,
     * and the time to answer counts business hours only.
     *
     * @return void
     */
    public function test_forum_times(): void {
        global $DB;
        $id = $this->abrir_foro(11, $this->t(2026, 12, 4, 16));
        $fila = $DB->get_record('local_flowsupervisor_pending', ['id' => $id]);
        $this->assertSame($this->t(2026, 12, 10, 16), (int)$fila->deadline);
        $this->assertEquals($this->tutor->id, $fila->tutorid);

        $this->assertSame(1, pending::close(pending::FORUM, 11, null, (int)$this->tutor->id, $this->t(2026, 12, 9, 10)));
        $fila = $DB->get_record('local_flowsupervisor_pending', ['id' => $id]);
        $this->assertSame(18 * HOURSECS, (int)$fila->seconds);
        $this->assertSame(0, (int)$fila->late);
        $this->assertEquals($this->tutor->id, $fila->closedby);

        $id = $this->abrir_foro(12, $this->t(2026, 12, 4, 16));
        pending::close(pending::FORUM, 12, null, (int)$this->tutor->id, $this->t(2026, 12, 11, 9));
        $fila = $DB->get_record('local_flowsupervisor_pending', ['id' => $id]);
        $this->assertSame(65 * HOURSECS, (int)$fila->seconds);
        $this->assertSame(1, (int)$fila->late);
    }

    /**
     * A second post in the same discussion before the answer keeps the first item.
     *
     * @return void
     */
    public function test_open_once(): void {
        global $DB;
        $id = $this->abrir_foro(11, $this->t(2026, 12, 4, 16));
        $this->assertSame($id, $this->abrir_foro(11, $this->t(2026, 12, 4, 18)));
        $this->assertSame(1, $DB->count_records('local_flowsupervisor_pending'));
    }

    /**
     * Nothing opens for someone who is not a learner, nor in a course without tutors; nothing
     * closes for someone who is not a tutor.
     *
     * @return void
     */
    public function test_who_opens_and_closes(): void {
        $gen = $this->getDataGenerator();
        $this->assertNull(pending::open(pending::FORUM, (int)$this->curso->id, 0, 21, (int)$this->tutor->id, 1, time()));

        $sintutor = $gen->create_course();
        $gen->enrol_user($this->alumno->id, $sintutor->id, 'student');
        $this->assertNull(pending::open(pending::FORUM, (int)$sintutor->id, 0, 22, (int)$this->alumno->id, 1, time()));

        $otro = $gen->create_user();
        $gen->enrol_user($otro->id, $this->curso->id, 'student');
        $this->abrir_foro(23, time());
        $this->assertSame(0, pending::close(pending::FORUM, 23, null, (int)$otro->id, time()));
        $this->assertSame(1, pending::close(pending::FORUM, 23, null, (int)$this->tutor->id, time()));
    }

    /**
     * Assignments are due in 7 calendar days and their time counts calendar time.
     *
     * @return void
     */
    public function test_grading_calendar_days(): void {
        global $DB;
        $id = pending::open(pending::ASSIGN, (int)$this->curso->id, 0, 31, (int)$this->alumno->id, 5, $this->t(2026, 12, 4, 16));
        $fila = $DB->get_record('local_flowsupervisor_pending', ['id' => $id]);
        $this->assertSame($this->t(2026, 12, 11, 16), (int)$fila->deadline);

        pending::close(pending::ASSIGN, 31, (int)$this->alumno->id, (int)$this->tutor->id, $this->t(2026, 12, 14, 16));
        $fila = $DB->get_record('local_flowsupervisor_pending', ['id' => $id]);
        $this->assertSame(10 * DAYSECS, (int)$fila->seconds);
        $this->assertSame(1, (int)$fila->late);
    }

    /**
     * With separate groups the item belongs to the tutor of the learner's group; with two tutors
     * and no groups it is shared (tutor 0).
     *
     * @return void
     */
    public function test_responsible_tutor(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $segundo = $gen->create_user();
        $gen->enrol_user($segundo->id, $this->curso->id, 'teacher');
        $id = $this->abrir_foro(41, time());
        $this->assertSame(0, (int)$DB->get_field('local_flowsupervisor_pending', 'tutorid', ['id' => $id]));

        $grupos = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $gen->enrol_user($this->tutor->id, $grupos->id, 'editingteacher');
        $gen->enrol_user($segundo->id, $grupos->id, 'editingteacher');
        $gen->enrol_user($this->alumno->id, $grupos->id, 'student');
        $ga = $gen->create_group(['courseid' => $grupos->id]);
        $gb = $gen->create_group(['courseid' => $grupos->id]);
        $gen->create_group_member(['groupid' => $ga->id, 'userid' => $this->tutor->id]);
        $gen->create_group_member(['groupid' => $gb->id, 'userid' => $segundo->id]);
        $gen->create_group_member(['groupid' => $gb->id, 'userid' => $this->alumno->id]);
        $id = pending::open(pending::FORUM, (int)$grupos->id, 0, 42, (int)$this->alumno->id, 1, time());
        $this->assertEquals($segundo->id, $DB->get_field('local_flowsupervisor_pending', 'tutorid', ['id' => $id]));
    }

    /**
     * Summary of a tutor: answered on time and late, still open and overdue, average time, per
     * kind (answers and grading).
     *
     * @return void
     */
    public function test_summary(): void {
        $tutor = (int)$this->tutor->id;
        $this->abrir_foro(51, $this->t(2026, 12, 4, 16));
        pending::close(pending::FORUM, 51, null, $tutor, $this->t(2026, 12, 9, 10));
        $this->abrir_foro(52, $this->t(2026, 12, 4, 16));
        pending::close(pending::FORUM, 52, null, $tutor, $this->t(2026, 12, 11, 9));
        $this->abrir_foro(53, $this->t(2026, 12, 4, 16));
        pending::open(pending::ASSIGN, (int)$this->curso->id, 0, 54, (int)$this->alumno->id, 5, $this->t(2026, 12, 10, 9));

        $r = pending::summary($tutor, $this->t(2026, 12, 1), $this->t(2026, 12, 15), $this->t(2026, 12, 14, 12));
        $this->assertSame(2, $r->response->closed);
        $this->assertSame(1, $r->response->ontime);
        $this->assertSame(1, $r->response->late);
        $this->assertSame(1, $r->response->open);
        $this->assertSame(1, $r->response->overdue);
        $this->assertSame((18 + 65) * HOURSECS / 2, $r->response->avgseconds);
        $this->assertSame(1, $r->grading->open);
        $this->assertSame(0, $r->grading->overdue);
        $this->assertSame(0, $r->grading->closed);
    }
}
