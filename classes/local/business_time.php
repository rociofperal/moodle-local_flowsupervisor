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
 * Business-hours clock, in the site timezone: it runs only on working days (Monday to Friday by
 * default) that are not holidays, and inside the working hours (the whole day by default).
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class business_time {
    /** @var int Days a calculation may walk forward at most (ten years), so a bad setting never loops. */
    private const MAXDAYS = 3660;

    /**
     * Working days of the week, ISO numbers (1 Monday to 7 Sunday).
     *
     * @return int[]
     */
    public static function workdays(): array {
        $valor = get_config('local_flowsupervisor', 'workdays');
        if ($valor === false) {
            return [1, 2, 3, 4, 5];
        }
        $dias = array_values(array_filter(array_map('intval', explode(',', (string)$valor)), fn($d) => $d >= 1 && $d <= 7));
        sort($dias);
        return $dias;
    }

    /**
     * Working hours: start and end hour of the day (0 to 24). The whole day if the setting is wrong.
     *
     * @return array{0:int,1:int}
     */
    private static function hours(): array {
        $desde = get_config('local_flowsupervisor', 'workfrom');
        $hasta = get_config('local_flowsupervisor', 'workto');
        $desde = $desde === false ? 0 : (int)$desde;
        $hasta = $hasta === false ? 24 : (int)$hasta;
        if ($desde < 0 || $hasta > 24 || $desde >= $hasta) {
            return [0, 24];
        }
        return [$desde, $hasta];
    }

    /**
     * Local midnight of the day that contains a time.
     *
     * @param int $t
     * @return \DateTime
     */
    private static function midnight(int $t): \DateTime {
        $d = new \DateTime('@' . $t);
        $d->setTimezone(\core_date::get_server_timezone_object());
        return $d->setTime(0, 0, 0);
    }

    /**
     * Working window of a day, or null if the day is not working.
     *
     * @param \DateTime $dia Local midnight.
     * @return array{0:int,1:int}|null
     */
    private static function window(\DateTime $dia): ?array {
        if (!in_array((int)$dia->format('N'), self::workdays(), true)) {
            return null;
        }
        if (holidays::is_holiday((int)$dia->format('Ymd'))) {
            return null;
        }
        [$desde, $hasta] = self::hours();
        $inicio = (clone $dia)->setTime($desde, 0, 0)->getTimestamp();
        $fin = $hasta === 24 ? (clone $dia)->modify('+1 day')->setTime(0, 0, 0)->getTimestamp()
            : (clone $dia)->setTime($hasta, 0, 0)->getTimestamp();
        return [$inicio, $fin];
    }

    /**
     * Business seconds between two times.
     *
     * @param int $desde
     * @param int $hasta
     * @return int
     */
    public static function seconds_between(int $desde, int $hasta): int {
        if ($hasta <= $desde) {
            return 0;
        }
        $total = 0;
        $dia = self::midnight($desde);
        for ($i = 0; $i < self::MAXDAYS && $dia->getTimestamp() < $hasta; $i++) {
            $ventana = self::window($dia);
            if ($ventana !== null) {
                $total += max(0, min($hasta, $ventana[1]) - max($desde, $ventana[0]));
            }
            $dia->modify('+1 day')->setTime(0, 0, 0);
        }
        return $total;
    }

    /**
     * The time when a number of business hours from a start have passed.
     *
     * @param int $desde
     * @param float $horas
     * @return int
     */
    public static function add_hours(int $desde, float $horas): int {
        $quedan = (int)round($horas * HOURSECS);
        if ($quedan <= 0) {
            return $desde;
        }
        $dia = self::midnight($desde);
        for ($i = 0; $i < self::MAXDAYS; $i++) {
            $ventana = self::window($dia);
            if ($ventana !== null) {
                $inicio = max($desde, $ventana[0]);
                if ($inicio < $ventana[1]) {
                    $hay = $ventana[1] - $inicio;
                    if ($quedan <= $hay) {
                        return $inicio + $quedan;
                    }
                    $quedan -= $hay;
                }
            }
            $dia->modify('+1 day')->setTime(0, 0, 0);
        }
        return $desde + (int)round($horas * HOURSECS);
    }
}
