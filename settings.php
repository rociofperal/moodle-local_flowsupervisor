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

/**
 * Settings of Supervisor Flow.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_flowsupervisor_licencia',
        new lang_string('licencia:titulo', 'local_flowsupervisor'),
        new moodle_url('/local/flowsupervisor/licencia.php'),
        'moodle/site:config'
    ));

    $settings = new admin_settingpage('local_flowsupervisor', new lang_string('pluginname', 'local_flowsupervisor'));

    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_heading(
            'local_flowsupervisor/header_licencia',
            new lang_string('licencia:titulo', 'local_flowsupervisor'),
            new lang_string('licencia:ajustes', 'local_flowsupervisor', (new moodle_url('/local/flowsupervisor/licencia.php'))->out())
        ));

        // Who is a tutor.
        $settings->add(new admin_setting_heading(
            'local_flowsupervisor/header_tutors',
            new lang_string('settings:tutors', 'local_flowsupervisor'),
            ''
        ));
        $settings->add(new admin_setting_pickroles(
            'local_flowsupervisor/tutorroles',
            new lang_string('settings:tutorroles', 'local_flowsupervisor'),
            new lang_string('settings:tutorroles_desc', 'local_flowsupervisor'),
            ['editingteacher', 'teacher']
        ));

        // Weekly dedication.
        $settings->add(new admin_setting_heading(
            'local_flowsupervisor/header_dedication',
            new lang_string('settings:dedication', 'local_flowsupervisor'),
            new lang_string('settings:dedication_desc', 'local_flowsupervisor')
        ));
        $settings->add(new admin_setting_configtext(
            'local_flowsupervisor/minhours',
            new lang_string('settings:minhours', 'local_flowsupervisor'),
            new lang_string('settings:minhours_desc', 'local_flowsupervisor'),
            '5',
            PARAM_FLOAT,
            6
        ));
        $settings->add(new admin_setting_configselect(
            'local_flowsupervisor/mindays',
            new lang_string('settings:mindays', 'local_flowsupervisor'),
            new lang_string('settings:mindays_desc', 'local_flowsupervisor'),
            '3',
            array_combine(range(0, 7), range(0, 7))
        ));
        $settings->add(new admin_setting_configselect(
            'local_flowsupervisor/measure',
            new lang_string('settings:measure', 'local_flowsupervisor'),
            new lang_string('settings:measure_desc', 'local_flowsupervisor'),
            'heartbeat',
            [
                'heartbeat' => new lang_string('settings:measure_heartbeat', 'local_flowsupervisor'),
                'log' => new lang_string('settings:measure_log', 'local_flowsupervisor'),
            ]
        ));
        $settings->add(new admin_setting_configtext(
            'local_flowsupervisor/heartbeat',
            new lang_string('settings:heartbeat', 'local_flowsupervisor'),
            new lang_string('settings:heartbeat_desc', 'local_flowsupervisor'),
            '60',
            PARAM_INT,
            6
        ));
        $settings->add(new admin_setting_configtext(
            'local_flowsupervisor/inactivity',
            new lang_string('settings:inactivity', 'local_flowsupervisor'),
            new lang_string('settings:inactivity_desc', 'local_flowsupervisor'),
            '15',
            PARAM_INT,
            6
        ));

        // Response and grading.
        $settings->add(new admin_setting_heading(
            'local_flowsupervisor/header_response',
            new lang_string('settings:response', 'local_flowsupervisor'),
            new lang_string('settings:response_desc', 'local_flowsupervisor')
        ));
        $settings->add(new admin_setting_configtext(
            'local_flowsupervisor/responsehours',
            new lang_string('settings:responsehours', 'local_flowsupervisor'),
            new lang_string('settings:responsehours_desc', 'local_flowsupervisor'),
            '48',
            PARAM_INT,
            6
        ));
        $settings->add(new admin_setting_configtext(
            'local_flowsupervisor/nudgehours',
            new lang_string('settings:nudgehours', 'local_flowsupervisor'),
            new lang_string('settings:nudgehours_desc', 'local_flowsupervisor'),
            '24',
            PARAM_INT,
            6
        ));
        $settings->add(new admin_setting_configtext(
            'local_flowsupervisor/gradingdays',
            new lang_string('settings:gradingdays', 'local_flowsupervisor'),
            new lang_string('settings:gradingdays_desc', 'local_flowsupervisor'),
            '7',
            PARAM_INT,
            6
        ));

        // Transparency.
        $settings->add(new admin_setting_heading(
            'local_flowsupervisor/header_transparency',
            new lang_string('settings:transparency', 'local_flowsupervisor'),
            ''
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_flowsupervisor/ownactivity',
            new lang_string('settings:ownactivity', 'local_flowsupervisor'),
            new lang_string('settings:ownactivity_desc', 'local_flowsupervisor'),
            1
        ));
    }

    $ADMIN->add('localplugins', $settings);
}
