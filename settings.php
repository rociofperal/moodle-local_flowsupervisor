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

// The panel of tutors, under Reports: visible to whoever may see every tutor of the site.
$ADMIN->add('reports', new admin_externalpage(
    'local_flowsupervisor_panel',
    new lang_string('panel:title', 'local_flowsupervisor'),
    new moodle_url('/local/flowsupervisor/index.php'),
    'local/flowsupervisor:viewall'
));

if ($hassiteconfig) {
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_flowsupervisor_wizard',
        new lang_string('wizard:title', 'local_flowsupervisor'),
        new moodle_url('/local/flowsupervisor/wizard.php'),
        'moodle/site:config'
    ));

    $ADMIN->add('localplugins', new admin_externalpage(
        'local_flowsupervisor_minimum',
        new lang_string('minimum:title', 'local_flowsupervisor'),
        new moodle_url('/local/flowsupervisor/minimum.php'),
        'local/flowsupervisor:configure'
    ));

    $ADMIN->add('localplugins', new admin_externalpage(
        'local_flowsupervisor_license',
        new lang_string('license:title', 'local_flowsupervisor'),
        new moodle_url('/local/flowsupervisor/license.php'),
        'moodle/site:config'
    ));

    $settings = new admin_settingpage('local_flowsupervisor', new lang_string('pluginname', 'local_flowsupervisor'));

    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_heading(
            'local_flowsupervisor/header_license',
            new lang_string('license:title', 'local_flowsupervisor'),
            new lang_string(
                'license:settings',
                'local_flowsupervisor',
                (new moodle_url('/local/flowsupervisor/license.php'))->out()
            )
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

        // Dedication: set in the wizard, which explains each rule with an example.
        $settings->add(new admin_setting_heading(
            'local_flowsupervisor/header_dedication',
            new lang_string('settings:dedication', 'local_flowsupervisor'),
            new lang_string('settings:dedication_wizard', 'local_flowsupervisor', (new moodle_url('/local/flowsupervisor/wizard.php'))->out())
        ));

        // Measurement.
        $settings->add(new admin_setting_heading(
            'local_flowsupervisor/header_measure',
            new lang_string('settings:measurement', 'local_flowsupervisor'),
            ''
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

        // Working calendar.
        $settings->add(new admin_setting_heading(
            'local_flowsupervisor/header_calendar',
            new lang_string('settings:calendar', 'local_flowsupervisor'),
            new lang_string('settings:calendar_desc', 'local_flowsupervisor')
        ));
        $regiones = ['' => new lang_string('region:none', 'local_flowsupervisor')];
        foreach (\local_flowsupervisor\local\holidays::REGIONS as $codigo) {
            $regiones[$codigo] = new lang_string('region:' . $codigo, 'local_flowsupervisor');
        }
        $settings->add(new admin_setting_configselect(
            'local_flowsupervisor/region',
            new lang_string('settings:region', 'local_flowsupervisor'),
            new lang_string('settings:region_desc', 'local_flowsupervisor'),
            '',
            $regiones
        ));
        $dias = [];
        foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $i => $dia) {
            $dias[$i + 1] = new lang_string($dia, 'calendar');
        }
        $settings->add(new admin_setting_configmulticheckbox(
            'local_flowsupervisor/workdays',
            new lang_string('settings:workdays', 'local_flowsupervisor'),
            new lang_string('settings:workdays_desc', 'local_flowsupervisor'),
            [1 => 1, 2 => 1, 3 => 1, 4 => 1, 5 => 1],
            $dias
        ));
        $horas = [];
        for ($h = 0; $h <= 24; $h++) {
            $horas[$h] = sprintf('%02d:00', $h);
        }
        $settings->add(new admin_setting_configselect(
            'local_flowsupervisor/workfrom',
            new lang_string('settings:workfrom', 'local_flowsupervisor'),
            new lang_string('settings:workfrom_desc', 'local_flowsupervisor'),
            0,
            $horas
        ));
        $settings->add(new admin_setting_configselect(
            'local_flowsupervisor/workto',
            new lang_string('settings:workto', 'local_flowsupervisor'),
            new lang_string('settings:workto_desc', 'local_flowsupervisor'),
            24,
            $horas
        ));
        $settings->add(new \local_flowsupervisor\admin\setting_localholidays(
            'local_flowsupervisor/localholidays',
            new lang_string('settings:localholidays', 'local_flowsupervisor'),
            new lang_string('settings:localholidays_desc', 'local_flowsupervisor'),
            ''
        ));

        // Quality index.
        $settings->add(new admin_setting_heading(
            'local_flowsupervisor/header_index',
            new lang_string('settings:index', 'local_flowsupervisor'),
            new lang_string('settings:index_desc', 'local_flowsupervisor')
        ));
        foreach (\local_flowsupervisor\local\index::DIMENSIONS as $dimension) {
            $settings->add(new admin_setting_configtext(
                'local_flowsupervisor/weight_' . $dimension,
                new lang_string('settings:weight_' . $dimension, 'local_flowsupervisor'),
                new lang_string('settings:weight_desc', 'local_flowsupervisor'),
                \local_flowsupervisor\local\index::DEFAULTS['weight_' . $dimension],
                PARAM_INT,
                4
            ));
        }
        foreach (['green', 'amber'] as $umbral) {
            $settings->add(new admin_setting_configtext(
                'local_flowsupervisor/' . $umbral,
                new lang_string('settings:' . $umbral, 'local_flowsupervisor'),
                new lang_string('settings:' . $umbral . '_desc', 'local_flowsupervisor'),
                \local_flowsupervisor\local\index::DEFAULTS[$umbral],
                PARAM_INT,
                4
            ));
        }
        $settings->add(new admin_setting_configtext(
            'local_flowsupervisor/dynamictarget',
            new lang_string('settings:dynamictarget', 'local_flowsupervisor'),
            new lang_string('settings:dynamictarget_desc', 'local_flowsupervisor'),
            \local_flowsupervisor\local\index::DEFAULTS['dynamictarget'],
            PARAM_INT,
            4
        ));

        // Alerts.
        $settings->add(new admin_setting_heading(
            'local_flowsupervisor/header_alerts',
            new lang_string('settings:alerts', 'local_flowsupervisor'),
            new lang_string('settings:alerts_desc', 'local_flowsupervisor')
        ));
        foreach (['alertstutor', 'alertscoordination', 'weeklysummary'] as $clave) {
            $settings->add(new admin_setting_configcheckbox(
                'local_flowsupervisor/' . $clave,
                new lang_string('settings:' . $clave, 'local_flowsupervisor'),
                new lang_string('settings:' . $clave . '_desc', 'local_flowsupervisor'),
                1
            ));
        }
        $horasaviso = [];
        for ($h = 0; $h <= 24; $h++) {
            $horasaviso[$h] = sprintf('%02d:00', $h);
        }
        $settings->add(new admin_setting_configselect(
            'local_flowsupervisor/alertfrom',
            new lang_string('settings:alertfrom', 'local_flowsupervisor'),
            new lang_string('settings:alertfrom_desc', 'local_flowsupervisor'),
            9,
            $horasaviso
        ));
        $settings->add(new admin_setting_configselect(
            'local_flowsupervisor/alertto',
            new lang_string('settings:alertto', 'local_flowsupervisor'),
            new lang_string('settings:alertto_desc', 'local_flowsupervisor'),
            18,
            $horasaviso
        ));
        $settings->add(new admin_setting_configtext(
            'local_flowsupervisor/alertgapdays',
            new lang_string('settings:alertgapdays', 'local_flowsupervisor'),
            new lang_string('settings:alertgapdays_desc', 'local_flowsupervisor'),
            5,
            PARAM_INT,
            4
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
        $settings->add(new admin_setting_configcheckbox(
            'local_flowsupervisor/primarynav',
            new lang_string('settings:primarynav', 'local_flowsupervisor'),
            new lang_string('settings:primarynav_desc', 'local_flowsupervisor'),
            1
        ));
        $settings->add(new admin_setting_description(
            'local_flowsupervisor/workersinfo',
            new lang_string('workers:title', 'local_flowsupervisor'),
            new lang_string(
                'settings:workersinfo_desc',
                'local_flowsupervisor',
                (new moodle_url('/local/flowsupervisor/workers.php'))->out()
            )
        ));
        $anios = [0 => new lang_string('never')];
        for ($i = 1; $i <= 10; $i++) {
            $anios[$i] = $i;
        }
        $settings->add(new admin_setting_configselect(
            'local_flowsupervisor/retentionyears',
            new lang_string('settings:retentionyears', 'local_flowsupervisor'),
            new lang_string('settings:retentionyears_desc', 'local_flowsupervisor'),
            4,
            $anios
        ));

        // AI reply drafts.
        $settings->add(new admin_setting_heading(
            'local_flowsupervisor/header_ai',
            new lang_string('settings:ai', 'local_flowsupervisor'),
            new lang_string('settings:ai_desc', 'local_flowsupervisor')
        ));
        $settings->add(new admin_setting_configselect(
            'local_flowsupervisor/aidrafts',
            new lang_string('settings:aidrafts', 'local_flowsupervisor'),
            new lang_string('settings:aidrafts_desc', 'local_flowsupervisor'),
            \local_flowsupervisor\local\ai_drafts::OFF,
            [
                \local_flowsupervisor\local\ai_drafts::OFF => new lang_string('settings:aidrafts_off', 'local_flowsupervisor'),
                \local_flowsupervisor\local\ai_drafts::CHOSEN =>
                    new lang_string('settings:aidrafts_chosen', 'local_flowsupervisor'),
                \local_flowsupervisor\local\ai_drafts::ALL => new lang_string('settings:aidrafts_all', 'local_flowsupervisor'),
            ]
        ));
        $settings->add(new admin_setting_configtext(
            'local_flowsupervisor/inactivedays',
            new lang_string('settings:inactivedays', 'local_flowsupervisor'),
            new lang_string('settings:inactivedays_desc', 'local_flowsupervisor'),
            7,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_flowsupervisor/aidisclose',
            new lang_string('settings:aidisclose', 'local_flowsupervisor'),
            new lang_string('settings:aidisclose_desc', 'local_flowsupervisor'),
            0
        ));
    }

    $ADMIN->add('localplugins', $settings);
}
