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
 * Tests for the connection hours engine (phase 3): sessions from beats, days, weeks, the weekly
 * minimum and the figures matching to the second at every level.
 *
 * Every time is in the site timezone, Europe/Madrid. Wednesday 18 November 2026 at 10:00 local
 * time is 09:00 UTC; that week runs from Monday 16 to Sunday 22 November.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\local\hours
 */
#[CoversClass(hours::class)]
final class hours_test extends advanced_testcase {
    /** @var int Wednesday 18 November 2026, 10:00 Europe/Madrid. */
    private const MIERCOLES = 1794992400;

    /** @var int Monday 16 November 2026, 00:00 Europe/Madrid. */
    private const LUNES = 1794783600;

    /** @var int Monday 23 November 2026, 00:00 Europe/Madrid (the next week). */
    private const LUNES_SIGUIENTE = 1795388400;

    /** @var string A fixed address for the beats. */
    private const IP = '10.0.0.1';

    /**
     * Site in Madrid, decided defaults (heartbeat 60 s, inactivity 15 min, 5 h in 3 days), and the
     * tracking start well before the weeks used.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/Madrid', 'Europe/Madrid');
        set_config('trackingsince', self::LUNES - 30 * DAYSECS, 'local_flowsupervisor');
    }

    /**
     * Beats every 60 s from $desde, $n beats.
     *
     * @param int $userid
     * @param int $courseid
     * @param int $desde
     * @param int $n
     * @param string $ip
     * @return int Time of the last beat.
     */
    private function latidos(int $userid, int $courseid, int $desde, int $n, string $ip = self::IP): int {
        $t = $desde;
        for ($i = 0; $i < $n; $i++) {
            $t = $desde + 60 * $i;
            hours::beat($userid, $courseid, $ip, $t);
        }
        return $t;
    }

    /**
     * The local calendar helpers: day key, day start and week start in the site timezone.
     *
     * @return void
     */
    public function test_calendar(): void {
        $this->assertSame(20261118, hours::day_key(self::MIERCOLES));
        $this->assertSame(self::LUNES, hours::week_start(self::MIERCOLES));
        $this->assertSame(self::LUNES, hours::week_start(self::LUNES));
        $this->assertSame(self::LUNES, hours::week_start(self::LUNES_SIGUIENTE - 1));
        $this->assertSame(self::LUNES_SIGUIENTE, hours::week_start(self::LUNES_SIGUIENTE));
        $this->assertSame(self::MIERCOLES - 10 * HOURSECS, hours::day_start(self::MIERCOLES));
    }

    /**
     * Consecutive beats make one session whose time is the span between the first and the last.
     *
     * @return void
     */
    public function test_beats_make_one_session(): void {
        global $DB;
        $tutor = $this->getDataGenerator()->create_user();
        $this->latidos((int)$tutor->id, 0, self::MIERCOLES, 11);

        $sesiones = $DB->get_records('local_flowsupervisor_session', ['userid' => $tutor->id]);
        $this->assertCount(1, $sesiones);
        $s = reset($sesiones);
        $this->assertSame(600, (int)$s->seconds);
        $this->assertSame(self::MIERCOLES, (int)$s->timestart);
        $this->assertSame(self::MIERCOLES + 600, (int)$s->timeend);
        $this->assertSame(self::IP, $s->ip);
        $this->assertSame(600, hours::day_seconds((int)$tutor->id, 20261118));
    }

    /**
     * A gap longer than the inactivity cut-off closes the session and is not counted; a gap
     * shorter than it but longer than two beats counts only two beats.
     *
     * @return void
     */
    public function test_gaps(): void {
        global $DB;
        $tutor = (int)$this->getDataGenerator()->create_user()->id;
        hours::beat($tutor, 0, self::IP, self::MIERCOLES);
        // Ten minutes later: inside the cut-off, counted as two beats (120 s), not 600.
        hours::beat($tutor, 0, self::IP, self::MIERCOLES + 600);
        // Twenty minutes later: past the 15-minute cut-off, a new session, nothing counted.
        hours::beat($tutor, 0, self::IP, self::MIERCOLES + 1800);
        hours::beat($tutor, 0, self::IP, self::MIERCOLES + 1860);

        $this->assertSame(2, $DB->count_records('local_flowsupervisor_session', ['userid' => $tutor]));
        $this->assertSame(180, hours::day_seconds($tutor, 20261118));
    }

    /**
     * Time is attributed to the course of each beat; platform pages are course 0.
     *
     * @return void
     */
    public function test_time_per_course(): void {
        global $DB;
        $tutor = (int)$this->getDataGenerator()->create_user()->id;
        $t = $this->latidos($tutor, 0, self::MIERCOLES, 3);
        hours::beat($tutor, 7, self::IP, $t + 60);
        hours::beat($tutor, 7, self::IP, $t + 120);

        $porcurso = $DB->get_records_menu('local_flowsupervisor_day', ['userid' => $tutor, 'day' => 20261118], '', 'courseid, seconds');
        $this->assertEquals([0 => 120, 7 => 120], array_map('intval', $porcurso));
    }

    /**
     * A session that crosses midnight is split between the two days at local midnight.
     *
     * @return void
     */
    public function test_midnight_split(): void {
        $tutor = (int)$this->getDataGenerator()->create_user()->id;
        $medianoche = self::MIERCOLES + 14 * HOURSECS;
        hours::beat($tutor, 0, self::IP, $medianoche - 60);
        hours::beat($tutor, 0, self::IP, $medianoche - 30);
        hours::beat($tutor, 0, self::IP, $medianoche + 30);

        $this->assertSame(60, hours::day_seconds($tutor, 20261118));
        $this->assertSame(30, hours::day_seconds($tutor, 20261119));
    }

    /**
     * A change of IP opens a new session; a change faster than two beats is flagged as a possible
     * shared account.
     *
     * @return void
     */
    public function test_ip_change_and_shared_account(): void {
        global $DB;
        $tutor = (int)$this->getDataGenerator()->create_user()->id;
        hours::beat($tutor, 0, '10.0.0.1', self::MIERCOLES);
        hours::beat($tutor, 0, '10.0.0.1', self::MIERCOLES + 60);
        hours::beat($tutor, 0, '10.0.0.2', self::MIERCOLES + 90);

        $this->assertSame(2, $DB->count_records('local_flowsupervisor_session', ['userid' => $tutor]));
        $this->assertSame(1, $DB->count_records('local_flowsupervisor_flag', ['userid' => $tutor]));
        $flag = $DB->get_record('local_flowsupervisor_flag', ['userid' => $tutor]);
        $this->assertSame('10.0.0.1', $flag->ip1);
        $this->assertSame('10.0.0.2', $flag->ip2);

        // A change after a long break (a new connection from home) is not suspicious.
        hours::beat($tutor, 0, '10.0.0.3', self::MIERCOLES + 3 * HOURSECS);
        $this->assertSame(1, $DB->count_records('local_flowsupervisor_flag', ['userid' => $tutor]));
    }

    /**
     * Beats out of order are ignored instead of producing negative time.
     *
     * @return void
     */
    public function test_out_of_order_beat_is_ignored(): void {
        $tutor = (int)$this->getDataGenerator()->create_user()->id;
        hours::beat($tutor, 0, self::IP, self::MIERCOLES + 120);
        hours::beat($tutor, 0, self::IP, self::MIERCOLES);
        $this->assertSame(0, hours::day_seconds($tutor, 20261118));
    }

    /**
     * Progress of the running week: seconds, distinct days and what is missing.
     *
     * @return void
     */
    public function test_week_progress(): void {
        $tutor = (int)$this->getDataGenerator()->create_user()->id;
        $this->latidos($tutor, 0, self::LUNES + 9 * HOURSECS, 61);
        $this->latidos($tutor, 0, self::MIERCOLES, 31);

        $p = hours::week_progress($tutor, self::MIERCOLES + DAYSECS);
        $this->assertSame(3600 + 1800, $p->seconds);
        $this->assertSame(2, $p->days);
        $this->assertSame(5 * HOURSECS, $p->minseconds);
        $this->assertSame(3, $p->mindays);
        $this->assertSame(5 * HOURSECS - 5400, $p->missingseconds);
        $this->assertSame(1, $p->missingdays);
        $this->assertFalse($p->met);
    }

    /**
     * Closing a week records it as met or not met, and a closed week never changes.
     *
     * @return void
     */
    public function test_close_week(): void {
        global $DB;
        $cumple = (int)$this->getDataGenerator()->create_user()->id;
        $nocumple = (int)$this->getDataGenerator()->create_user()->id;
        // 2 h on Monday, Tuesday and Wednesday: 6 h in 3 days, met.
        foreach ([0, 1, 2] as $d) {
            $this->latidos($cumple, 0, self::LUNES + $d * DAYSECS + 9 * HOURSECS, 121);
        }
        // 6 h on a single day: enough hours, not enough days.
        $this->latidos($nocumple, 0, self::LUNES + 9 * HOURSECS, 361);

        hours::close_week($cumple, self::LUNES);
        hours::close_week($nocumple, self::LUNES);

        $a = $DB->get_record('local_flowsupervisor_week', ['userid' => $cumple, 'weekstart' => self::LUNES]);
        $this->assertSame(3 * 7200, (int)$a->seconds);
        $this->assertSame(3, (int)$a->days);
        $this->assertSame(1, (int)$a->met);
        $b = $DB->get_record('local_flowsupervisor_week', ['userid' => $nocumple, 'weekstart' => self::LUNES]);
        $this->assertSame(0, (int)$b->met);
        $this->assertSame(1, (int)$b->days);

        // More beats in that week after closing it do not change the closed record.
        $this->latidos($nocumple, 0, self::LUNES + 4 * DAYSECS + 9 * HOURSECS, 10);
        hours::close_week($nocumple, self::LUNES);
        $this->assertSame(1, (int)$DB->get_field('local_flowsupervisor_week', 'days', ['userid' => $nocumple]));
        $this->assertSame(1, $DB->count_records('local_flowsupervisor_week', ['userid' => $nocumple]));
    }

    /**
     * Sessions, days and the week match to the second.
     *
     * @return void
     */
    public function test_figures_match(): void {
        global $DB;
        $tutor = (int)$this->getDataGenerator()->create_user()->id;
        $this->latidos($tutor, 3, self::LUNES + 8 * HOURSECS, 47);
        $this->latidos($tutor, 0, self::LUNES + DAYSECS - 600, 25);
        hours::beat($tutor, 5, '10.9.9.9', self::LUNES + 2 * DAYSECS);
        $this->latidos($tutor, 5, self::LUNES + 2 * DAYSECS + 3600, 13);
        hours::close_week($tutor, self::LUNES);

        $sesiones = (int)$DB->get_field_sql('SELECT SUM(seconds) FROM {local_flowsupervisor_session} WHERE userid = ?', [$tutor]);
        $dias = (int)$DB->get_field_sql('SELECT SUM(seconds) FROM {local_flowsupervisor_day} WHERE userid = ?', [$tutor]);
        $semana = (int)$DB->get_field('local_flowsupervisor_week', 'seconds', ['userid' => $tutor]);
        $this->assertSame($sesiones, $dias);
        $this->assertSame($dias, $semana);
        $this->assertSame(46 * 60 + 24 * 60 + 12 * 60, $semana);
    }

    /**
     * The minimum that applies: the tutor's own exception, otherwise the strictest exception of
     * the categories of their running courses, otherwise the site setting.
     *
     * @return void
     */
    public function test_minimum_for(): void {
        $gen = $this->getDataGenerator();
        $cat1 = $gen->create_category();
        $cat2 = $gen->create_category();
        $c1 = $gen->create_course(['category' => $cat1->id, 'startdate' => self::LUNES - DAYSECS, 'enddate' => 0]);
        $c2 = $gen->create_course(['category' => $cat2->id, 'startdate' => self::LUNES - DAYSECS, 'enddate' => 0]);
        $tutor = $gen->create_user();
        $gen->enrol_user($tutor->id, $c1->id, 'editingteacher');
        $gen->enrol_user($tutor->id, $c2->id, 'editingteacher');

        $m = hours::minimum_for((int)$tutor->id, self::MIERCOLES);
        $this->assertSame([5 * HOURSECS, 3], [$m->minseconds, $m->mindays]);

        hours::set_minimum('category', (int)$cat1->id, 2.5, 2);
        hours::set_minimum('category', (int)$cat2->id, 8, 4);
        $m = hours::minimum_for((int)$tutor->id, self::MIERCOLES);
        $this->assertSame([8 * HOURSECS, 4], [$m->minseconds, $m->mindays]);

        hours::set_minimum('user', (int)$tutor->id, 1.5, 1);
        $m = hours::minimum_for((int)$tutor->id, self::MIERCOLES);
        $this->assertSame([5400, 1], [$m->minseconds, $m->mindays]);
    }

    /**
     * Total connection time since a date.
     *
     * @return void
     */
    public function test_total_since(): void {
        $tutor = (int)$this->getDataGenerator()->create_user()->id;
        $this->latidos($tutor, 0, self::LUNES + 9 * HOURSECS, 11);
        $this->latidos($tutor, 0, self::MIERCOLES, 21);
        $this->assertSame(600 + 1200, hours::total_seconds($tutor, self::LUNES));
        $this->assertSame(1200, hours::total_seconds($tutor, self::MIERCOLES - 3600));
    }

    /**
     * The weekly task closes the last finished week for every tutor of a running course, including
     * tutors with no connection at all, and never weeks before tracking started.
     *
     * @return void
     */
    public function test_close_finished_weeks(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $curso = $gen->create_course(['startdate' => self::LUNES - 60 * DAYSECS, 'enddate' => 0]);
        $ausente = $gen->create_user();
        $presente = $gen->create_user();
        $gen->enrol_user($ausente->id, $curso->id, 'editingteacher');
        $gen->enrol_user($presente->id, $curso->id, 'teacher');
        $this->latidos((int)$presente->id, (int)$curso->id, self::MIERCOLES, 5);

        set_config('trackingsince', self::LUNES, 'local_flowsupervisor');
        hours::close_finished_weeks(self::LUNES_SIGUIENTE + HOURSECS);

        $this->assertSame(0, (int)$DB->get_field('local_flowsupervisor_week', 'met', ['userid' => $ausente->id]));
        $this->assertSame(0, (int)$DB->get_field('local_flowsupervisor_week', 'seconds', ['userid' => $ausente->id]));
        $this->assertSame(240, (int)$DB->get_field('local_flowsupervisor_week', 'seconds', ['userid' => $presente->id]));
        // The week before tracking started is never closed.
        $this->assertSame(0, $DB->count_records_select('local_flowsupervisor_week', 'weekstart < ?', [self::LUNES]));
    }
}
