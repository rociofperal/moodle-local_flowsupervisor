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

use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use lang_string;

/**
 * Common part of the entities of Supervisor Flow: the same setup on Moodle 4.5 (where initialise()
 * is abstract) and on later versions, and the formats of their values.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class flow_entity extends base {
    /**
     * Columns of the entity.
     *
     * @return column[]
     */
    abstract protected function columns(): array;

    /**
     * Filters of the entity, also used as conditions.
     *
     * @return filter[]
     */
    abstract protected function filters(): array;

    /**
     * Columns, filters and conditions.
     *
     * @return base
     */
    public function initialise(): base {
        foreach ($this->columns() as $column) {
            $this->add_column($column);
        }
        foreach ($this->filters() as $filter) {
            $this->add_filter($filter);
        }
        foreach ($this->filters() as $condition) {
            $this->add_condition($condition);
        }
        return $this;
    }

    /**
     * A new column of this entity.
     *
     * @param string $name
     * @param string $string String of the plugin for the header.
     * @param int $type
     * @param string $sql
     * @param string $alias
     * @return column
     */
    protected function column(string $name, string $string, int $type, string $sql, string $alias = ''): column {
        return (new column($name, new lang_string($string, 'local_flowsupervisor'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type($type)
            ->add_field($sql, $alias)
            ->set_is_sortable(true);
    }

    /**
     * A new filter of this entity.
     *
     * @param string $class
     * @param string $name
     * @param string $string String of the plugin for the header.
     * @param string $sql
     * @return filter
     */
    protected function filter(string $class, string $name, string $string, string $sql): filter {
        return (new filter($class, $name, new lang_string($string, 'local_flowsupervisor'), $this->get_entity_name(), $sql))
            ->add_joins($this->get_joins());
    }

    /**
     * Seconds as decimal hours.
     *
     * @param mixed $value
     * @return string
     */
    public static function format_hours($value): string {
        return $value === null || $value === '' ? '' : format_float((float)$value, 2);
    }

    /**
     * A score of 0 to 100 shown as a whole number.
     *
     * @param mixed $value
     * @return string
     */
    public static function format_score($value): string {
        return $value === null || $value === '' ? '' : (string)(int)round((float)$value);
    }

    /**
     * Name of a traffic light.
     *
     * @param mixed $value
     * @return string
     */
    public static function format_light($value): string {
        return get_string('light:' . ((string)$value !== '' ? $value : 'neutral'), 'local_flowsupervisor');
    }
}
