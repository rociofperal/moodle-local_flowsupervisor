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

/**
 * Retention of the data (specification, section 7): rows older than the years of the retentionyears
 * setting, 4 by default, are deleted. 0 keeps everything.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class retention {
    /** @var int Years kept when the setting has no value. */
    public const DEFAULT_YEARS = 4;

    /** @var array Table => field that dates its rows. */
    private const TABLES = [
        'local_flowsupervisor_session' => 'timestart',
        'local_flowsupervisor_day' => 'daystart',
        'local_flowsupervisor_flag' => 'timecreated',
        'local_flowsupervisor_index' => 'weekstart',
        'local_flowsupervisor_pending' => 'timeopened',
        'local_flowsupervisor_alert' => 'timesent',
    ];

    /**
     * Years to keep, from the setting.
     *
     * @return int
     */
    public static function years(): int {
        $valor = get_config('local_flowsupervisor', 'retentionyears');
        return ($valor === false || $valor === '') ? self::DEFAULT_YEARS : max(0, (int)$valor);
    }

    /**
     * Deletes the rows older than the retention.
     *
     * @param int $now
     * @return int Rows deleted (a closed period counts once, with the results of its courses).
     */
    public static function run(int $now): int {
        global $DB;
        $anos = self::years();
        if (!$anos) {
            return 0;
        }
        $d = new \DateTime('@' . $now);
        $d->setTimezone(\core_date::get_server_timezone_object());
        $corte = $d->modify('-' . $anos . ' years')->getTimestamp();

        $borradas = 0;
        foreach (self::TABLES as $tabla => $campo) {
            $n = $DB->count_records_select($tabla, "$campo < ?", [$corte]);
            if ($n) {
                $DB->delete_records_select($tabla, "$campo < ?", [$corte]);
                $borradas += $n;
            }
        }
        $periodos = $DB->get_fieldset_select('local_flowsupervisor_week', 'id', 'weekstart < ?', [$corte]);
        foreach (array_chunk($periodos, 500) as $grupo) {
            $borradas += count($grupo);
            $DB->delete_records_list('local_flowsupervisor_periodcourse', 'periodid', $grupo);
            $DB->delete_records_list('local_flowsupervisor_week', 'id', $grupo);
        }
        return $borradas;
    }
}
