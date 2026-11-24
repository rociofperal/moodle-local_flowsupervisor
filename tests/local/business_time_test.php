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
 * Tests for business hours and holidays (phase 4).
 *
 * Holidays come from the BOE tables of 2026 (BOE-A-2025-21667) and 2027 (BOE-A-2026-21254).
 * December 2026: Friday 4, Monday 7 (holiday in Madrid, not in Catalonia), Tuesday 8 (national).
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\local\business_time
 * @covers     \local_flowsupervisor\local\holidays
 */
#[CoversClass(business_time::class)]
#[CoversClass(holidays::class)]
final class business_time_test extends advanced_testcase {
    /**
     * Site in Madrid with the default working week (Monday to Friday, whole day).
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/Madrid', 'Europe/Madrid');
        set_config('region', 'MD', 'local_flowsupervisor');
        holidays::reset();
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
     * Defaults after install: no region chosen, Monday to Friday, whole day, no local holidays.
     *
     * @return void
     */
    public function test_defaults(): void {
        $this->assertSame('', (string)get_config('local_flowsupervisor', 'localholidays'));
        $this->assertSame('0', (string)get_config('local_flowsupervisor', 'workfrom'));
        $this->assertSame('24', (string)get_config('local_flowsupervisor', 'workto'));
        $this->assertEquals([1, 2, 3, 4, 5], business_time::workdays());
    }

    /**
     * Official holidays by region, and the national ones computed for a year without a BOE table.
     *
     * @return void
     */
    public function test_holidays(): void {
        $this->assertTrue(holidays::is_holiday(20261207, 'MD'));
        $this->assertFalse(holidays::is_holiday(20261207, 'CT'));
        $this->assertFalse(holidays::is_holiday(20261207, ''));
        $this->assertTrue(holidays::is_holiday(20261208, ''));
        $this->assertTrue(holidays::is_holiday(20270325, 'MD'));
        $this->assertFalse(holidays::is_holiday(20270325, 'CT'));
        $this->assertTrue(holidays::is_holiday(20270517, 'GA'));
        $this->assertCount(19, holidays::REGIONS);

        $this->assertTrue(holidays::has_official_data(2027));
        $this->assertFalse(holidays::has_official_data(2028));
        // 2028: Good Friday is 14 April (Easter Sunday 16 April); Epiphany is national.
        $this->assertTrue(holidays::is_holiday(20280414, 'MD'));
        $this->assertTrue(holidays::is_holiday(20280106, 'MD'));
        $this->assertFalse(holidays::is_holiday(20280319, 'MD'));
    }

    /**
     * 48 business hours from Friday 4 December 2026 at 16:00 depend on the region.
     *
     * @return void
     */
    public function test_add_hours_by_region(): void {
        $viernes = $this->t(2026, 12, 4, 16);
        $this->assertSame($this->t(2026, 12, 10, 16), business_time::add_hours($viernes, 48));

        set_config('region', 'CT', 'local_flowsupervisor');
        holidays::reset();
        $this->assertSame($this->t(2026, 12, 9, 16), business_time::add_hours($viernes, 48));

        set_config('region', '', 'local_flowsupervisor');
        holidays::reset();
        $this->assertSame($this->t(2026, 12, 9, 16), business_time::add_hours($viernes, 48));
    }

    /**
     * Business seconds between two times skip weekends and holidays.
     *
     * @return void
     */
    public function test_seconds_between(): void {
        $this->assertSame(48 * HOURSECS, business_time::seconds_between($this->t(2026, 12, 4, 16), $this->t(2026, 12, 10, 16)));
        // Saturday 10:00 to Monday 10:00: only Monday morning.
        $this->assertSame(10 * HOURSECS, business_time::seconds_between($this->t(2026, 11, 28, 10), $this->t(2026, 11, 30, 10)));
        $this->assertSame(0, business_time::seconds_between($this->t(2026, 11, 30, 10), $this->t(2026, 11, 30, 9)));
    }

    /**
     * A local holiday of the centre is skipped too.
     *
     * @return void
     */
    public function test_local_holiday(): void {
        set_config('localholidays', "2026-12-09 Fiesta local\n", 'local_flowsupervisor');
        holidays::reset();
        $this->assertTrue(holidays::is_holiday(20261209, 'MD'));
        $this->assertSame($this->t(2026, 12, 11, 16), business_time::add_hours($this->t(2026, 12, 4, 16), 48));
    }

    /**
     * Working hours from 9 to 17: Friday 16:00 plus 2 hours is Monday 10:00.
     *
     * @return void
     */
    public function test_working_hours(): void {
        set_config('workfrom', '9', 'local_flowsupervisor');
        set_config('workto', '17', 'local_flowsupervisor');
        $this->assertSame($this->t(2026, 11, 30, 10), business_time::add_hours($this->t(2026, 11, 27, 16), 2));
        $this->assertSame(2 * HOURSECS, business_time::seconds_between($this->t(2026, 11, 27, 16), $this->t(2026, 11, 30, 10)));
        // Before opening time the clock starts at 9.
        $this->assertSame($this->t(2026, 11, 30, 11), business_time::add_hours($this->t(2026, 11, 30, 7), 2));
    }

    /**
     * The local holidays setting refuses lines that are not a date.
     *
     * @return void
     */
    public function test_local_holidays_validation(): void {
        $esperado = [20261209 => 'Fiesta local', 20270115 => ''];
        $this->assertSame($esperado, holidays::parse_local("2026-12-09 Fiesta local\n\n2027-01-15"));
        $this->assertNull(holidays::invalid_line("2026-12-09 Fiesta\n\n2027-01-15"));
        $this->assertSame('2026-02-31 Mal', holidays::invalid_line("2026-12-09 Fiesta\n2026-02-31 Mal"));
        $this->assertSame('el 9 de diciembre', holidays::invalid_line('el 9 de diciembre'));
    }
}
