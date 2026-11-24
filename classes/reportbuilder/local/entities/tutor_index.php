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

namespace local_flowsupervisor\reportbuilder\local\entities;

use core_reportbuilder\local\filters\boolean_select;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\number;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\helpers\format;
use core_reportbuilder\local\report\column;
use lang_string;
use local_flowsupervisor\local\index;

/**
 * Weekly index of a tutor, for all their courses or for one: the saved snapshot of each week.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tutor_index extends flow_entity {
    /**
     * Tables of the entity.
     *
     * @return string[]
     */
    protected function get_default_tables(): array {
        return ['local_flowsupervisor_index'];
    }

    /**
     * Title of the entity.
     *
     * @return lang_string
     */
    protected function get_default_entity_title(): lang_string {
        return new lang_string('rb:entity_index', 'local_flowsupervisor');
    }

    /**
     * Columns.
     *
     * @return column[]
     */
    protected function columns(): array {
        $a = $this->get_table_alias('local_flowsupervisor_index');
        $todos = "CASE WHEN {$a}.courseid = 0 THEN 1 ELSE 0 END";
        $columnas = [
            $this->column('weekstart', 'rb:weekstart', column::TYPE_TIMESTAMP, "{$a}.weekstart")
                ->add_callback([format::class, 'userdate'], get_string('strftimedatefullshort', 'core_langconfig')),
            $this->column('allcourses', 'rb:allcourses', column::TYPE_BOOLEAN, $todos, 'allcourses')
                ->add_callback([format::class, 'boolean_as_text']),
            $this->column('score', 'panel:col_index', column::TYPE_FLOAT, "{$a}.score")
                ->add_callback([self::class, 'format_score']),
            $this->column('light', 'export:light', column::TYPE_TEXT, "{$a}.light")
                ->add_callback([self::class, 'format_light']),
        ];
        foreach (index::DIMENSIONS as $d) {
            $columnas[] = $this->column($d, 'dimension:' . $d, column::TYPE_FLOAT, "{$a}.{$d}score")
                ->add_callback([self::class, 'format_score']);
        }
        return $columnas;
    }

    /**
     * Filters, also used as conditions.
     *
     * @return \core_reportbuilder\local\report\filter[]
     */
    protected function filters(): array {
        $a = $this->get_table_alias('local_flowsupervisor_index');
        $luces = [];
        foreach ([index::GREEN, index::AMBER, index::RED] as $luz) {
            $luces[$luz] = get_string('light:' . $luz, 'local_flowsupervisor');
        }
        return [
            $this->filter(date::class, 'weekstart', 'rb:weekstart', "{$a}.weekstart"),
            $this->filter(boolean_select::class, 'allcourses', 'rb:allcourses', "CASE WHEN {$a}.courseid = 0 THEN 1 ELSE 0 END"),
            $this->filter(number::class, 'score', 'panel:col_index', "{$a}.score"),
            $this->filter(select::class, 'light', 'export:light', "{$a}.light")->set_options($luces),
        ];
    }
}
