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
 * Tests for the retention of the data (specification, section 7): rows older than the years of the
 * retentionyears setting (4 by default) are deleted by the maintenance task; 0 keeps everything.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\local\retention
 */
#[CoversClass(retention::class)]
final class retention_test extends advanced_testcase {
    /** @var string[] Tables with a time, and the field that dates them. */
    private const TABLAS = [
        'session' => 'timestart',
        'day' => 'daystart',
        'week' => 'weekstart',
        'flag' => 'timecreated',
        'index' => 'weekstart',
        'pending' => 'timeopened',
    ];

    /**
     * One row of every table at a time, for a user.
     *
     * @param int $cuando
     * @param int $userid
     * @return void
     */
    private function sembrar(int $cuando, int $userid): void {
        global $DB;
        $DB->insert_record('local_flowsupervisor_session', (object)['userid' => $userid, 'timestart' => $cuando,
            'timeend' => $cuando + 60, 'seconds' => 60, 'ip' => '192.0.2.9', 'source' => 'heartbeat', 'closed' => 1]);
        $DB->insert_record('local_flowsupervisor_day', (object)['userid' => $userid, 'courseid' => 0,
            'day' => (int)date('Ymd', $cuando), 'daystart' => $cuando, 'seconds' => 60, 'sessions' => 1]);
        $periodo = $DB->insert_record('local_flowsupervisor_week', (object)['userid' => $userid, 'weekstart' => $cuando,
            'periodend' => $cuando + WEEKSECS, 'seconds' => 60, 'days' => 1, 'minseconds' => 0, 'mindays' => 0, 'met' => 1,
            'timeclosed' => $cuando + WEEKSECS]);
        $DB->insert_record('local_flowsupervisor_periodcourse', (object)['periodid' => $periodo, 'courseid' => 5,
            'seconds' => 60, 'required' => 0, 'evaluable' => 1, 'maxgap' => 0, 'met' => 1]);
        $DB->insert_record('local_flowsupervisor_flag', (object)['userid' => $userid, 'timecreated' => $cuando,
            'ip1' => '192.0.2.9', 'ip2' => '192.0.2.8']);
        $DB->insert_record('local_flowsupervisor_index', (object)['userid' => $userid, 'courseid' => 0, 'weekstart' => $cuando,
            'wpresence' => 25, 'wresponse' => 35, 'wgrading' => 25, 'wdynamic' => 15, 'score' => 90, 'light' => 'green',
            'timecreated' => $cuando]);
        $DB->insert_record('local_flowsupervisor_pending', (object)['type' => 'assign', 'courseid' => 5, 'instanceid' => 1,
            'learnerid' => $userid, 'tutorid' => 0, 'timeopened' => $cuando, 'deadline' => $cuando + WEEKSECS]);
    }

    /**
     * Rows left in every table.
     *
     * @return array
     */
    private function quedan(): array {
        global $DB;
        $n = [];
        foreach (array_merge(array_keys(self::TABLAS), ['periodcourse']) as $tabla) {
            $n[$tabla] = $DB->count_records('local_flowsupervisor_' . $tabla);
        }
        return $n;
    }

    /**
     * Five years ago goes, one year ago stays; the maintenance task does it with the default of 4.
     *
     * @return void
     */
    public function test_default_four_years(): void {
        $this->resetAfterTest();
        $ahora = time();
        $this->sembrar($ahora - 5 * 365 * DAYSECS, 2);
        $this->sembrar($ahora - 365 * DAYSECS, 3);
        unset_config('retentionyears', 'local_flowsupervisor');

        (new \local_flowsupervisor\task\maintenance())->execute();

        foreach ($this->quedan() as $tabla => $filas) {
            $this->assertEquals(1, $filas, $tabla);
        }
        global $DB;
        foreach (self::TABLAS as $tabla => $campo) {
            $this->assertEquals(0, $DB->count_records_select(
                'local_flowsupervisor_' . $tabla,
                "$campo < ?",
                [$ahora - 2 * 365 * DAYSECS]
            ), $tabla);
        }
    }

    /**
     * The setting changes the years; 0 keeps everything.
     *
     * @return void
     */
    public function test_setting(): void {
        $this->resetAfterTest();
        $ahora = time();
        $this->sembrar($ahora - 5 * 365 * DAYSECS, 2);
        $this->sembrar($ahora - 3 * 365 * DAYSECS, 3);

        set_config('retentionyears', 0, 'local_flowsupervisor');
        $this->assertSame(0, retention::run($ahora));
        $this->assertEquals(2, $this->quedan()['day']);

        set_config('retentionyears', 6, 'local_flowsupervisor');
        retention::run($ahora);
        $this->assertEquals(2, $this->quedan()['day']);

        set_config('retentionyears', 2, 'local_flowsupervisor');
        $this->assertGreaterThan(0, retention::run($ahora));
        $this->assertSame(array_fill_keys(array_keys($this->quedan()), 0), $this->quedan());
    }
}
