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

namespace local_flowsupervisor\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form to add or change an exception to the weekly minimum, for a category or a tutor.
 *
 * Custom data: tutors (userid => name).
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class minimum extends \moodleform {
    /**
     * The fields.
     *
     * @return void
     */
    protected function definition(): void {
        $m = $this->_form;
        $c = 'local_flowsupervisor';

        $m->addElement('header', 'h_minimum', get_string('minimum:add', $c));
        $m->addElement('select', 'scope', get_string('minimum:scope', $c), [
            'category' => get_string('minimum:scope_category', $c),
            'user' => get_string('minimum:scope_user', $c),
        ]);
        $m->addElement('select', 'categoryid', get_string('category'), \core_course_category::make_categories_list());
        $m->hideIf('categoryid', 'scope', 'neq', 'category');
        $tutores = $this->_customdata['tutors'] ?? [];
        $m->addElement('autocomplete', 'userid', get_string('minimum:tutor', $c), $tutores);
        $m->hideIf('userid', 'scope', 'neq', 'user');
        $m->addElement('text', 'hours', get_string('minimum:hours', $c), ['size' => 5]);
        $m->setType('hours', PARAM_FLOAT);
        $m->addRule('hours', null, 'required', null, 'client');
        $dias = [];
        for ($d = 0; $d <= 7; $d++) {
            $dias[$d] = $d;
        }
        $m->addElement('select', 'days', get_string('minimum:days', $c), $dias);
        $m->setDefault('days', 3);
        $this->add_action_buttons(false, get_string('savechanges'));
    }

    /**
     * Checks the values.
     *
     * @param array $datos
     * @param array $ficheros
     * @return array
     */
    public function validation($datos, $ficheros): array {
        $errores = parent::validation($datos, $ficheros);
        $c = 'local_flowsupervisor';
        if (!is_numeric($datos['hours'] ?? '') || (float)$datos['hours'] < 0 || (float)$datos['hours'] > 168) {
            $errores['hours'] = get_string('minimum:error_hours', $c);
        }
        if (($datos['scope'] ?? '') === 'user' && empty($datos['userid'])) {
            $errores['userid'] = get_string('minimum:error_tutor', $c);
        }
        return $errores;
    }
}
