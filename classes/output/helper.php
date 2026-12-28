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

namespace local_flowsupervisor\output;

use local_flowsupervisor\local\hours;
use local_flowsupervisor\local\index;
use local_flowsupervisor\local\pending;

/**
 * Formats shared by the screens: hours, weeks, traffic lights, the breakdown of the index and the
 * label and link of each pending item.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class helper {
    /**
     * A string of the plugin.
     *
     * @param string $clave
     * @param mixed $a
     * @return string
     */
    public static function str(string $clave, $a = null): string {
        return get_string($clave, 'local_flowsupervisor', $a);
    }

    /**
     * A string with a count, in the singular when the count is 1 (the key with "_one" appended).
     *
     * @param string $clave
     * @param int $n
     * @return string
     */
    public static function count_str(string $clave, int $n): string {
        return self::str($n === 1 ? $clave . '_one' : $clave, $n);
    }

    /**
     * Seconds as hours and minutes: "7 h 20", "96 h", "0 h 40".
     *
     * @param int $segundos
     * @return string
     */
    public static function hm(int $segundos): string {
        $minutos = (int)round(max(0, $segundos) / 60);
        $h = intdiv($minutos, 60);
        $m = $minutos % 60;
        if ($m === 0 && $h > 0) {
            return self::str('format:h', $h);
        }
        return self::str('format:hm', (object)['h' => $h, 'm' => sprintf('%02d', $m)]);
    }

    /**
     * Label of a week: "16 to 22 November 2026".
     *
     * @param int $weekstart
     * @return string
     */
    public static function week(int $weekstart): string {
        $fin = hours::week_end($weekstart) - 1;
        $desde = self::date($weekstart, self::str('format:dayonly'));
        if (self::date($weekstart, '%m') !== self::date($fin, '%m')) {
            $desde = self::date($weekstart, self::str('format:daymonth'));
        }
        return self::str('format:weekrange', (object)['from' => $desde, 'to' => self::date($fin, self::str('format:fulldate'))]);
    }

    /**
     * A date in the timezone of the site, the one the weeks and days are counted in.
     *
     * @param int $t
     * @param string $formato
     * @return string
     */
    public static function date(int $t, string $formato): string {
        return trim(userdate($t, $formato, \core_date::get_server_timezone()));
    }

    /**
     * Short label of a week: "W47" / "S47".
     *
     * @param int $weekstart
     * @return string
     */
    public static function week_short(int $weekstart): string {
        $d = new \DateTime('@' . $weekstart);
        $d->setTimezone(\core_date::get_server_timezone_object());
        return self::str('format:weekshort', (int)$d->format('W'));
    }

    /**
     * Initials of a person.
     *
     * @param \stdClass $user
     * @return string
     */
    public static function initials(\stdClass $user): string {
        return \core_text::strtoupper(\core_text::substr(trim($user->firstname), 0, 1) . \core_text::substr(trim($user->lastname), 0, 1));
    }

    /**
     * Traffic light of a score, as a CSS modifier: green, amber, red or neutral.
     *
     * @param float|null $score
     * @return string
     */
    public static function light(?float $score): string {
        return index::level($score) ?: 'neutral';
    }

    /**
     * A score rounded for display, or a dash.
     *
     * @param float|null $score
     * @return string
     */
    public static function score(?float $score): string {
        return $score === null ? '–' : (string)(int)round($score);
    }

    /**
     * The breakdown of an index: one entry per dimension, with its score, weight and contribution.
     *
     * @param \stdClass $r As index::compose().
     * @return array
     */
    public static function breakdown(\stdClass $r): array {
        $total = 0;
        foreach (index::DIMENSIONS as $d) {
            if ($r->$d !== null) {
                $total += $r->weights[$d];
            }
        }
        $filas = [];
        foreach (index::DIMENSIONS as $d) {
            $valor = $r->$d;
            $filas[] = [
                'key' => $d,
                'name' => self::str('dimension:' . $d),
                'help' => self::str('dimension:' . $d . '_help'),
                'score' => self::score($valor),
                'width' => $valor === null ? 0 : (int)round($valor),
                'light' => self::light($valor),
                'nodata' => $valor === null,
                'weight' => $r->weights[$d],
                'share' => ($valor === null || !$total) ? '–' : (string)(int)round(100 * $r->weights[$d] / $total),
                'points' => $r->contributions[$d] === null ? '–' : format_float($r->contributions[$d], 1),
            ];
        }
        return $filas;
    }

    /**
     * The index of a result for display.
     *
     * @param \stdClass $r As index::compose().
     * @return array score, light, lighttext, dims (four small lights)
     */
    public static function index_cell(\stdClass $r): array {
        $dims = [];
        foreach (index::DIMENSIONS as $n => $d) {
            $dims[] = [
                'light' => self::light($r->$d),
                'score' => self::score($r->$d),
                'title' => ($n + 1) . '. ' . self::str('dimension:' . $d) . ': ' . self::score($r->$d),
            ];
        }
        return [
            'score' => self::score($r->index),
            'light' => self::light($r->index),
            'lighttext' => self::str('light:' . self::light($r->index)),
            'dims' => $dims,
        ];
    }

    /**
     * Label, link and waiting time of a pending item.
     *
     * @param \stdClass $item A pending row with elapsed and overdue.
     * @param bool $withcourse Add the course name.
     * @return array
     */
    public static function item(\stdClass $item, bool $withcourse = false): array {
        global $DB;
        $alumno = $DB->get_record('user', ['id' => $item->learnerid], 'id, ' . implode(', ', \core_user\fields::get_name_fields()));
        $nombre = $alumno ? fullname($alumno) : '?';
        $a = (object)['learner' => $nombre, 'name' => ''];
        $url = null;
        switch ($item->type) {
            case pending::FORUM:
                $a->name = format_string((string)$DB->get_field('forum_discussions', 'name', ['id' => $item->instanceid]));
                $url = new \moodle_url('/mod/forum/discuss.php', ['d' => $item->instanceid]);
                break;
            case pending::MESSAGE:
                $url = new \moodle_url('/message/index.php', ['id' => $item->learnerid]);
                break;
            case pending::ASSIGN:
                $a->name = format_string((string)$DB->get_field('assign', 'name', ['id' => $item->instanceid]));
                if ($item->cmid) {
                    $url = new \moodle_url('/mod/assign/view.php', ['id' => $item->cmid, 'action' => 'grader',
                        'userid' => $item->learnerid]);
                }
                break;
            case pending::QUIZ:
                $quiz = $DB->get_field_sql(
                    'SELECT q.name FROM {quiz} q JOIN {quiz_attempts} a ON a.quiz = q.id WHERE a.id = ?',
                    [$item->instanceid]
                );
                $a->name = format_string((string)$quiz);
                $url = new \moodle_url('/mod/quiz/review.php', ['attempt' => $item->instanceid]);
                break;
        }
        if (pending::is_response($item->type)) {
            $espera = self::str('item:businesshours', (int)floor($item->elapsed / HOURSECS));
        } else {
            $espera = self::count_str('item:days', (int)floor($item->elapsed / DAYSECS));
        }
        $curso = '';
        if ($withcourse) {
            $curso = format_string((string)$DB->get_field('course', 'fullname', ['id' => $item->courseid]));
        }
        return [
            'label' => self::str('item:' . $item->type, $a),
            'url' => $url ? $url->out(false) : '',
            'wait' => $espera,
            'light' => $item->overdue ? 'red' : 'amber',
            'overdue' => (bool)$item->overdue,
            'course' => $curso,
        ];
    }
}
