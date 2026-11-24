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

namespace local_flowsupervisor\reportbuilder\datasource;

use core_reportbuilder\datasource;
use core_reportbuilder\local\entities\course;
use core_reportbuilder\local\entities\user;
use lang_string;
use local_flowsupervisor\reportbuilder\local\entities\tutor_index;
use local_flowsupervisor\reportbuilder\local\entities\tutor_week;

/**
 * Source "Tutor activity" of the report builder: one row per tutor, week and scope of the index
 * (all their courses, or one course), with the closed week of that tutor against the minimum.
 *
 * Only for those who may see every tutor of the site.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tutor_activity extends datasource {
    /**
     * Name of the source.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('rb:source', 'local_flowsupervisor');
    }

    /**
     * Only for those who see every tutor.
     *
     * @return bool
     */
    public static function is_available(): bool {
        return has_capability('local/flowsupervisor:viewall', \context_system::instance());
    }

    /**
     * Tables and entities.
     *
     * @return void
     */
    protected function initialise(): void {
        $indice = new tutor_index();
        $ai = $indice->get_table_alias('local_flowsupervisor_index');
        $this->set_main_table('local_flowsupervisor_index', $ai);
        $this->add_entity($indice);

        $tutor = new user();
        $tutor->set_entity_name('tutor');
        $tutor->set_entity_title(new lang_string('rb:entity_tutor', 'local_flowsupervisor'));
        $au = $tutor->get_table_alias('user');
        $this->add_entity($tutor->add_join("JOIN {user} {$au} ON {$au}.id = {$ai}.userid"));

        $curso = new course();
        $ac = $curso->get_table_alias('course');
        $this->add_entity($curso->add_join("LEFT JOIN {course} {$ac} ON {$ac}.id = {$ai}.courseid"));

        $semana = new tutor_week();
        $aw = $semana->get_table_alias('local_flowsupervisor_week');
        $this->add_entity($semana->add_join("LEFT JOIN {local_flowsupervisor_week} {$aw}
            ON {$aw}.userid = {$ai}.userid AND {$aw}.weekstart = {$ai}.weekstart"));

        $this->add_all_from_entities();
    }

    /**
     * Columns of a new report.
     *
     * @return string[]
     */
    public function get_default_columns(): array {
        return [
            'tutor:fullname',
            'course:fullname',
            'tutor_index:weekstart',
            'tutor_week:hours',
            'tutor_week:minhours',
            'tutor_week:met',
            'tutor_index:score',
            'tutor_index:light',
        ];
    }

    /**
     * Sorting of a new report.
     *
     * @return int[]
     */
    public function get_default_column_sorting(): array {
        return ['tutor_index:weekstart' => SORT_DESC];
    }

    /**
     * Filters of a new report.
     *
     * @return string[]
     */
    public function get_default_filters(): array {
        return ['tutor_index:weekstart', 'tutor_index:light', 'tutor_week:met'];
    }

    /**
     * Conditions of a new report.
     *
     * @return string[]
     */
    public function get_default_conditions(): array {
        return ['tutor_index:allcourses'];
    }

    /**
     * Values of the conditions of a new report: the index for all the courses of each tutor.
     *
     * @return array
     */
    public function get_default_condition_values(): array {
        return ['tutor_index:allcourses_operator' => \core_reportbuilder\local\filters\boolean_select::CHECKED];
    }
}
