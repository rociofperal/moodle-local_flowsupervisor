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

use local_flowsupervisor\local\ai_drafts;
use local_flowsupervisor\local\business_time;
use local_flowsupervisor\local\index;
use local_flowsupervisor\local\tutor_map;

/**
 * Information for the workers' representatives: what the plugin measures, with the rules of this
 * site, what for, who sees it and what it never does. Article 64.4.d of the Spanish Workers'
 * Statute gives the works council the right to know the parameters, rules and instructions of the
 * algorithms that affect working conditions.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class workers_info implements \renderable, \templatable {
    /**
     * Whether a user may read the page: anyone with an account on the site.
     *
     * @param int $userid
     * @return bool
     */
    public static function can_view(int $userid): bool {
        return $userid > 0 && !isguestuser($userid);
    }

    /**
     * A setting of the plugin, or its default.
     *
     * @param string $clave
     * @param string $defecto
     * @return string
     */
    private static function cfg(string $clave, string $defecto): string {
        $valor = get_config('local_flowsupervisor', $clave);
        return ($valor === false || $valor === '') ? $defecto : (string)$valor;
    }

    /**
     * Names of the roles that hold a capability on the site, joined.
     *
     * @param string $capacidad
     * @return string
     */
    private static function roles(string $capacidad): string {
        $nombres = [];
        foreach (get_roles_with_capability($capacidad, CAP_ALLOW) as $rol) {
            $nombres[] = role_get_name($rol, \context_system::instance(), ROLENAME_ALIAS);
        }
        return $nombres ? implode(', ', array_unique($nombres)) : get_string('none');
    }

    /**
     * Data for the template.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $s = fn(string $k, $a = null) => get_string('workers:' . $k, 'local_flowsupervisor', $a);
        $nombresdias = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
        $dias = implode(', ', array_map(fn($d) => get_string($nombresdias[$d - 1], 'calendar'), business_time::workdays()));
        if (!in_array(substr(current_language(), 0, 2), ['en', 'de'], true)) {
            // Day names go in the middle of a sentence: lower case in Spanish, Catalan, French...
            $dias = \core_text::strtolower($dias);
        }
        $hora = fn(string $clave, string $defecto) => sprintf('%02d:00', (int)self::cfg($clave, $defecto));

        $medida = self::cfg('measure', 'heartbeat') === 'heartbeat'
            ? $s('presence_heartbeat', (object)['seconds' => self::cfg('heartbeat', '60'),
                'minutes' => self::cfg('inactivity', '15')])
            : $s('presence_log', (object)['minutes' => self::cfg('inactivity', '15')]);
        $medidas = [
            ['title' => $s('presence'), 'text' => $medida . ' ' . $s('minimum')],
            ['title' => $s('response'), 'text' => $s('response_text', (object)['hours' => self::cfg('responsehours', '48'),
                'days' => $dias, 'from' => $hora('workfrom', '0'), 'to' => $hora('workto', '24')])],
            ['title' => $s('grading'), 'text' => $s('grading_text', self::cfg('gradingdays', '7'))],
            ['title' => $s('dynamic'), 'text' => $s('dynamic_text', self::cfg(
                'dynamictarget',
                index::DEFAULTS['dynamictarget']
            ))],
            ['title' => $s('gap'), 'text' => $s('gap_text', self::cfg('alertgapdays', '5'))],
            ['title' => $s('ratio'), 'text' => $s('ratio_text', (object)['ratio' => tutor_map::RATIO,
                'source' => tutor_map::RATIO_SOURCE])],
        ];

        $pesos = index::weights();
        $total = array_sum($pesos) ?: 1;
        $partes = [];
        foreach (index::DIMENSIONS as $d) {
            $partes[] = [
                'name' => get_string('dimension:' . $d, 'local_flowsupervisor'),
                'help' => get_string('dimension:' . $d . '_help', 'local_flowsupervisor'),
                'weight' => $pesos[$d],
                'percent' => round(100 * $pesos[$d] / $total),
            ];
        }

        $anios = (int)self::cfg('retentionyears', '4');
        return [
            'intro' => $s('intro'),
            'purpose' => $s('purpose'),
            'measures' => $medidas,
            'parts' => $partes,
            'thresholds' => $s('thresholds', (object)['green' => self::cfg('green', index::DEFAULTS['green']),
                'amber' => self::cfg('amber', index::DEFAULTS['amber'])]),
            'limits' => [
                ['text' => $s('nocontent')],
                ['text' => $s('noai')],
                ['text' => $s('nodecision')],
            ],
            'who' => [
                ['text' => $s('who_all', self::roles('local/flowsupervisor:viewall'))],
                ['text' => $s('who_category', self::roles('local/flowsupervisor:viewcategory'))],
                ['text' => $s('who_course', self::roles('local/flowsupervisor:viewcourse'))],
                ['text' => get_config('local_flowsupervisor', 'ownactivity') ? $s('who_own') : $s('who_ownoff')],
            ],
            'disconnection' => $s('disconnection', (object)['days' => $dias, 'from' => $hora('alertfrom', '9'),
                'to' => $hora('alertto', '18')]),
            'retention' => $anios ? $s('retention', $anios) : $s('retention_never'),
            'aidrafts' => ai_drafts::mode() !== ai_drafts::OFF ? $s('aidrafts') : '',
            'source' => $s('source'),
        ];
    }
}
