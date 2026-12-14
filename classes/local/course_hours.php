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

namespace local_flowsupervisor\local;

/**
 * The "Course hours" field: a number custom field of courses, created on install in its own
 * category, filled in the course settings like the start date. Courses created before the plugin
 * have it empty until someone fills it in.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_hours {
    /** @var string Short name of the custom field. */
    public const FIELD = 'flowsupervisor_hours';

    /**
     * Creates the field (and its category) if it does not exist.
     *
     * @return void
     */
    public static function ensure_field(): void {
        global $DB;
        if ($DB->record_exists('customfield_field', ['shortname' => self::FIELD])) {
            return;
        }
        $handler = \core_course\customfield\course_handler::create();
        $nombre = get_string('nav:title', 'local_flowsupervisor');
        $categoria = null;
        foreach ($handler->get_categories_with_fields() as $c) {
            if ($c->get('name') === $nombre) {
                $categoria = $c;
                break;
            }
        }
        $categoriaid = $categoria ? $categoria->get('id') : $handler->create_category($nombre);
        $categoria = \core_customfield\category_controller::create($categoriaid);
        $campo = \core_customfield\field_controller::create(0, (object)['type' => 'number'], $categoria);
        \core_customfield\api::save_field_configuration($campo, (object)[
            'shortname' => self::FIELD,
            'name' => get_string('coursehours', 'local_flowsupervisor'),
            'description' => get_string('coursehours_help', 'local_flowsupervisor'),
            'descriptionformat' => FORMAT_HTML,
            'configdata' => [
                'required' => 0,
                'uniquevalues' => 0,
                'locked' => 0,
                'visibility' => \core_course\customfield\course_handler::NOTVISIBLE,
                'decimalplaces' => 1,
                'minimumvalue' => 0,
                'maximumvalue' => '',
                'display' => '{value}',
                'displaywhenzero' => 0,
                'defaultvalue' => '',
            ],
        ]);
    }

    /**
     * Renames the category of the field from the product name to the name users see ("Tutor
     * supervision"), on sites installed before 0.10.5. A name the centre chose itself is kept.
     *
     * @return void
     */
    public static function rename_category(): void {
        global $DB;
        $categoriaid = $DB->get_field('customfield_field', 'categoryid', ['shortname' => self::FIELD]);
        if (!$categoriaid) {
            return;
        }
        $categoria = $DB->get_record('customfield_category', ['id' => $categoriaid]);
        if (!$categoria || !in_array($categoria->name, ['Supervisor Flow', 'Tutor supervision'], true)) {
            return;
        }
        $nombre = get_string('nav:title', 'local_flowsupervisor');
        if ($categoria->name !== $nombre) {
            $DB->set_field('customfield_category', 'name', $nombre, ['id' => $categoriaid]);
            \cache_helper::purge_by_event('changesincoursecat');
        }
    }

    /**
     * Hours of a course, or null if the field is empty.
     *
     * @param int $courseid
     * @return float|null
     */
    public static function get(int $courseid): ?float {
        global $DB;
        $sql = "SELECT d.decvalue
                  FROM {customfield_data} d
                  JOIN {customfield_field} f ON f.id = d.fieldid
                 WHERE f.shortname = :campo AND d.instanceid = :curso";
        $valor = $DB->get_field_sql($sql, ['campo' => self::FIELD, 'curso' => $courseid]);
        return ($valor === false || $valor === null || $valor === '') ? null : (float)$valor;
    }

    /**
     * Saves the hours of a course.
     *
     * @param int $courseid
     * @param float $hours
     * @return void
     */
    public static function set(int $courseid, float $hours): void {
        self::ensure_field();
        $handler = \core_course\customfield\course_handler::create();
        $handler->instance_form_save((object)['id' => $courseid, 'customfield_' . self::FIELD => $hours]);
    }
}
