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

namespace local_flowsupervisor\external;

use advanced_testcase;
use local_flowsupervisor\local\hours;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the heartbeat web service and the reading of the Moodle log (phase 3): only tutors
 * are measured, and a person's time as a learner in another course is never counted.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\external\heartbeat
 * @covers     \local_flowsupervisor\local\log_reader
 */
#[CoversClass(heartbeat::class)]
#[CoversClass(\local_flowsupervisor\local\log_reader::class)]
final class heartbeat_test extends advanced_testcase {
    /** @var \stdClass Course tutored by the person. */
    private $tutorizado;

    /** @var \stdClass Course where the same person is a learner. */
    private $comoalumna;

    /** @var \stdClass The person. */
    private $persona;

    /**
     * A person who tutors one running course and is a learner in another.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->tutorizado = $gen->create_course(['startdate' => time() - DAYSECS, 'enddate' => 0]);
        $this->comoalumna = $gen->create_course(['startdate' => time() - DAYSECS, 'enddate' => 0]);
        $this->persona = $gen->create_user();
        $gen->enrol_user($this->persona->id, $this->tutorizado->id, 'editingteacher');
        $gen->enrol_user($this->persona->id, $this->comoalumna->id, 'student');
    }

    /**
     * A beat in a tutored course and one on a platform page are recorded; one in the course where
     * the person is a learner is not.
     *
     * @return void
     */
    public function test_only_tutoring_is_measured(): void {
        global $DB;
        $this->setUser($this->persona);

        $this->assertTrue(heartbeat::execute((int)$this->tutorizado->id)['counted']);
        $this->assertTrue(heartbeat::execute(SITEID)['counted']);
        $this->assertFalse(heartbeat::execute((int)$this->comoalumna->id)['counted']);

        $this->assertSame(0, $DB->count_records('local_flowsupervisor_day', ['courseid' => $this->comoalumna->id]));
        $this->assertSame(1, $DB->count_records('local_flowsupervisor_session', ['userid' => $this->persona->id]));
    }

    /**
     * Someone who tutors nothing is never measured.
     *
     * @return void
     */
    public function test_non_tutor_is_not_measured(): void {
        global $DB;
        $alumno = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($alumno->id, $this->tutorizado->id, 'student');
        $this->setUser($alumno);

        $this->assertFalse(heartbeat::execute((int)$this->tutorizado->id)['counted']);
        $this->assertFalse(heartbeat::execute(SITEID)['counted']);
        $this->assertSame(0, $DB->count_records('local_flowsupervisor_session'));
    }

    /**
     * With measurement by heartbeat switched off, the service records nothing.
     *
     * @return void
     */
    public function test_heartbeat_off_in_log_mode(): void {
        set_config('measure', 'log', 'local_flowsupervisor');
        $this->setUser($this->persona);
        $this->assertFalse(heartbeat::execute((int)$this->tutorizado->id)['counted']);
    }

    /**
     * In log mode the log events of tutors become beats, with the same rules: the learner course
     * is skipped and people who tutor nothing are ignored.
     *
     * @return void
     */
    public function test_log_reader(): void {
        global $DB;
        set_config('measure', 'log', 'local_flowsupervisor');
        set_config('loglastid', 0, 'local_flowsupervisor');
        $alumno = $this->getDataGenerator()->create_user();
        $base = time() - HOURSECS;
        $filas = [
            [$this->persona->id, $this->tutorizado->id, $base],
            [$this->persona->id, $this->tutorizado->id, $base + 60],
            [$this->persona->id, $this->comoalumna->id, $base + 90],
            [$this->persona->id, SITEID, $base + 120],
            [$alumno->id, $this->tutorizado->id, $base + 30],
        ];
        foreach ($filas as [$userid, $courseid, $t]) {
            $DB->insert_record('logstore_standard_log', (object)[
                'eventname' => '\\core\\event\\course_viewed', 'component' => 'core', 'action' => 'viewed',
                'target' => 'course', 'crud' => 'r', 'edulevel' => 2, 'contextid' => 1, 'contextlevel' => 50,
                'contextinstanceid' => $courseid, 'userid' => $userid, 'courseid' => $courseid,
                'anonymous' => 0, 'timecreated' => $t, 'origin' => 'web', 'ip' => '10.1.1.1',
            ]);
        }

        \local_flowsupervisor\local\log_reader::run(time());

        $this->assertSame(120, hours::total_seconds((int)$this->persona->id, $base - 1));
        $this->assertSame(0, hours::total_seconds((int)$alumno->id, $base - 1));
        $this->assertSame(0, $DB->count_records('local_flowsupervisor_day', ['courseid' => $this->comoalumna->id]));
        // Reading again does not count twice.
        \local_flowsupervisor\local\log_reader::run(time());
        $this->assertSame(120, hours::total_seconds((int)$this->persona->id, $base - 1));
    }
}
