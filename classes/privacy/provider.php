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

namespace local_flowsupervisor\privacy;

use core_privacy\local\metadata\collection;

/**
 * Privacy provider of Supervisor Flow.
 *
 * Phase 1 only declares the licence check; the tutor data is declared by the phase that stores it.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements \core_privacy\local\metadata\provider {
    /**
     * Describe what the plugin stores and sends.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_flowsupervisor_session', [
            'userid' => 'privacy:metadata:session:userid',
            'timestart' => 'privacy:metadata:session:timestart',
            'timeend' => 'privacy:metadata:session:timeend',
            'seconds' => 'privacy:metadata:session:seconds',
            'ip' => 'privacy:metadata:session:ip',
        ], 'privacy:metadata:session');
        $collection->add_database_table('local_flowsupervisor_day', [
            'userid' => 'privacy:metadata:day:userid',
            'courseid' => 'privacy:metadata:day:courseid',
            'seconds' => 'privacy:metadata:day:seconds',
        ], 'privacy:metadata:day');
        $collection->add_database_table('local_flowsupervisor_week', [
            'userid' => 'privacy:metadata:week:userid',
            'seconds' => 'privacy:metadata:week:seconds',
            'met' => 'privacy:metadata:week:met',
        ], 'privacy:metadata:week');
        $collection->add_database_table('local_flowsupervisor_periodcourse', [
            'courseid' => 'privacy:metadata:periodcourse:courseid',
            'seconds' => 'privacy:metadata:periodcourse:seconds',
            'met' => 'privacy:metadata:periodcourse:met',
        ], 'privacy:metadata:periodcourse');
        $collection->add_database_table('local_flowsupervisor_flag', [
            'userid' => 'privacy:metadata:flag:userid',
            'ip1' => 'privacy:metadata:flag:ip1',
            'ip2' => 'privacy:metadata:flag:ip2',
        ], 'privacy:metadata:flag');
        $collection->add_database_table('local_flowsupervisor_pending', [
            'courseid' => 'privacy:metadata:pending:courseid',
            'learnerid' => 'privacy:metadata:pending:learnerid',
            'tutorid' => 'privacy:metadata:pending:tutorid',
            'closedby' => 'privacy:metadata:pending:closedby',
            'timeopened' => 'privacy:metadata:pending:timeopened',
            'timeclosed' => 'privacy:metadata:pending:timeclosed',
            'seconds' => 'privacy:metadata:pending:seconds',
        ], 'privacy:metadata:pending');
        $collection->add_database_table('local_flowsupervisor_index', [
            'userid' => 'privacy:metadata:index:userid',
            'courseid' => 'privacy:metadata:index:courseid',
            'weekstart' => 'privacy:metadata:index:weekstart',
            'score' => 'privacy:metadata:index:score',
        ], 'privacy:metadata:index');
        $collection->add_external_location_link('licencias_formaflow', [
            'wwwroot' => 'privacy:metadata:licencias_formaflow:wwwroot',
            'siteidentifier' => 'privacy:metadata:licencias_formaflow:siteidentifier',
            'clave' => 'privacy:metadata:licencias_formaflow:clave',
            'moodle_release' => 'privacy:metadata:licencias_formaflow:moodle_release',
            'plugin_version' => 'privacy:metadata:licencias_formaflow:plugin_version',
        ], 'privacy:metadata:licencias_formaflow');
        return $collection;
    }
}
