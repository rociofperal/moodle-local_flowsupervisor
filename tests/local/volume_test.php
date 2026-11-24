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

use advanced_testcase;
use local_flowsupervisor\output\course_view;
use local_flowsupervisor\output\panel;
use local_flowsupervisor\output\tutor_record;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Volume test (phase 10): 500 tutors in 100 running courses of 5 categories, 12,500 learners,
 * twelve weeks of connections, closed weeks, index snapshots and pending items. The panel of the
 * whole site must be built in under 2 seconds.
 *
 * It takes minutes to prepare, so it only runs when asked: SF_VOLUME=1 in the environment.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class volume_test extends advanced_testcase {
    /** @var int Tutors. */
    private const TUTORS = 500;

    /** @var int Courses. */
    private const COURSES = 100;

    /** @var int Learners per course. */
    private const LEARNERS = 125;

    /**
     * Users inserted straight into the table, in blocks.
     *
     * @param string $prefijo
     * @param int $cuantos
     * @return int[] ids
     */
    private function users(string $prefijo, int $cuantos): array {
        global $DB, $CFG;
        $filas = [];
        for ($i = 0; $i < $cuantos; $i++) {
            $filas[] = (object)[
                'username' => $prefijo . $i, 'firstname' => ucfirst($prefijo), 'lastname' => (string)$i,
                'email' => $prefijo . $i . '@example.com', 'auth' => 'manual', 'confirmed' => 1,
                'mnethostid' => $CFG->mnet_localhost_id, 'timecreated' => time(), 'timemodified' => time(),
                'password' => '', 'lang' => 'en',
            ];
        }
        $DB->insert_records('user', $filas);
        return array_map('intval', $DB->get_fieldset_select('user', 'id', $DB->sql_like('username', '?'), [$prefijo . '%']));
    }

    /**
     * Builds the site and times the screens.
     *
     * @return void
     */
    public function test_panel_under_two_seconds(): void {
        global $DB, $PAGE;
        if (!getenv('SF_VOLUME')) {
            $this->markTestSkipped('Volume test: set SF_VOLUME=1 to run it.');
        }
        $this->resetAfterTest();
        $this->setAdminUser();
        foreach (requirement::DEFAULTS as $clave => $valor) {
            set_config($clave, $valor, 'local_flowsupervisor');
        }
        $gen = $this->getDataGenerator();
        $ahora = time();
        $t0 = microtime(true);

        $categorias = [];
        for ($i = 0; $i < 5; $i++) {
            $categorias[] = (int)$gen->create_category(['name' => 'Category ' . $i])->id;
        }
        $tutores = $this->users('sfvoltutor', self::TUTORS);
        $alumnos = $this->users('sfvollearner', self::COURSES * self::LEARNERS);
        $roltutor = (int)$DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $rolalumno = (int)$DB->get_field('role', 'id', ['shortname' => 'student']);

        $ue = [];
        $ra = [];
        $gm = [];
        $cursos = [];
        $parejas = [];
        for ($c = 0; $c < self::COURSES; $c++) {
            $separados = $c % 2 === 0;
            $curso = $gen->create_course([
                'category' => $categorias[$c % 5], 'startdate' => $ahora - 90 * DAYSECS, 'enddate' => $ahora + 90 * DAYSECS,
                'groupmode' => $separados ? SEPARATEGROUPS : NOGROUPS, 'groupmodeforce' => 1,
            ]);
            $cursos[] = (int)$curso->id;
            $instancia = $DB->get_record('enrol', ['courseid' => $curso->id, 'enrol' => 'manual'], '*', MUST_EXIST);
            $ctx = \context_course::instance($curso->id)->id;
            $grupos = [];
            if ($separados) {
                for ($g = 0; $g < 5; $g++) {
                    $grupos[] = (int)$gen->create_group(['courseid' => $curso->id])->id;
                }
            }
            $suyos = [];
            for ($k = 0; $k < 5; $k++) {
                $suyos[] = $tutores[5 * $c + $k];
            }
            if ($c % 4 === 0) {
                $suyos[] = $tutores[(5 * $c + 7) % self::TUTORS];
            }
            foreach ($suyos as $k => $u) {
                $ue[] = (object)['enrolid' => $instancia->id, 'userid' => $u, 'status' => 0, 'timestart' => 0, 'timeend' => 0,
                    'timecreated' => $ahora, 'timemodified' => $ahora, 'modifierid' => 2];
                $ra[] = (object)['roleid' => $roltutor, 'contextid' => $ctx, 'userid' => $u, 'timemodified' => $ahora,
                    'modifierid' => 2];
                if ($grupos) {
                    $gm[] = (object)['groupid' => $grupos[$k % 5], 'userid' => $u, 'timeadded' => $ahora];
                }
                $parejas[] = [$u, (int)$curso->id];
            }
            for ($l = 0; $l < self::LEARNERS; $l++) {
                $u = $alumnos[$c * self::LEARNERS + $l];
                $ue[] = (object)['enrolid' => $instancia->id, 'userid' => $u, 'status' => 0, 'timestart' => 0, 'timeend' => 0,
                    'timecreated' => $ahora, 'timemodified' => $ahora, 'modifierid' => 2];
                $ra[] = (object)['roleid' => $rolalumno, 'contextid' => $ctx, 'userid' => $u, 'timemodified' => $ahora,
                    'modifierid' => 2];
                if ($grupos) {
                    $gm[] = (object)['groupid' => $grupos[$l % 5], 'userid' => $u, 'timeadded' => $ahora];
                }
            }
        }
        $DB->insert_records('user_enrolments', $ue);
        $DB->insert_records('role_assignments', $ra);
        $DB->insert_records('groups_members', $gm);
        accesslib_clear_all_caches_for_unit_testing();
        \cache::make('local_flowsupervisor', 'tutorcourses')->purge();

        // Twelve weeks of connections, ten closed weeks, the index of last week and pending items.
        $semana = hours::week_start($ahora);
        $dias = [];
        foreach ($parejas as $n => [$u, $c]) {
            for ($w = 1; $w <= 12; $w++) {
                foreach ([0, 2, 3] as $d) {
                    $t = $semana - $w * WEEKSECS + $d * DAYSECS + 10 * HOURSECS;
                    $dias[] = (object)['userid' => $u, 'courseid' => $c, 'day' => hours::day_key($t),
                        'daystart' => hours::day_start($t), 'seconds' => 1800 + 60 * (($n + $w + $d) % 60), 'sessions' => 1];
                }
            }
        }
        $DB->insert_records('local_flowsupervisor_day', $dias);
        $semanas = [];
        $indices = [];
        foreach ($tutores as $n => $u) {
            for ($w = 1; $w <= 10; $w++) {
                $ws = $semana - $w * WEEKSECS;
                $semanas[] = (object)['userid' => $u, 'weekstart' => $ws, 'periodend' => $ws + WEEKSECS,
                    'seconds' => 4 * HOURSECS + 60 * ($n % 120), 'days' => 3, 'minseconds' => 5 * HOURSECS, 'mindays' => 3,
                    'met' => (int)($n % 3 !== 0), 'timeclosed' => $ws + WEEKSECS + HOURSECS];
            }
        }
        $DB->insert_records('local_flowsupervisor_week', $semanas);
        $ultima = report::last_week($ahora);
        foreach ($parejas as [$u, $c]) {
            foreach ([0, $c] as $curso) {
                $clave = $u . '-' . $curso;
                $indices[$clave] = (object)['userid' => $u, 'courseid' => $curso, 'weekstart' => $ultima,
                    'presencescore' => 80, 'responsescore' => 70, 'gradingscore' => null, 'dynamicscore' => 50,
                    'wpresence' => 25, 'wresponse' => 35, 'wgrading' => 25, 'wdynamic' => 15, 'score' => 69.33,
                    'light' => 'amber', 'timecreated' => $ahora];
            }
        }
        $DB->insert_records('local_flowsupervisor_index', array_values($indices));
        $pendientes = [];
        foreach ($cursos as $i => $c) {
            for ($p = 0; $p < 20; $p++) {
                $tipo = [pending::FORUM, pending::MESSAGE, pending::ASSIGN, pending::QUIZ][$p % 4];
                $abierto = $ahora - ($p + 1) * 9 * HOURSECS;
                $cerrado = $p % 3 === 0 ? $abierto + 20 * HOURSECS : 0;
                $pendientes[] = (object)['type' => $tipo, 'courseid' => $c, 'cmid' => 0, 'instanceid' => 100000 + 100 * $i + $p,
                    'itemid' => $p, 'learnerid' => $alumnos[$i * self::LEARNERS + $p], 'tutorid' => $tutores[5 * $i + $p % 5],
                    'timeopened' => $abierto, 'deadline' => $abierto + 2 * DAYSECS, 'timeclosed' => $cerrado,
                    'closedby' => $cerrado ? $tutores[5 * $i + $p % 5] : 0, 'seconds' => $cerrado ? 20 * HOURSECS : 0,
                    'late' => 0];
            }
        }
        $DB->insert_records('local_flowsupervisor_pending', $pendientes);
        $preparado = microtime(true) - $t0;

        $PAGE->set_url('/local/flowsupervisor/index.php');
        $output = $PAGE->get_renderer('core');
        $t1 = microtime(true);
        $datos = (new panel($ahora, $ultima, null))->export_for_template($output);
        $output->render_from_template('local_flowsupervisor/panel', $datos);
        $tiempo = microtime(true) - $t1;

        $t2 = microtime(true);
        (new tutor_record($tutores[0], $ahora, $ultima))->export_for_template($output);
        $ficha = microtime(true) - $t2;
        $t3 = microtime(true);
        (new course_view(get_course($cursos[0]), $ahora, 2))->export_for_template($output);
        $curso = microtime(true) - $t3;

        fwrite(STDERR, sprintf(
            "\nVolume: prepared in %.1f s; panel of %d tutors %.2f s; record %.2f s; course %.2f s; queries %d\n",
            $preparado,
            count($datos['rows']),
            $tiempo,
            $ficha,
            $curso,
            $DB->perf_get_queries()
        ));
        $this->assertCount(self::TUTORS, $datos['rows']);
        $this->assertLessThan(2.0, $tiempo);
    }
}
