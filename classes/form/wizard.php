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
 * The set-up wizard: how the centre measures the dedication of its tutors.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class wizard extends \moodleform {
    /**
     * The questions.
     *
     * @return void
     */
    protected function definition(): void {
        $m = $this->_form;
        $c = 'local_flowsupervisor';

        $m->addElement('header', 'h_rules', get_string('wizard:q1', $c));
        $m->addElement('static', 'q1help', '', get_string('wizard:q1_help', $c));
        $m->addElement('advcheckbox', 'rule_fixed', get_string('wizard:rule_fixed', $c));
        $m->addElement('text', 'minhours', get_string('wizard:minhours', $c), ['size' => 5]);
        $m->setType('minhours', PARAM_FLOAT);
        $m->hideIf('minhours', 'rule_fixed', 'notchecked');
        $m->addElement('advcheckbox', 'rule_percent', get_string('wizard:rule_percent', $c));
        $m->addElement('text', 'percent', get_string('wizard:percent', $c), ['size' => 5]);
        $m->setType('percent', PARAM_FLOAT);
        $m->hideIf('percent', 'rule_percent', 'notchecked');
        $m->addElement('advcheckbox', 'rule_perlearner', get_string('wizard:rule_perlearner', $c));
        $m->addElement('text', 'learnerminutes', get_string('wizard:learnerminutes', $c), ['size' => 5]);
        $m->setType('learnerminutes', PARAM_FLOAT);
        $m->hideIf('learnerminutes', 'rule_perlearner', 'notchecked');

        $m->addElement('header', 'h_hours', get_string('wizard:q2', $c));
        $m->addElement('static', 'q2help', '', get_string('wizard:q2_help', $c));

        $m->addElement('header', 'h_period', get_string('wizard:q3', $c));
        $m->addElement('select', 'period', get_string('wizard:period', $c), [
            'week' => get_string('wizard:period_week', $c),
            'month' => get_string('wizard:period_month', $c),
        ]);

        $m->addElement('header', 'h_frequency', get_string('wizard:q4', $c));
        $m->addElement('select', 'mindays', get_string('wizard:mindays', $c), array_combine(range(0, 7), range(0, 7)));
        $m->addElement('select', 'maxgapdays', get_string('wizard:maxgapdays', $c), [0 => get_string('wizard:nolimit', $c)]
            + array_combine(range(1, 10), range(1, 10)));

        $m->addElement('header', 'h_platform', get_string('wizard:q5', $c));
        $m->addElement('selectyesno', 'countplatform', get_string('wizard:countplatform', $c));
        $m->addElement('static', 'q5help', '', get_string('wizard:countplatform_help', $c));

        $m->addElement('header', 'h_exceptions', get_string('wizard:q6', $c));
        $m->addElement('static', 'q6help', '', get_string('wizard:q6_help', $c));

        foreach (['h_rules', 'h_hours', 'h_period', 'h_frequency', 'h_platform', 'h_exceptions'] as $cabecera) {
            $m->setExpanded($cabecera, true);
        }
        $this->add_action_buttons(false, get_string('wizard:save', $c));
    }

    /**
     * Checks the numbers.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        $errores = parent::validation($data, $files);
        $c = 'local_flowsupervisor';
        if (
            empty($data['rule_fixed']) && empty($data['rule_percent']) && empty($data['rule_perlearner'])
            && empty($data['mindays']) && empty($data['maxgapdays'])
        ) {
            $errores['rule_fixed'] = get_string('wizard:error_norule', $c);
        }
        foreach (['minhours' => 168, 'percent' => 100, 'learnerminutes' => 600] as $campo => $maximo) {
            if (isset($data[$campo]) && ((float)$data[$campo] < 0 || (float)$data[$campo] > $maximo)) {
                $errores[$campo] = get_string('wizard:error_range', $c, $maximo);
            }
        }
        return $errores;
    }
}
