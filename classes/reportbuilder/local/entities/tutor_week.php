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
use core_reportbuilder\local\filters\number;
use core_reportbuilder\local\helpers\format;
use core_reportbuilder\local\report\column;
use lang_string;

/**
 * Closed week of a tutor against the weekly minimum: hours, days, the minimum that applied and
 * whether it was met.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tutor_week extends flow_entity {
    /**
     * Tables of the entity.
     *
     * @return string[]
     */
    protected function get_default_tables(): array {
        return ['local_flowsupervisor_week'];
    }

    /**
     * Title of the entity.
     *
     * @return lang_string
     */
    protected function get_default_entity_title(): lang_string {
        return new lang_string('rb:entity_week', 'local_flowsupervisor');
    }

    /**
     * Columns.
     *
     * @return column[]
     */
    protected function columns(): array {
        $a = $this->get_table_alias('local_flowsupervisor_week');
        return [
            $this->column('hours', 'export:hours', column::TYPE_FLOAT, "{$a}.seconds / 3600.0", 'hours')
                ->add_callback([self::class, 'format_hours']),
            $this->column('days', 'export:days', column::TYPE_INTEGER, "{$a}.days"),
            $this->column('minhours', 'export:weekmin', column::TYPE_FLOAT, "{$a}.minseconds / 3600.0", 'minhours')
                ->add_callback([self::class, 'format_hours']),
            $this->column('mindays', 'export:mindays', column::TYPE_INTEGER, "{$a}.mindays"),
            $this->column('met', 'export:met', column::TYPE_BOOLEAN, "{$a}.met")
                ->add_callback([format::class, 'boolean_as_text']),
        ];
    }

    /**
     * Filters, also used as conditions.
     *
     * @return \core_reportbuilder\local\report\filter[]
     */
    protected function filters(): array {
        $a = $this->get_table_alias('local_flowsupervisor_week');
        return [
            $this->filter(number::class, 'hours', 'export:hours', "{$a}.seconds / 3600.0"),
            $this->filter(number::class, 'days', 'export:days', "{$a}.days"),
            $this->filter(boolean_select::class, 'met', 'export:met', "{$a}.met"),
        ];
    }
}
