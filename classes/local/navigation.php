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
 * Who reaches the screens from the navigation: the entry "Tutor supervision" in the primary
 * navigation, and the tutoring view of a course opened from the record of a tutor.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class navigation {
    /** @var string Key of the node in the primary navigation. */
    public const NODEKEY = 'local_flowsupervisor_panel';

    /** @var array<int, bool> Answers for this request, by user. */
    private static $vistos = [];

    /**
     * Whether a person gets the entry "Tutor supervision" in the primary navigation: whoever may see
     * every tutor of the site or the tutors of some category, unless the setting hides it. Without a
     * valid licence only the site administrators get it, so they can reach the licence page.
     *
     * @param int $userid
     * @return bool
     */
    public static function show_entry(int $userid): bool {
        if ($userid <= 0 || isguestuser($userid)) {
            return false;
        }
        if (get_config('local_flowsupervisor', 'primarynav') === '0') {
            return false;
        }
        if (is_siteadmin($userid)) {
            return true;
        }
        if (!licencia::desbloqueado()) {
            return false;
        }
        if (!array_key_exists($userid, self::$vistos)) {
            self::$vistos[$userid] = self::may_see_tutors($userid);
        }
        return self::$vistos[$userid];
    }

    /**
     * Forgets the answers kept for this request (tests and role changes in the same request).
     *
     * @return void
     */
    public static function reset(): void {
        self::$vistos = [];
    }

    /**
     * Whether a person may see the tutors of the site or of at least one category. Only the contexts
     * where the person holds a role are checked (a role in a category reaches its subcategories), so
     * a site with many categories does not cost a check per category on every page.
     *
     * @param int $userid
     * @return bool
     */
    private static function may_see_tutors(int $userid): bool {
        global $DB;
        $sistema = \context_system::instance();
        if (has_capability('local/flowsupervisor:viewall', $sistema, $userid)) {
            return true;
        }
        if (has_capability('local/flowsupervisor:viewcategory', $sistema, $userid)) {
            return true;
        }
        $sql = "SELECT DISTINCT x.instanceid
                  FROM {role_assignments} ra
                  JOIN {context} x ON x.id = ra.contextid AND x.contextlevel = :nivel
                 WHERE ra.userid = :u";
        foreach ($DB->get_fieldset_sql($sql, ['nivel' => CONTEXT_COURSECAT, 'u' => $userid]) as $categoria) {
            $contexto = \context_coursecat::instance((int)$categoria, IGNORE_MISSING);
            if ($contexto && has_capability('local/flowsupervisor:viewcategory', $contexto, $userid)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether a person may open the tutoring view of a course: whoever sees every tutor, the
     * coordination of its category, or whoever has the capability in the course itself.
     *
     * @param int $userid
     * @param \stdClass $course
     * @return bool
     */
    public static function can_view_course(int $userid, \stdClass $course): bool {
        if (has_capability('local/flowsupervisor:viewall', \context_system::instance(), $userid)) {
            return true;
        }
        $categoria = \context_coursecat::instance((int)$course->category, IGNORE_MISSING);
        if ($categoria && has_capability('local/flowsupervisor:viewcategory', $categoria, $userid)) {
            return true;
        }
        return has_capability('local/flowsupervisor:viewcourse', \context_course::instance((int)$course->id), $userid);
    }
}
