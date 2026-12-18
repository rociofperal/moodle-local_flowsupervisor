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
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider of Supervisor Flow.
 *
 * Where each row lives:
 *  - System context: what belongs to the tutor as a whole, not to one course: connection sessions,
 *    signs of a shared account, closed control periods (with the result of each course, which is part
 *    of the period), the tutor's own exception to the weekly minimum, the platform time (day rows of
 *    course 0) and the index for all their courses (index rows of course 0).
 *  - Course context: what has a course: the connection time in that course, its index and the pending
 *    items (as the learner, the tutor they belong to, or the tutor who closed them).
 *  - Rows that point to a course that no longer exists are reported, exported and deleted in the system
 *    context, so that nothing is left out.
 *
 * Deleting a learner deletes their pending items. Deleting a tutor deletes their own data and takes
 * them out of the learners' items (tutor and closed by become 0), so the learner's record is kept.
 * The licence check sends no personal data; it is declared as an external location.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string Condition of a row whose course does not exist (course 0 included), for alias t. */
    private const NOCOURSE = 'NOT EXISTS (SELECT 1 FROM {course} c WHERE c.id = t.courseid)';

    /** @var string[] Tables that belong to the tutor as a whole, all with userid. */
    private const TUTORWIDE = ['local_flowsupervisor_session', 'local_flowsupervisor_flag', 'local_flowsupervisor_week',
        'local_flowsupervisor_alert'];

    /** @var string[] Tables with userid and courseid. */
    private const PERCOURSE = ['local_flowsupervisor_day', 'local_flowsupervisor_index'];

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
        $collection->add_database_table('local_flowsupervisor_minimum', [
            'instanceid' => 'privacy:metadata:minimum:instanceid',
            'minseconds' => 'privacy:metadata:minimum:minseconds',
            'mindays' => 'privacy:metadata:minimum:mindays',
        ], 'privacy:metadata:minimum');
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
        $collection->add_database_table('local_flowsupervisor_alert', [
            'userid' => 'privacy:metadata:alert:userid',
            'itemkey' => 'privacy:metadata:alert:itemkey',
            'timesent' => 'privacy:metadata:alert:timesent',
        ], 'privacy:metadata:alert');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        $collection->add_database_table('local_flowsupervisor_aidraft', [
            'userid' => 'privacy:metadata:aidraft:userid',
            'courseid' => 'privacy:metadata:aidraft:courseid',
            'learnerid' => 'privacy:metadata:aidraft:learnerid',
            'timecreated' => 'privacy:metadata:aidraft:timecreated',
            'timesent' => 'privacy:metadata:aidraft:timesent',
            'edited' => 'privacy:metadata:aidraft:edited',
        ], 'privacy:metadata:aidraft');
        $collection->add_subsystem_link('core_ai', [], 'privacy:metadata:core_ai');
        $collection->add_external_location_link('formaflow_license_server', [
            'wwwroot' => 'privacy:metadata:licenseserver:wwwroot',
            'siteidentifier' => 'privacy:metadata:licenseserver:siteidentifier',
            'clave' => 'privacy:metadata:licenseserver:key',
            'moodle_release' => 'privacy:metadata:licenseserver:moodle_release',
            'plugin_version' => 'privacy:metadata:licenseserver:plugin_version',
        ], 'privacy:metadata:licenseserver');
        return $collection;
    }

    /**
     * Condition on the pending items of some people in any role, for alias t.
     *
     * @param array $userids
     * @return array [sql, params]
     */
    private static function pending_people(array $userids): array {
        global $DB;
        $partes = [];
        $params = [];
        foreach (['learnerid', 'tutorid', 'closedby'] as $campo) {
            [$in, $p] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, $campo);
            $partes[] = "t.$campo $in";
            $params += $p;
        }
        return ['(' . implode(' OR ', $partes) . ')', $params];
    }

    /**
     * Whether a user has rows in the system context.
     *
     * @param int $userid
     * @return bool
     */
    private static function in_system(int $userid): bool {
        global $DB;
        foreach (self::TUTORWIDE as $tabla) {
            if ($DB->record_exists($tabla, ['userid' => $userid])) {
                return true;
            }
        }
        if ($DB->record_exists('local_flowsupervisor_minimum', ['scope' => 'user', 'instanceid' => $userid])) {
            return true;
        }
        foreach (self::PERCOURSE as $tabla) {
            if ($DB->record_exists_sql("SELECT 1 FROM {{$tabla}} t WHERE t.userid = ? AND " . self::NOCOURSE, [$userid])) {
                return true;
            }
        }
        if (
            $DB->record_exists_sql("SELECT 1 FROM {local_flowsupervisor_aidraft} t
                                     WHERE (t.userid = ? OR t.learnerid = ?) AND " . self::NOCOURSE, [$userid, $userid])
        ) {
            return true;
        }
        [$quien, $params] = self::pending_people([$userid]);
        return $DB->record_exists_sql("SELECT 1 FROM {local_flowsupervisor_pending} t WHERE $quien AND " . self::NOCOURSE, $params);
    }

    /**
     * Contexts with data of a user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $lista = new contextlist();
        if (self::in_system($userid)) {
            $lista->add_system_context();
        }
        $params = ['nivel' => CONTEXT_COURSE, 'u' => $userid];
        foreach (self::PERCOURSE as $tabla) {
            $lista->add_from_sql("SELECT ctx.id
                                    FROM {context} ctx
                                    JOIN {{$tabla}} t ON t.courseid = ctx.instanceid AND ctx.contextlevel = :nivel
                                   WHERE t.userid = :u", $params);
        }
        [$quien, $pq] = self::pending_people([$userid]);
        $lista->add_from_sql("SELECT ctx.id
                                FROM {context} ctx
                                JOIN {local_flowsupervisor_pending} t ON t.courseid = ctx.instanceid AND ctx.contextlevel = :nivel
                               WHERE $quien", ['nivel' => CONTEXT_COURSE] + $pq);
        $lista->add_from_sql("SELECT ctx.id
                                FROM {context} ctx
                                JOIN {local_flowsupervisor_aidraft} t ON t.courseid = ctx.instanceid AND ctx.contextlevel = :nivel
                               WHERE t.userid = :u1 OR t.learnerid = :u2", ['nivel' => CONTEXT_COURSE, 'u1' => $userid,
            'u2' => $userid]);
        return $lista;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        $contexto = $userlist->get_context();
        if ($contexto instanceof \context_system) {
            foreach (self::TUTORWIDE as $tabla) {
                $userlist->add_from_sql('userid', "SELECT userid FROM {{$tabla}}", []);
            }
            $userlist->add_from_sql('instanceid', "SELECT instanceid FROM {local_flowsupervisor_minimum} WHERE scope = 'user'", []);
            foreach (self::PERCOURSE as $tabla) {
                $userlist->add_from_sql('userid', "SELECT userid FROM {{$tabla}} t WHERE " . self::NOCOURSE, []);
            }
            $donde = self::NOCOURSE;
            $params = [];
        } else if ($contexto instanceof \context_course) {
            $params = ['curso' => $contexto->instanceid];
            foreach (self::PERCOURSE as $tabla) {
                $userlist->add_from_sql('userid', "SELECT userid FROM {{$tabla}} WHERE courseid = :curso", $params);
            }
            $donde = 't.courseid = :curso';
        } else {
            return;
        }
        foreach (['learnerid', 'tutorid', 'closedby'] as $campo) {
            $userlist->add_from_sql($campo, "SELECT t.$campo FROM {local_flowsupervisor_pending} t
                                              WHERE $donde AND t.$campo > 0", $params);
        }
        foreach (['userid', 'learnerid'] as $campo) {
            $userlist->add_from_sql($campo, "SELECT t.$campo FROM {local_flowsupervisor_aidraft} t WHERE $donde", $params);
        }
    }

    /**
     * Rows of a user in a per-course table for a context.
     *
     * @param string $tabla
     * @param int $userid
     * @param \context $contexto
     * @return \stdClass[]
     */
    private static function rows(string $tabla, int $userid, \context $contexto): array {
        global $DB;
        [$donde, $params] = self::where_course($contexto);
        return array_values($DB->get_records_sql(
            "SELECT * FROM {{$tabla}} t WHERE t.userid = :u AND $donde ORDER BY t.id",
            $params + ['u' => $userid]
        ));
    }

    /**
     * Course condition of a context, for alias t: the course itself, or no existing course.
     *
     * @param \context $contexto
     * @return array [sql, params]
     */
    private static function where_course(\context $contexto): array {
        if ($contexto instanceof \context_course) {
            return ['t.courseid = :curso', ['curso' => $contexto->instanceid]];
        }
        return [self::NOCOURSE, []];
    }

    /**
     * Exports the data of a user.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        $ruta = [get_string('pluginname', 'local_flowsupervisor')];
        foreach ($contextlist->get_contexts() as $contexto) {
            if (!($contexto instanceof \context_system) && !($contexto instanceof \context_course)) {
                continue;
            }
            $datos = [];
            if ($contexto instanceof \context_system) {
                $datos += self::export_tutor_wide($userid);
            }
            $dias = array_map(fn($d) => (object)[
                'courseid' => (int)$d->courseid,
                'day' => transform::date($d->daystart),
                'seconds' => (int)$d->seconds,
                'sessions' => (int)$d->sessions,
            ], self::rows('local_flowsupervisor_day', $userid, $contexto));
            $indice = array_map(fn($i) => (object)[
                'courseid' => (int)$i->courseid,
                'week' => transform::date($i->weekstart),
                'presence' => $i->presencescore,
                'response' => $i->responsescore,
                'grading' => $i->gradingscore,
                'dynamic' => $i->dynamicscore,
                'score' => $i->score,
                'light' => $i->light,
            ], self::rows('local_flowsupervisor_index', $userid, $contexto));

            [$donde, $params] = self::where_course($contexto);
            [$quien, $pq] = self::pending_people([$userid]);
            $items = $DB->get_records_sql(
                "SELECT * FROM {local_flowsupervisor_pending} t WHERE $quien AND $donde ORDER BY t.id",
                $params + $pq
            );
            $pendientes = array_values(array_map(fn($p) => (object)[
                'role' => (int)$p->learnerid === $userid ? 'learner' : 'tutor',
                'type' => $p->type,
                'courseid' => (int)$p->courseid,
                'opened' => transform::datetime($p->timeopened),
                'deadline' => transform::datetime($p->deadline),
                'closed' => $p->timeclosed ? transform::datetime($p->timeclosed) : null,
                'closedbyyou' => transform::yesno((int)$p->closedby === $userid),
                'seconds' => (int)$p->seconds,
                'late' => transform::yesno($p->late),
            ], $items));

            $borradores = array_values(array_map(fn($b) => (object)[
                'role' => (int)$b->userid === $userid ? 'tutor' : 'learner',
                'kind' => $b->kind,
                'courseid' => (int)$b->courseid,
                'created' => transform::datetime($b->timecreated),
                'sent' => $b->timesent ? transform::datetime($b->timesent) : null,
                'edited' => transform::yesno($b->edited),
            ], $DB->get_records_sql(
                "SELECT * FROM {local_flowsupervisor_aidraft} t WHERE (t.userid = :b1 OR t.learnerid = :b2) AND $donde
                 ORDER BY t.id",
                $params + ['b1' => $userid, 'b2' => $userid]
            )));

            $bloques = ['days' => $dias, 'index' => $indice, 'pending' => $pendientes, 'aidrafts' => $borradores];
            foreach ($bloques as $clave => $filas) {
                if ($filas) {
                    $datos[$clave] = $filas;
                }
            }
            if ($datos) {
                writer::with_context($contexto)->export_data($ruta, (object)$datos);
            }
        }
    }

    /**
     * Tutor-wide data of a user: sessions, flags, periods and the minimum exception.
     *
     * @param int $userid
     * @return array
     */
    private static function export_tutor_wide(int $userid): array {
        global $DB;
        $datos = [];
        $sesiones = $DB->get_records('local_flowsupervisor_session', ['userid' => $userid], 'timestart, id');
        if ($sesiones) {
            $datos['sessions'] = array_values(array_map(fn($s) => (object)[
                'start' => transform::datetime($s->timestart),
                'end' => transform::datetime($s->timeend),
                'seconds' => (int)$s->seconds,
                'ip' => $s->ip,
                'source' => $s->source,
            ], $sesiones));
        }
        $marcas = $DB->get_records('local_flowsupervisor_flag', ['userid' => $userid], 'timecreated, id');
        if ($marcas) {
            $datos['flags'] = array_values(array_map(fn($f) => (object)[
                'time' => transform::datetime($f->timecreated),
                'ip1' => $f->ip1,
                'ip2' => $f->ip2,
            ], $marcas));
        }
        $periodos = $DB->get_records('local_flowsupervisor_week', ['userid' => $userid], 'weekstart, id');
        if ($periodos) {
            $datos['periods'] = [];
            foreach ($periodos as $p) {
                $cursos = $DB->get_records('local_flowsupervisor_periodcourse', ['periodid' => $p->id], 'courseid');
                $datos['periods'][] = (object)[
                    'start' => transform::date($p->weekstart),
                    'end' => transform::date($p->periodend),
                    'seconds' => (int)$p->seconds,
                    'days' => (int)$p->days,
                    'minseconds' => (int)$p->minseconds,
                    'mindays' => (int)$p->mindays,
                    'met' => transform::yesno($p->met),
                    'courses' => array_values(array_map(fn($c) => (object)[
                        'courseid' => (int)$c->courseid,
                        'seconds' => (int)$c->seconds,
                        'required' => (int)$c->required,
                        'met' => transform::yesno($c->met),
                    ], $cursos)),
                ];
            }
        }
        $avisos = $DB->get_records('local_flowsupervisor_alert', ['userid' => $userid], 'timesent, id');
        if ($avisos) {
            $datos['alerts'] = array_values(array_map(fn($a) => (object)[
                'about' => $a->itemkey,
                'sent' => transform::datetime($a->timesent),
            ], $avisos));
        }
        $minimo = $DB->get_record('local_flowsupervisor_minimum', ['scope' => 'user', 'instanceid' => $userid]);
        if ($minimo) {
            $datos['minimum'] = (object)['minseconds' => (int)$minimo->minseconds, 'mindays' => (int)$minimo->mindays];
        }
        return $datos;
    }

    /**
     * Deletes the data of every user in a context.
     *
     * @param \context $context
     * @return void
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context instanceof \context_system) {
            $DB->delete_records('local_flowsupervisor_periodcourse');
            foreach (self::TUTORWIDE as $tabla) {
                $DB->delete_records($tabla);
            }
            $DB->delete_records('local_flowsupervisor_minimum', ['scope' => 'user']);
        } else if (!($context instanceof \context_course)) {
            return;
        }
        [$donde, $params] = self::where_course($context);
        foreach (array_merge(self::PERCOURSE, ['local_flowsupervisor_pending', 'local_flowsupervisor_aidraft']) as $tabla) {
            self::delete_ids($tabla, $DB->get_fieldset_sql("SELECT t.id FROM {{$tabla}} t WHERE $donde", $params));
        }
    }

    /**
     * Deletes rows by id, in chunks (MySQL does not delete with a subquery on the same table).
     *
     * @param string $tabla
     * @param array $ids
     * @return void
     */
    private static function delete_ids(string $tabla, array $ids): void {
        global $DB;
        foreach (array_chunk($ids, 500) as $grupo) {
            $DB->delete_records_list($tabla, 'id', $grupo);
        }
    }

    /**
     * Deletes the data of a user in the approved contexts.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $contexto) {
            self::delete_users($contexto, [$userid]);
        }
    }

    /**
     * Deletes the data of some users in a context.
     *
     * @param approved_userlist $userlist
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $ids = array_map('intval', $userlist->get_userids());
        if ($ids) {
            self::delete_users($userlist->get_context(), $ids);
        }
    }

    /**
     * Deletes the data of some users in a context: their own rows, the pending items where they are
     * the learner, and their name taken out of the items where they are the tutor.
     *
     * @param \context $contexto
     * @param int[] $ids
     * @return void
     */
    private static function delete_users(\context $contexto, array $ids): void {
        global $DB;
        if (!($contexto instanceof \context_system) && !($contexto instanceof \context_course)) {
            return;
        }
        [$in, $pin] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'u');
        if ($contexto instanceof \context_system) {
            $DB->delete_records_select(
                'local_flowsupervisor_periodcourse',
                "periodid IN (SELECT id FROM {local_flowsupervisor_week} WHERE userid $in)",
                $pin
            );
            foreach (self::TUTORWIDE as $tabla) {
                $DB->delete_records_select($tabla, "userid $in", $pin);
            }
            $DB->delete_records_select('local_flowsupervisor_minimum', "scope = 'user' AND instanceid $in", $pin);
        }
        [$donde, $params] = self::where_course($contexto);
        foreach (self::PERCOURSE as $tabla) {
            self::delete_ids($tabla, $DB->get_fieldset_sql(
                "SELECT t.id FROM {{$tabla}} t WHERE t.userid $in AND $donde",
                $pin + $params
            ));
        }
        [$in2, $pin2] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'v');
        self::delete_ids('local_flowsupervisor_aidraft', $DB->get_fieldset_sql(
            "SELECT t.id FROM {local_flowsupervisor_aidraft} t WHERE (t.userid $in OR t.learnerid $in2) AND $donde",
            $pin + $pin2 + $params
        ));
        $pendientes = "SELECT t.id FROM {local_flowsupervisor_pending} t WHERE t.%s $in AND $donde";
        self::delete_ids('local_flowsupervisor_pending', $DB->get_fieldset_sql(sprintf($pendientes, 'learnerid'), $pin + $params));
        foreach (['tutorid', 'closedby'] as $campo) {
            foreach (array_chunk($DB->get_fieldset_sql(sprintf($pendientes, $campo), $pin + $params), 500) as $grupo) {
                [$inf, $pf] = $DB->get_in_or_equal($grupo);
                $DB->set_field_select('local_flowsupervisor_pending', $campo, 0, "id $inf", $pf);
            }
        }
    }
}
