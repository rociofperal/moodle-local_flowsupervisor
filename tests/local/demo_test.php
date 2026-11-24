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
 * Tests for the demo data generator (phase 10): what it creates, the profiles of its tutors and
 * the purge that removes it all.
 *
 * Site in Madrid; the demo is anchored on Wednesday 25 November 2026 at noon.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\local\demo
 */
#[CoversClass(demo::class)]
final class demo_test extends advanced_testcase {
    /** @var int */
    private $ahora;

    /**
     * Madrid and the anchor time.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->setTimezone('Europe/Madrid', 'Europe/Madrid');
        $this->ahora = make_timestamp(2026, 11, 25, 12, 0, 0, 'Europe/Madrid');
    }

    /**
     * Snapshot of the index of a tutor for all their courses in a week.
     *
     * @param int $userid
     * @param int $weekstart
     * @return \stdClass
     */
    private function foto(int $userid, int $weekstart): \stdClass {
        global $DB;
        return $DB->get_record(
            'local_flowsupervisor_index',
            ['userid' => $userid, 'courseid' => 0, 'weekstart' => $weekstart],
            '*',
            MUST_EXIST
        );
    }

    /**
     * Rows of a table whose field is one of some ids.
     *
     * @param string $tabla
     * @param string $campo
     * @param array $ids
     * @return int
     */
    private function contar(string $tabla, string $campo, array $ids): int {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal(array_values($ids));
        return $DB->count_records_select($tabla, "$campo $in", $params);
    }

    /**
     * The demo creates the category, the four courses, the five tutors and about 150 learners,
     * twelve weeks of connection that add up, pending items of every kind linked to real things,
     * closed weeks and the weekly index; the profiles give green, amber and red, and the loaded
     * tutor goes over the ratio.
     *
     * @return void
     */
    public function test_create(): void {
        global $DB;
        $r = demo::create($this->ahora);

        // Category and courses.
        $this->assertEquals('sfdemo', $DB->get_field('course_categories', 'idnumber', ['id' => $r->categoryid]));
        $this->assertCount(4, $r->courses);
        foreach ($r->courses as $courseid) {
            $curso = get_course($courseid);
            $this->assertEquals($r->categoryid, $curso->category);
            $this->assertStringStartsWith('sfdemo', $curso->idnumber);
        }
        $running = tutor_map::running_courses($this->ahora);
        foreach ($r->courses as $courseid) {
            $this->assertArrayHasKey($courseid, $running);
        }
        $this->assertEquals(SEPARATEGROUPS, get_course($r->courses['admin'])->groupmode);
        $this->assertArrayHasKey($r->courses['office'], tutor_map::courses_without_tutor($this->ahora));

        // Tutors.
        $usuarios = [
            'excellent' => 'sfdemo_lmartin',
            'average' => 'sfdemo_jortega',
            'falling' => 'sfdemo_cnavarro',
            'irregular' => 'sfdemo_promero',
            'absent' => 'sfdemo_evidal',
        ];
        $this->assertSame(array_keys($usuarios), array_keys($r->tutors));
        foreach ($usuarios as $perfil => $username) {
            $this->assertEquals($username, $DB->get_field('user', 'username', ['id' => $r->tutors[$perfil]]));
            $this->assertNotEmpty(tutor_map::tutor_courses($r->tutors[$perfil], $this->ahora), $perfil);
        }
        $alumnos = $DB->count_records_select('user', "username LIKE 'sfdemo%' AND deleted = 0") - count($usuarios);
        $this->assertGreaterThanOrEqual(140, $alumnos);
        $this->assertLessThanOrEqual(170, $alumnos);

        // A tutor who is also a learner in another course.
        $this->assertArrayHasKey($r->tutors['irregular'], tutor_map::course_learners($r->courses['office']));

        // Only the loaded tutor goes over the ratio of 80.
        foreach ($r->tutors as $perfil => $userid) {
            $this->assertSame($perfil === 'average', tutor_map::over_ratio($userid, $this->ahora), $perfil);
        }

        // Twelve weeks of history accepted and closed; sessions and days add up.
        $actual = hours::week_start($this->ahora);
        $primera = hours::week_start($actual - 12 * WEEKSECS + DAYSECS);
        $this->assertLessThanOrEqual($primera, (int)get_config('local_flowsupervisor', 'trackingsince'));
        foreach ($r->tutors as $perfil => $userid) {
            $this->assertEquals(12, $DB->count_records('local_flowsupervisor_week', ['userid' => $userid]), $perfil);
            $this->assertEquals(12, $DB->count_records('local_flowsupervisor_index', ['userid' => $userid, 'courseid' => 0]));
            $sesiones = $DB->get_field_sql('SELECT SUM(seconds) FROM {local_flowsupervisor_session} WHERE userid = ?', [$userid]);
            $dias = $DB->get_field_sql('SELECT SUM(seconds) FROM {local_flowsupervisor_day} WHERE userid = ?', [$userid]);
            $this->assertGreaterThan(0, (int)$dias, $perfil);
            $this->assertEquals((int)$dias, (int)$sesiones, $perfil);
        }

        // Profiles: green, amber and red in the last finished week; the falling tutor starts green.
        $ultima = hours::week_start($actual - DAYSECS);
        $this->assertSame(index::GREEN, $this->foto($r->tutors['excellent'], $ultima)->light);
        $this->assertSame(index::AMBER, $this->foto($r->tutors['average'], $ultima)->light);
        $this->assertSame(index::RED, $this->foto($r->tutors['absent'], $ultima)->light);
        $this->assertSame(index::GREEN, $this->foto($r->tutors['falling'], $primera)->light);
        $this->assertNotSame(index::GREEN, $this->foto($r->tutors['falling'], $ultima)->light);

        // Pending items of every kind, open and closed, on time and late, linked to real things.
        $items = $DB->get_records_list('local_flowsupervisor_pending', 'courseid', array_values($r->courses));
        $tipos = [];
        $estados = [];
        foreach ($items as $item) {
            $tipos[$item->type] = true;
            $estado = (int)$item->timeclosed ? ((int)$item->late ? 'late' : 'ontime') : 'open';
            $estados[$estado] = true;
            $this->assertEquals(pending::deadline($item->type, (int)$item->timeopened), (int)$item->deadline);
            $tablas = ['forum' => 'forum_discussions', 'message' => 'message_conversations',
                'assign' => 'assign', 'quiz' => 'quiz_attempts'];
            $this->assertTrue($DB->record_exists($tablas[$item->type], ['id' => $item->instanceid]), $item->type);
        }
        $this->assertEqualsCanonicalizing(['forum', 'message', 'assign', 'quiz'], array_keys($tipos));
        $this->assertEqualsCanonicalizing(['open', 'ontime', 'late'], array_keys($estados));

        // The tutors take their own initiatives too.
        $alumnos = array_keys(tutor_map::learners($r->tutors['excellent'], $r->courses['admin']));
        $this->assertGreaterThan(0, index::initiatives(
            $r->tutors['excellent'],
            $r->courses['admin'],
            $alumnos,
            $primera,
            $actual
        ));
    }

    /**
     * A second demo is refused, and the purge leaves nothing with the demo prefix nor any row of
     * the demo people, and gives back the tracking start.
     *
     * @return void
     */
    public function test_purge(): void {
        global $DB;
        set_config('trackingsince', $this->ahora - DAYSECS, 'local_flowsupervisor');
        $r = demo::create($this->ahora);
        $this->assertTrue(demo::exists());
        try {
            demo::create($this->ahora);
            $this->fail('A second demo must be refused');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString('demo', $e->getMessage());
        }

        demo::purge();
        $this->assertFalse(demo::exists());
        $this->assertEquals(0, $DB->count_records_select('user', "username LIKE 'sfdemo%' AND deleted = 0"));
        $this->assertEquals(0, $DB->count_records_select('course', "idnumber LIKE 'sfdemo%'"));
        $this->assertEquals(0, $DB->count_records_select('course_categories', "idnumber LIKE 'sfdemo%'"));
        $this->assertEquals(0, $DB->count_records_select('groups', "idnumber LIKE 'sfdemo%'"));
        $this->assertEquals(0, $this->contar('local_flowsupervisor_pending', 'courseid', $r->courses));
        $tablas = ['session', 'day', 'week', 'flag', 'index'];
        foreach ($tablas as $tabla) {
            $this->assertEquals(0, $this->contar('local_flowsupervisor_' . $tabla, 'userid', $r->tutors));
        }
        $this->assertEquals(0, $this->contar('message_conversation_members', 'userid', $r->tutors));
        $this->assertEquals($this->ahora - DAYSECS, (int)get_config('local_flowsupervisor', 'trackingsince'));
    }
}
