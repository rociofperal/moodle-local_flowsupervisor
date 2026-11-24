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
 * Holidays that stop the business-hours clock: the national ones, those of the autonomous community
 * chosen in the settings (from the BOE tables in holiday_data) and the local ones the centre adds.
 *
 * For a year without a BOE table yet, only the national holidays that are the same every year are
 * used (1 and 6 January, Good Friday, 1 May, 15 August, 12 October, 1 November, 6, 8 and 25
 * December); the settings page warns about it.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class holidays {
    /** @var string[] Autonomous communities and cities, ISO 3166-2:ES codes, in the order of the BOE. */
    public const REGIONS = ['AN', 'AR', 'AS', 'IB', 'CN', 'CB', 'CM', 'CL', 'CT', 'EX', 'GA', 'MD', 'MC', 'NC', 'PV', 'RI',
        'VC', 'CE', 'ML'];

    /** @var array<string, bool>|null Per-request memo: 'region|YYYYMMDD' => holiday. */
    private static $memo = null;

    /** @var array<int, string>|null Per-request memo of the local holidays. */
    private static $locales = null;

    /**
     * Forgets the memos (after a settings change, and in the tests).
     *
     * @return void
     */
    public static function reset(): void {
        self::$memo = null;
        self::$locales = null;
    }

    /**
     * The region chosen in the settings ('' for national holidays only).
     *
     * @return string
     */
    public static function region(): string {
        $region = (string)get_config('local_flowsupervisor', 'region');
        return in_array($region, self::REGIONS, true) ? $region : '';
    }

    /**
     * Whether the BOE table of a year is included.
     *
     * @param int $year
     * @return bool
     */
    public static function has_official_data(int $year): bool {
        return isset(holiday_data::YEARS[$year]);
    }

    /**
     * Whether a day is a holiday in a region, including the local holidays of the centre.
     *
     * @param int $day YYYYMMDD.
     * @param string|null $region Null for the region of the settings.
     * @return bool
     */
    public static function is_holiday(int $day, ?string $region = null): bool {
        $region = $region ?? self::region();
        $clave = $region . '|' . $day;
        if (!isset(self::$memo[$clave])) {
            self::$memo[$clave] = self::official($day, $region) || isset(self::locales()[$day]);
        }
        return self::$memo[$clave];
    }

    /**
     * Whether a day is an official holiday in a region.
     *
     * @param int $day
     * @param string $region
     * @return bool
     */
    private static function official(int $day, string $region): bool {
        $year = intdiv($day, 10000);
        if (!self::has_official_data($year)) {
            return in_array($day, self::fixed_national($year), true);
        }
        $fila = holiday_data::YEARS[$year][$day] ?? null;
        if ($fila === null) {
            return false;
        }
        return $fila[0] === '*' || ($region !== '' && in_array($region, explode(' ', $fila[0]), true));
    }

    /**
     * National holidays that fall on the same days every year, for years without a BOE table.
     *
     * @param int $year
     * @return int[]
     */
    public static function fixed_national(int $year): array {
        $dias = array_map(fn($md) => $year * 10000 + $md, [101, 106, 501, 815, 1012, 1101, 1206, 1208, 1225]);
        $pascua = self::easter($year);
        $pascua->modify('-2 days');
        $dias[] = (int)$pascua->format('Ymd');
        sort($dias);
        return $dias;
    }

    /**
     * Easter Sunday of a year (Gregorian calendar, anonymous algorithm), without the calendar
     * extension of PHP.
     *
     * @param int $y
     * @return \DateTime
     */
    private static function easter(int $y): \DateTime {
        $a = $y % 19;
        $b = intdiv($y, 100);
        $c = $y % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $mes = intdiv($h + $l - 7 * $m + 114, 31);
        $dia = (($h + $l - 7 * $m + 114) % 31) + 1;
        return new \DateTime(sprintf('%04d-%02d-%02d', $y, $mes, $dia), new \DateTimeZone('UTC'));
    }

    /**
     * Local holidays of the centre, from the settings.
     *
     * @return array<int, string> YYYYMMDD => name
     */
    private static function locales(): array {
        if (self::$locales === null) {
            self::$locales = self::parse_local((string)get_config('local_flowsupervisor', 'localholidays'));
        }
        return self::$locales;
    }

    /**
     * Reads the local holidays setting: one per line, a date YYYY-MM-DD and an optional name.
     * Lines that are not valid are left out (the setting refuses them when saving).
     *
     * @param string $texto
     * @return array<int, string> YYYYMMDD => name
     */
    public static function parse_local(string $texto): array {
        $dias = [];
        foreach (preg_split('/\R/', $texto) as $linea) {
            $dia = self::parse_line($linea);
            if ($dia !== null) {
                $dias[$dia[0]] = $dia[1];
            }
        }
        ksort($dias);
        return $dias;
    }

    /**
     * The first line that is not empty and is not a valid date, or null if all are valid.
     *
     * @param string $texto
     * @return string|null
     */
    public static function invalid_line(string $texto): ?string {
        foreach (preg_split('/\R/', $texto) as $linea) {
            if (trim($linea) !== '' && self::parse_line($linea) === null) {
                return trim($linea);
            }
        }
        return null;
    }

    /**
     * One line of the local holidays setting.
     *
     * @param string $linea
     * @return array{0:int,1:string}|null
     */
    private static function parse_line(string $linea): ?array {
        if (!preg_match('/^\s*(\d{4})-(\d{2})-(\d{2})(?:\s+(.*))?$/u', $linea, $m)) {
            return null;
        }
        if (!checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            return null;
        }
        return [(int)($m[1] . $m[2] . $m[3]), trim($m[4] ?? '')];
    }
}
