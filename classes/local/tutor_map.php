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
 * Who tutors what (specification, section 3).
 *
 * The plugin never classifies people, only their role in each course: someone is a tutor in a course
 * where they hold one of the tutoring roles of the `tutorroles` setting, assigned in the course or
 * inherited from its categories (never from the system context). In a course with separate groups,
 * a tutor who belongs to groups tutors only those groups; a tutor in no group tutors the whole course.
 * A person's activity as a learner in other courses is never part of their tutor figures.
 *
 * A learner is a user with an active enrolment and a role of the student archetype in the course.
 * A running course is visible, has started and has not ended (an end date of 0 never ends).
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tutor_map {
    /** @var int Maximum learners per tutor in e-learning (Orden TMS/369/2019). */
    public const RATIO = 80;

    /**
     * Running courses at a given time, keyed by id.
     *
     * @param int $now
     * @return array<int, \stdClass> id, fullname, shortname, category, groupmode, startdate, enddate
     */
    public static function running_courses(int $now): array {
        global $DB;
        $sql = "SELECT id, fullname, shortname, category, groupmode, startdate, enddate
                  FROM {course}
                 WHERE id <> :site
                   AND visible = 1
                   AND startdate <= :ahora1
                   AND (enddate = 0 OR enddate >= :ahora2)
              ORDER BY id";
        $cursos = [];
        foreach ($DB->get_records_sql($sql, ['site' => SITEID, 'ahora1' => $now, 'ahora2' => $now]) as $c) {
            $cursos[(int)$c->id] = $c;
        }
        return $cursos;
    }

    /**
     * Role ids that count as tutoring, from the setting.
     *
     * @return int[]
     */
    public static function tutor_role_ids(): array {
        $ids = array_map('intval', explode(',', (string)get_config('local_flowsupervisor', 'tutorroles')));
        return array_values(array_filter($ids));
    }

    /**
     * Role ids of the student archetype.
     *
     * @return int[]
     */
    public static function learner_role_ids(): array {
        return array_map('intval', array_keys(get_archetype_roles('student')));
    }

    /**
     * Tutors of a course: tutoring roles in the course or its categories.
     *
     * @param int $courseid
     * @return array<int, int> userid => userid
     */
    public static function course_tutors(int $courseid): array {
        global $DB;
        $roles = self::tutor_role_ids();
        if (!$roles) {
            return [];
        }
        $contexto = \context_course::instance($courseid);
        $contextos = array_diff($contexto->get_parent_context_ids(true), [\context_system::instance()->id]);
        [$inroles, $proles] = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED, 'r');
        [$inctx, $pctx] = $DB->get_in_or_equal($contextos, SQL_PARAMS_NAMED, 'c');
        $sql = "SELECT DISTINCT ra.userid
                  FROM {role_assignments} ra
                  JOIN {user} u ON u.id = ra.userid AND u.deleted = 0
                 WHERE ra.roleid $inroles
                   AND ra.contextid $inctx";
        $ids = array_map('intval', $DB->get_fieldset_sql($sql, $proles + $pctx));
        sort($ids);
        return $ids ? array_combine($ids, $ids) : [];
    }

    /**
     * Active learners of a course, optionally only those of some groups.
     *
     * @param int $courseid
     * @param int[] $groupids Empty for the whole course.
     * @param int $exclude A user never counted as a learner (the tutor asking).
     * @return array<int, int> userid => userid
     */
    public static function course_learners(int $courseid, array $groupids = [], int $exclude = 0): array {
        global $DB;
        $roles = self::learner_role_ids();
        if (!$roles) {
            return [];
        }
        $contexto = \context_course::instance($courseid);
        [$esql, $eparams] = get_enrolled_sql($contexto, '', 0, true);
        [$inroles, $proles] = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED, 'lr');
        $grupos = '';
        $pgrupos = [];
        if ($groupids) {
            [$ingrupos, $pgrupos] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED, 'g');
            $grupos = "JOIN {groups_members} gm ON gm.userid = u.id AND gm.groupid $ingrupos";
        }
        $sql = "SELECT DISTINCT u.id
                  FROM {user} u
                  JOIN ($esql) je ON je.id = u.id
                  JOIN {role_assignments} ra ON ra.userid = u.id AND ra.contextid = :ctx AND ra.roleid $inroles
                  $grupos
                 WHERE u.deleted = 0
                   AND u.id <> :excluir";
        $params = $eparams + $proles + $pgrupos + ['ctx' => $contexto->id, 'excluir' => $exclude];
        $ids = array_map('intval', $DB->get_fieldset_sql($sql, $params));
        sort($ids);
        return $ids ? array_combine($ids, $ids) : [];
    }

    /**
     * The groups a tutor answers for in a course, or [] for the whole course.
     *
     * @param int $tutorid
     * @param \stdClass $course With id and groupmode.
     * @return int[]
     */
    public static function tutor_groups(int $tutorid, \stdClass $course): array {
        if ((int)$course->groupmode !== SEPARATEGROUPS) {
            return [];
        }
        return array_map('intval', array_keys(groups_get_all_groups((int)$course->id, $tutorid)));
    }

    /**
     * Learners a tutor answers for in a course.
     *
     * @param int $tutorid
     * @param int $courseid
     * @return array<int, int> userid => userid
     */
    public static function learners(int $tutorid, int $courseid): array {
        $curso = get_course($courseid);
        return self::course_learners($courseid, self::tutor_groups($tutorid, $curso), $tutorid);
    }

    /**
     * Every tutor of the running courses, with the ids of the courses they tutor.
     *
     * @param int $now
     * @return array<int, int[]> userid => course ids, ascending
     */
    public static function all_tutors(int $now): array {
        $mapa = [];
        foreach (self::running_courses($now) as $id => $curso) {
            foreach (self::course_tutors($id) as $userid) {
                $mapa[$userid][] = $id;
            }
        }
        ksort($mapa);
        return $mapa;
    }

    /**
     * Running courses a person tutors.
     *
     * @param int $tutorid
     * @param int $now
     * @return array<int, \stdClass> id => course
     */
    public static function tutor_courses(int $tutorid, int $now): array {
        $cursos = [];
        foreach (self::running_courses($now) as $id => $curso) {
            if (isset(self::course_tutors($id)[$tutorid])) {
                $cursos[$id] = $curso;
            }
        }
        return $cursos;
    }

    /**
     * Ids of the running courses a person tutors, cached for five minutes: asked on every page and
     * every heartbeat.
     *
     * @param int $tutorid
     * @param int $now
     * @return int[]
     */
    public static function cached_tutor_courses(int $tutorid, int $now): array {
        $cache = \cache::make('local_flowsupervisor', 'tutorcourses');
        $ids = $cache->get($tutorid);
        if ($ids === false) {
            $ids = array_keys(self::tutor_courses($tutorid, $now));
            $cache->set($tutorid, $ids);
        }
        return array_map('intval', $ids);
    }

    /**
     * Distinct active learners across all the running courses a person tutors.
     *
     * @param int $tutorid
     * @param int $now
     * @return int
     */
    public static function load(int $tutorid, int $now): int {
        $todos = [];
        foreach (self::tutor_courses($tutorid, $now) as $id => $curso) {
            $todos += self::course_learners($id, self::tutor_groups($tutorid, $curso), $tutorid);
        }
        return count($todos);
    }

    /**
     * Whether a tutor has more active learners than the legal ratio.
     *
     * @param int $tutorid
     * @param int $now
     * @return bool
     */
    public static function over_ratio(int $tutorid, int $now): bool {
        return self::load($tutorid, $now) > self::RATIO;
    }

    /**
     * Running courses with active learners and no tutor.
     *
     * @param int $now
     * @return array<int, \stdClass> id => course
     */
    public static function courses_without_tutor(int $now): array {
        $cursos = [];
        foreach (self::running_courses($now) as $id => $curso) {
            if (!self::course_tutors($id) && self::course_learners($id)) {
                $cursos[$id] = $curso;
            }
        }
        return $cursos;
    }

    /**
     * Tutors of running courses who never accessed that course.
     *
     * @param int $now
     * @return array<string, \stdClass> "userid-courseid" => {userid, courseid}
     */
    public static function tutors_never_accessed(int $now): array {
        global $DB;
        $filas = [];
        foreach (self::running_courses($now) as $id => $curso) {
            $tutores = self::course_tutors($id);
            if (!$tutores) {
                continue;
            }
            [$in, $params] = $DB->get_in_or_equal(array_values($tutores), SQL_PARAMS_NAMED);
            $entraron = $DB->get_fieldset_select(
                'user_lastaccess',
                'userid',
                "courseid = :c AND userid $in",
                $params + ['c' => $id]
            );
            foreach (array_diff($tutores, array_map('intval', $entraron)) as $userid) {
                $filas[$userid . '-' . $id] = (object)['userid' => $userid, 'courseid' => $id];
            }
        }
        return $filas;
    }
}
