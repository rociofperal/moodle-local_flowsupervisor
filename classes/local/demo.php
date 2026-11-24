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
 * Demo data (phase 10): a category with four running courses, five tutors with different profiles,
 * about 150 learners and twelve weeks of history, so that every screen has something to show.
 *
 * Courses: administrative management with separate groups (three tutors, one per group), customer
 * service and basic health and safety (the second one shared by two tutors), and office software,
 * with learners and no tutor. Tutors and profiles:
 *  - Lucía Martín Herrera (sfdemo_lmartin): excellent, group A of administrative management.
 *  - Javier Ortega Ruiz (sfdemo_jortega): average, customer service and health and safety; 85
 *    learners, over the ratio of 80.
 *  - Carmen Navarro Gil (sfdemo_cnavarro): very good until the middle of the period, then falling;
 *    group B of administrative management.
 *  - Pablo Romero Castillo (sfdemo_promero): irregular, good and poor weeks in turn; health and
 *    safety, and a learner in office software.
 *  - Elena Vidal Prieto (sfdemo_evidal): almost absent; group C of administrative management.
 *
 * The connection time is written as sessions and days that add up to the second; learners' forum
 * posts, private messages, submissions and quiz attempts are real records of Moodle, each with its
 * pending item; the tutors also start discussions and write messages on their own. The finished
 * periods are closed and the weekly index saved for the demo tutors only, so the real tutors of the
 * site are not touched. Everything is deterministic: the same anchor gives the same data.
 *
 * Everything the demo creates carries the prefix sfdemo (usernames, id numbers of the category, the
 * courses and the groups), and purge() removes it all, with the rows of the plugin.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class demo {
    /** @var string Prefix of everything the demo creates. */
    public const PREFIX = 'sfdemo';

    /** @var int Finished weeks of history. */
    public const WEEKS = 12;

    /** @var array Tutors: profile => [username without prefix, first name, last name]. */
    private const TUTORS = [
        'excellent' => ['lmartin', 'Lucía', 'Martín Herrera'],
        'average' => ['jortega', 'Javier', 'Ortega Ruiz'],
        'falling' => ['cnavarro', 'Carmen', 'Navarro Gil'],
        'irregular' => ['promero', 'Pablo', 'Romero Castillo'],
        'absent' => ['evidal', 'Elena', 'Vidal Prieto'],
    ];

    /** @var array Courses: key => [code, full name, course hours]. */
    private const COURSES = [
        'admin' => ['ADGD0308', 'Gestión administrativa', 300],
        'customer' => ['COMT0110', 'Atención al cliente y calidad del servicio', 60],
        'safety' => ['PRL-BASICO', 'Prevención de riesgos laborales, nivel básico', 60],
        'office' => ['ADGG0208', 'Ofimática avanzada', 40],
    ];

    /** @var array Groups of the course with separate groups: name => [tutor profile, learners]. */
    private const GROUPS = [
        'Grupo A' => ['excellent', 25],
        'Grupo B' => ['falling', 20],
        'Grupo C' => ['absent', 15],
    ];

    /** @var array Learners of the other courses. */
    private const LEARNERS = ['customer' => 45, 'safety' => 40, 'office' => 5];

    /** @var array Tutors of the courses without groups. */
    private const TEACHING = ['customer' => ['average'], 'safety' => ['average', 'irregular']];

    /** @var string[] First names of the learners. */
    private const FIRSTNAMES = ['María', 'Antonio', 'Carmen', 'José', 'Ana', 'Manuel', 'Laura', 'Francisco', 'Isabel',
        'David', 'Marta', 'Juan', 'Cristina', 'Daniel', 'Pilar', 'Alejandro', 'Raquel', 'Sergio', 'Rosa', 'Miguel',
        'Silvia', 'Álvaro', 'Beatriz', 'Rubén', 'Nuria', 'Jorge', 'Patricia', 'Adrián', 'Irene', 'Diego'];

    /** @var string[] Last names of the learners. */
    private const LASTNAMES = ['García', 'Fernández', 'González', 'Rodríguez', 'López', 'Martínez', 'Sánchez', 'Pérez',
        'Gómez', 'Jiménez', 'Díaz', 'Moreno', 'Muñoz', 'Álvarez', 'Romero', 'Alonso', 'Gutiérrez', 'Torres', 'Domínguez',
        'Vázquez', 'Ramos', 'Gil', 'Serrano', 'Blanco', 'Molina', 'Morales', 'Suárez', 'Ortiz', 'Delgado', 'Castro'];

    /** @var string[] Questions of learners in the forums. */
    private const QUESTIONS = [
        'Duda sobre el caso práctico',
        'No encuentro el material de la unidad 3',
        'Consulta sobre la fecha de entrega',
        'Pregunta sobre el ejercicio 2',
        'No me carga el vídeo del tema',
        '¿Cómo se calcula la nota final?',
    ];

    /** @var string[] Discussions the tutors start. */
    private const TOPICS = [
        'Resumen de la semana y próximos pasos',
        'Recordatorio: entrega del caso práctico',
        'Material complementario para el tema',
        'Sesión de dudas abierta esta semana',
    ];

    /** @var array Generator state: counters of the deterministic sequences. */
    private static $cuenta = [];

    /**
     * Whether a demo is already on the site.
     *
     * @return bool
     */
    public static function exists(): bool {
        global $DB;
        if ($DB->record_exists('course_categories', ['idnumber' => self::PREFIX])) {
            return true;
        }
        $like = $DB->sql_like('username', ':u', false, false);
        return $DB->record_exists_select('user', "$like AND deleted = 0", ['u' => $DB->sql_like_escape(self::PREFIX . '_') . '%']);
    }

    /**
     * Quality of a profile in a week, from 0 to 1: it drives the hours, the days, the items answered
     * on time and the initiatives.
     *
     * @param string $perfil
     * @param int $semana 0 for the oldest week.
     * @return float
     */
    private static function quality(string $perfil, int $semana): float {
        switch ($perfil) {
            case 'excellent':
                return 0.95;
            case 'average':
                return 0.68;
            case 'falling':
                return $semana < self::WEEKS / 2 ? 0.92 : max(0.1, 0.92 - ($semana - self::WEEKS / 2 + 1) * 0.16);
            case 'irregular':
                return $semana % 2 ? 0.35 : 0.9;
            default:
                return 0.1;
        }
    }

    /**
     * Next value of a named counter.
     *
     * @param string $clave
     * @return int
     */
    private static function next(string $clave): int {
        self::$cuenta[$clave] = (self::$cuenta[$clave] ?? -1) + 1;
        return self::$cuenta[$clave];
    }

    /**
     * Whether the n-th event of a sequence with a success rate succeeds; successes are spread evenly.
     *
     * @param int $n
     * @param float $tasa
     * @return bool
     */
    private static function hit(int $n, float $tasa): bool {
        return round(($n + 1) * $tasa) > round($n * $tasa);
    }

    /**
     * A local time: a day of a week at an hour.
     *
     * @param int $weekstart
     * @param int $dia 0 for Monday.
     * @param int $hora
     * @param int $minuto
     * @return int
     */
    private static function at(int $weekstart, int $dia, int $hora, int $minuto = 0): int {
        $d = new \DateTime('@' . $weekstart);
        $d->setTimezone(\core_date::get_server_timezone_object());
        $d->modify('+' . $dia . ' days')->setTime($hora, $minuto, 0);
        return $d->getTimestamp();
    }

    /**
     * Creates a user of the demo.
     *
     * @param string $usuario Username without the prefix.
     * @param string $nombre
     * @param string $apellidos
     * @return int
     */
    private static function user(string $usuario, string $nombre, string $apellidos): int {
        global $CFG;
        $username = self::PREFIX . '_' . $usuario;
        $registro = (object)[
            'username' => $username,
            'auth' => 'nologin',
            'confirmed' => 1,
            'mnethostid' => $CFG->mnet_localhost_id,
            'firstname' => $nombre,
            'lastname' => $apellidos,
            'email' => $username . '@example.com',
            'idnumber' => self::PREFIX,
            'city' => 'Madrid',
            'country' => 'ES',
            'lang' => get_string_manager()->translation_exists('es', false) ? 'es' : $CFG->lang,
        ];
        if (method_exists(\core\user::class, 'create_user')) {
            // Moodle 5.3 and later.
            return \core\user::create_user($registro, false, false);
        }
        return (int)user_create_user($registro, false, false);
    }

    /**
     * Enrols a user in a course with the manual method.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $roleid
     * @return void
     */
    private static function enrol(int $courseid, int $userid, int $roleid): void {
        global $DB;
        $plugin = enrol_get_plugin('manual');
        $instancia = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual'], '*', IGNORE_MULTIPLE);
        if (!$instancia) {
            $id = $plugin->add_default_instance(get_course($courseid));
            $instancia = $DB->get_record('enrol', ['id' => $id], '*', MUST_EXIST);
        }
        if ((int)$instancia->customint1) {
            // No welcome message to people who do not exist.
            $DB->set_field('enrol', 'customint1', 0, ['id' => $instancia->id]);
            $instancia->customint1 = 0;
        }
        $plugin->enrol_user($instancia, $userid, $roleid);
    }

    /**
     * Role given to the tutors: editing teacher when it is a tutoring role, else the first one.
     *
     * @return int
     */
    private static function tutor_role(): int {
        global $DB;
        $roles = tutor_map::tutor_role_ids();
        $profesor = (int)$DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        if (!$roles || in_array($profesor, $roles, true)) {
            return $profesor;
        }
        return $roles[0];
    }

    /**
     * Creates the demo.
     *
     * @param int $now Anchor: the demo has the twelve weeks before the week of this time, and this
     *     week up to the day before.
     * @return \stdClass categoryid, courses (key => id), tutors (profile => id), learners
     */
    public static function create(int $now): \stdClass {
        global $CFG, $DB;
        if (self::exists()) {
            throw new \moodle_exception('error:demoexists', 'local_flowsupervisor');
        }
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/user/lib.php');
        require_once($CFG->dirroot . '/group/lib.php');
        require_once($CFG->libdir . '/testing/generator/lib.php');
        self::$cuenta = [];

        $semanas = [hours::week_start($now)];
        for ($i = 0; $i < self::WEEKS; $i++) {
            array_unshift($semanas, hours::week_start($semanas[0] - 1));
        }
        $primera = $semanas[0];

        $transaccion = $DB->start_delegated_transaction();
        $r = (object)['categoryid' => 0, 'courses' => [], 'tutors' => [], 'learners' => 0];
        $r->categoryid = (int)\core_course_category::create([
            'name' => 'Supervisor Flow · demo',
            'idnumber' => self::PREFIX,
            'description' => 'Datos de demostración de Supervisor Flow.',
        ])->id;

        foreach (self::TUTORS as $perfil => [$usuario, $nombre, $apellidos]) {
            $r->tutors[$perfil] = self::user($usuario, $nombre, $apellidos);
        }

        $gen = new \testing_data_generator();
        $modulos = [];
        foreach (self::COURSES as $clave => [$codigo, $nombre, $horas]) {
            $curso = create_course((object)[
                'category' => $r->categoryid,
                'fullname' => $nombre,
                'shortname' => self::PREFIX . '-' . $codigo,
                'idnumber' => self::PREFIX . '_' . $clave,
                'summary' => 'Curso de demostración de Supervisor Flow.',
                'summaryformat' => FORMAT_HTML,
                'format' => 'topics',
                'numsections' => 4,
                'startdate' => $primera - WEEKSECS,
                'enddate' => $semanas[self::WEEKS] + 10 * WEEKSECS,
                'visible' => 1,
                'groupmode' => $clave === 'admin' ? SEPARATEGROUPS : NOGROUPS,
                'groupmodeforce' => $clave === 'admin' ? 1 : 0,
            ]);
            $r->courses[$clave] = (int)$curso->id;
            course_hours::set((int)$curso->id, $horas);
            $modulos[$clave] = (object)[
                'forum' => $gen->create_module('forum', ['course' => $curso->id, 'name' => 'Foro de dudas del curso',
                    'intro' => 'Pregunta aquí lo que necesites sobre el curso.', 'type' => 'general']),
            ];
            if ($clave !== 'office') {
                $modulos[$clave]->assign = [];
                foreach ([1, 2] as $n) {
                    $modulos[$clave]->assign[] = $gen->create_module('assign', ['course' => $curso->id,
                        'name' => 'Caso práctico ' . $n, 'intro' => 'Resuelve el caso y súbelo aquí.',
                        'assignsubmission_onlinetext_enabled' => 1]);
                }
                $modulos[$clave]->quiz = $gen->create_module('quiz', ['course' => $curso->id,
                    'name' => 'Evaluación final con preguntas de desarrollo', 'intro' => 'Evaluación final.']);
            }
        }

        // Learners, groups and tutors.
        $rolalumno = (int)$DB->get_field('role', 'id', ['shortname' => 'student']) ?: tutor_map::learner_role_ids()[0];
        $roltutor = self::tutor_role();
        $n = 0;
        $alumno = function () use (&$n): int {
            $nombre = self::FIRSTNAMES[$n % 30];
            $apellidos = self::LASTNAMES[($n * 7) % 30] . ' ' . self::LASTNAMES[($n * 13 + 5) % 30];
            $n++;
            return self::user(sprintf('a%03d', $n), $nombre, $apellidos);
        };
        $equipos = [];
        $admin = $r->courses['admin'];
        foreach (self::GROUPS as $grupo => [$perfil, $cuantos]) {
            $groupid = (int)groups_create_group((object)['courseid' => $admin, 'name' => $grupo,
                'idnumber' => self::PREFIX . '_' . strtolower(str_replace(' ', '', $grupo))]);
            $tutor = $r->tutors[$perfil];
            self::enrol($admin, $tutor, $roltutor);
            groups_add_member($groupid, $tutor);
            $suyos = [];
            for ($i = 0; $i < $cuantos; $i++) {
                $id = $alumno();
                self::enrol($admin, $id, $rolalumno);
                groups_add_member($groupid, $id);
                $suyos[] = $id;
            }
            $equipos[$perfil]['admin'] = (object)['learners' => $suyos, 'groupid' => $groupid, 'offset' => 0, 'shared' => false];
        }
        foreach (self::LEARNERS as $clave => $cuantos) {
            $suyos = [];
            for ($i = 0; $i < $cuantos; $i++) {
                $id = $alumno();
                self::enrol($r->courses[$clave], $id, $rolalumno);
                $suyos[] = $id;
            }
            $tutores = self::TEACHING[$clave] ?? [];
            foreach ($tutores as $orden => $perfil) {
                self::enrol($r->courses[$clave], $r->tutors[$perfil], $roltutor);
                $equipos[$perfil][$clave] = (object)['learners' => $suyos, 'groupid' => -1,
                    'offset' => $orden * intdiv($cuantos, 2), 'shared' => count($tutores) > 1];
            }
        }
        self::enrol($r->courses['office'], $r->tutors['irregular'], $rolalumno);
        $r->learners = $n;
        \cache::make('local_flowsupervisor', 'tutorcourses')->purge();

        // Twelve weeks of activity and the days of this week before today.
        $hoy = hours::day_start($now);
        foreach ($semanas as $w => $ws) {
            foreach ($equipos as $perfil => $cursos) {
                $q = self::quality($perfil, $w);
                $userid = $r->tutors[$perfil];
                $ip = '192.0.2.' . (10 + array_search($perfil, array_keys(self::TUTORS)));
                $pesos = [];
                foreach ($cursos as $clave => $equipo) {
                    $pesos[$r->courses[$clave]] = count($equipo->learners);
                }
                self::connection($userid, $pesos, $ws, $w, $q, $ip, $hoy);
                foreach ($cursos as $clave => $equipo) {
                    $c = (object)['id' => $r->courses[$clave], 'team' => $equipo, 'mod' => $modulos[$clave]];
                    self::items($userid, $c, $ws, $w, $q, $now);
                    self::initiatives($userid, $c, $ws, $w, $q, $now);
                }
            }
        }

        // Tracking starts with the demo, so its periods can be closed and judged.
        $desde = get_config('local_flowsupervisor', 'trackingsince');
        if ($desde === false || (int)$desde > $primera) {
            set_config('demotrackingsince', $desde === false ? '' : $desde, 'local_flowsupervisor');
            set_config('trackingsince', $primera, 'local_flowsupervisor');
        }
        $periodos = [];
        $inicio = requirement::period_bounds($now)[0];
        while (($inicio = requirement::previous_period($inicio)) >= $primera) {
            array_unshift($periodos, $inicio);
        }
        foreach ($periodos as $inicio) {
            $fin = requirement::period_bounds($inicio)[1];
            foreach ($r->tutors as $userid) {
                hours::close_period($userid, $inicio, $fin);
            }
        }
        foreach (array_slice($semanas, 0, self::WEEKS) as $ws) {
            foreach ($r->tutors as $userid) {
                index::snapshot($userid, $ws, min($now, hours::week_end($ws) + DAYSECS));
            }
        }
        $transaccion->allow_commit();
        return $r;
    }

    /**
     * Connection of a tutor in a week: days, sessions and course split, with the platform pages.
     *
     * @param int $userid
     * @param array $pesos Course id => weight (its learners).
     * @param int $ws
     * @param int $w
     * @param float $q
     * @param string $ip
     * @param int $hoy Days from today on are left empty.
     * @return void
     */
    private static function connection(int $userid, array $pesos, int $ws, int $w, float $q, string $ip, int $hoy): void {
        global $DB;
        $dias = max(1, (int)round(1 + 4 * $q));
        // Scaled to the minimum the site really asks for that week, so the profiles keep their
        // meaning whatever the dedication rules are (an excellent tutor stays above it).
        $minimo = requirement::for_period($userid, $ws, hours::week_end($ws))->minseconds;
        $total = $q * max(7 * HOURSECS, 1.2 * $minimo);
        $suma = array_sum($pesos);
        for ($j = 0; $j < $dias; $j++) {
            $inicio = self::at($ws, ($w + 2 * $j) % 5, 9 + ($j + $w) % 4, (7 * $j) % 60);
            if (hours::day_start($inicio) >= $hoy) {
                continue;
            }
            $segundos = $total / $dias * (0.8 + 0.4 * (($j * 37 + $w * 11) % 10) / 9);
            $partes = [0 => 0.1 * $segundos];
            foreach ($pesos as $courseid => $peso) {
                $partes[$courseid] = 0.9 * $segundos * $peso / $suma;
            }
            $t = $inicio;
            $ultimo = [];
            foreach ($partes as $courseid => $parte) {
                $parte = (int)max(MINSECS, round($parte / MINSECS) * MINSECS);
                $DB->insert_record('local_flowsupervisor_session', (object)[
                    'userid' => $userid, 'timestart' => $t, 'timeend' => $t + $parte, 'seconds' => $parte,
                    'ip' => $ip, 'source' => 'heartbeat', 'closed' => 1,
                ]);
                $DB->insert_record('local_flowsupervisor_day', (object)[
                    'userid' => $userid, 'courseid' => $courseid, 'day' => hours::day_key($t),
                    'daystart' => hours::day_start($t), 'seconds' => $parte, 'sessions' => 1,
                ]);
                $ultimo[$courseid] = $t + $parte;
                $t += $parte + 5 * MINSECS;
            }
            foreach ($ultimo as $courseid => $cuando) {
                self::last_access($userid, (int)$courseid, $cuando);
            }
        }
    }

    /**
     * Records the last access of a user to a course (0: the site).
     *
     * @param int $userid
     * @param int $courseid
     * @param int $cuando
     * @return void
     */
    private static function last_access(int $userid, int $courseid, int $cuando): void {
        global $DB;
        if (!$courseid) {
            $DB->execute(
                'UPDATE {user} SET lastaccess = ?, lastlogin = ?, currentlogin = ? WHERE id = ? AND lastaccess < ?',
                [$cuando, $cuando, $cuando, $userid, $cuando]
            );
            return;
        }
        $fila = $DB->get_record('user_lastaccess', ['userid' => $userid, 'courseid' => $courseid]);
        if (!$fila) {
            $DB->insert_record('user_lastaccess', (object)['userid' => $userid, 'courseid' => $courseid, 'timeaccess' => $cuando]);
        } else if ((int)$fila->timeaccess < $cuando) {
            $DB->set_field('user_lastaccess', 'timeaccess', $cuando, ['id' => $fila->id]);
        }
    }

    /**
     * A learner of a team, by a counter of one kind.
     *
     * @param \stdClass $equipo
     * @param int $n
     * @param bool $atras From the end of the list.
     * @return int
     */
    private static function pick(\stdClass $equipo, int $n, bool $atras = false): int {
        $total = count($equipo->learners);
        $i = $atras ? $equipo->offset + $total - 1 - $n : $equipo->offset + $n;
        return $equipo->learners[(($i % $total) + $total) % $total];
    }

    /**
     * The things learners did in a week for a tutor of a course, and how the tutor answered them.
     *
     * @param int $userid The tutor.
     * @param \stdClass $c id, team and mod (the modules of the course).
     * @param int $ws
     * @param int $w
     * @param float $q
     * @param int $now
     * @return void
     */
    private static function items(int $userid, \stdClass $c, int $ws, int $w, float $q, int $now): void {
        $tipos = [pending::FORUM, pending::FORUM, pending::ASSIGN];
        $tipos[] = $w % 2 ? pending::QUIZ : pending::MESSAGE;
        foreach ($tipos as $k => $tipo) {
            $abierto = self::at($ws, ($k * 2 + $w) % 5, 9 + ($k * 3 + $w) % 9, ($k * 17 + $w * 7) % 60);
            if ($abierto > $now - HOURSECS) {
                continue;
            }
            $plazo = pending::deadline($tipo, $abierto);
            $n = self::next("item-$userid");
            $cerrado = 0;
            if (self::hit($n, $q)) {
                $cerrado = pending::is_response($tipo)
                    ? business_time::add_hours($abierto, 2 + ($n * 7) % 30)
                    : $abierto + (1 + $n % 5) * DAYSECS + 3 * HOURSECS;
            } else if (self::next("miss-$userid") % 3 !== 2) {
                $cerrado = pending::is_response($tipo) ? $plazo + (6 + $n % 30) * HOURSECS : $plazo + (1 + $n % 4) * DAYSECS;
            }
            if ($cerrado > $now) {
                $cerrado = 0;
            }
            self::item($userid, $c, $tipo, $abierto, $cerrado);
        }
    }

    /**
     * One pending item with the Moodle record behind it.
     *
     * @param int $userid The tutor who answers it.
     * @param \stdClass $c
     * @param string $tipo
     * @param int $abierto
     * @param int $cerrado 0 if still open.
     * @return void
     */
    private static function item(int $userid, \stdClass $c, string $tipo, int $abierto, int $cerrado): void {
        global $DB;
        $equipo = $c->team;
        $n = self::next("$tipo-$userid-{$c->id}");
        $cmid = 0;
        $tutorid = $equipo->shared ? 0 : $userid;
        switch ($tipo) {
            case pending::FORUM:
                $alumno = self::pick($equipo, 3 * $n + 1);
                $foro = $c->mod->forum;
                $cmid = (int)$foro->cmid;
                $grupo = $equipo->groupid;
                [$instancia, $item] = self::discussion($foro, $alumno, $grupo, self::QUESTIONS[$n % 6], $abierto);
                if ($cerrado) {
                    self::post($instancia, $item, $userid, 'Re: ' . self::QUESTIONS[$n % 6], $cerrado);
                }
                break;
            case pending::MESSAGE:
                $alumno = self::pick($equipo, $n);
                $tutorid = $userid;
                $instancia = self::conversation($alumno, $userid);
                $item = self::message($instancia, $alumno, 'Hola, ¿podrías revisar mi duda sobre el tema?', $abierto);
                if ($cerrado) {
                    self::message($instancia, $userid, 'Claro, te lo explico paso a paso.', $cerrado);
                }
                break;
            case pending::ASSIGN:
                $alumno = self::pick($equipo, $n);
                $tarea = $c->mod->assign[$n % 2];
                $cmid = (int)$tarea->cmid;
                $instancia = (int)$tarea->id;
                $item = (int)$DB->insert_record('assign_submission', (object)[
                    'assignment' => $instancia, 'userid' => $alumno, 'timecreated' => $abierto, 'timemodified' => $abierto,
                    'status' => 'submitted', 'groupid' => 0, 'attemptnumber' => 0, 'latest' => 1,
                ]);
                if ($cerrado) {
                    $DB->insert_record('assign_grades', (object)[
                        'assignment' => $instancia, 'userid' => $alumno, 'timecreated' => $cerrado, 'timemodified' => $cerrado,
                        'grader' => $userid, 'grade' => 5 + $n % 6, 'attemptnumber' => 0,
                    ]);
                }
                break;
            default:
                $alumno = self::pick($equipo, $n + 5);
                $cuestionario = $c->mod->quiz;
                $cmid = (int)$cuestionario->cmid;
                $uso = $DB->insert_record('question_usages', (object)[
                    'contextid' => \context_module::instance($cmid)->id, 'component' => 'mod_quiz',
                    'preferredbehaviour' => 'deferredfeedback',
                ]);
                $instancia = $item = (int)$DB->insert_record('quiz_attempts', (object)[
                    'quiz' => $cuestionario->id, 'userid' => $alumno, 'attempt' => 1, 'uniqueid' => $uso, 'layout' => '0',
                    'currentpage' => 0, 'preview' => 0, 'state' => 'finished', 'timestart' => $abierto - 40 * MINSECS,
                    'timefinish' => $abierto, 'timemodified' => $cerrado ?: $abierto, 'timemodifiedoffline' => 0,
                ]);
        }
        $DB->insert_record('local_flowsupervisor_pending', (object)[
            'type' => $tipo,
            'courseid' => $c->id,
            'cmid' => $cmid,
            'instanceid' => $instancia,
            'itemid' => $item,
            'learnerid' => $alumno,
            'tutorid' => $tutorid,
            'timeopened' => $abierto,
            'deadline' => pending::deadline($tipo, $abierto),
            'timeclosed' => $cerrado,
            'closedby' => $cerrado ? $userid : 0,
            'seconds' => $cerrado ? pending::elapsed($tipo, $abierto, $cerrado) : 0,
            'late' => (int)($cerrado > pending::deadline($tipo, $abierto)),
        ]);
    }

    /**
     * What a tutor does on their own in a course in a week: a discussion or, now and then, a private
     * message to a learner.
     *
     * @param int $userid
     * @param \stdClass $c
     * @param int $ws
     * @param int $w
     * @param float $q
     * @param int $now
     * @return void
     */
    private static function initiatives(int $userid, \stdClass $c, int $ws, int $w, float $q, int $now): void {
        $cuando = self::at($ws, $w % 2, 9, 30);
        if ($cuando > $now || !self::hit($w, $q)) {
            return;
        }
        if ($w % 3 === 2) {
            $alumno = self::pick($c->team, self::next("init-$userid-{$c->id}"), true);
            self::message(self::conversation($alumno, $userid), $userid, 'Hola, he visto que llevas unos días sin entrar. '
                . '¿Necesitas ayuda con algo?', $cuando);
            return;
        }
        self::discussion($c->mod->forum, $userid, $c->team->groupid, self::TOPICS[$w % 4], $cuando);
    }

    /**
     * A forum discussion with its first post.
     *
     * @param \stdClass $foro
     * @param int $userid
     * @param int $groupid
     * @param string $asunto
     * @param int $cuando
     * @return int[] Discussion id and first post id.
     */
    private static function discussion(\stdClass $foro, int $userid, int $groupid, string $asunto, int $cuando): array {
        global $DB;
        $discusion = (int)$DB->insert_record('forum_discussions', (object)[
            'course' => $foro->course, 'forum' => $foro->id, 'name' => $asunto, 'firstpost' => 0, 'userid' => $userid,
            'groupid' => $groupid, 'assessed' => 0, 'timemodified' => $cuando, 'usermodified' => $userid,
            'timestart' => 0, 'timeend' => 0, 'pinned' => 0, 'timelocked' => 0,
        ]);
        $post = self::post($discusion, 0, $userid, $asunto, $cuando);
        $DB->set_field('forum_discussions', 'firstpost', $post, ['id' => $discusion]);
        return [$discusion, $post];
    }

    /**
     * A forum post, already mailed so that the forum task never sends it.
     *
     * @param int $discusion
     * @param int $padre 0 for the first post.
     * @param int $userid
     * @param string $asunto
     * @param int $cuando
     * @return int
     */
    private static function post(int $discusion, int $padre, int $userid, string $asunto, int $cuando): int {
        global $DB;
        $texto = $padre ? '<p>Gracias por tu mensaje. Te respondo con detalle.</p>' : '<p>' . s($asunto) . '.</p>';
        $id = (int)$DB->insert_record('forum_posts', (object)[
            'discussion' => $discusion, 'parent' => $padre, 'userid' => $userid, 'created' => $cuando, 'modified' => $cuando,
            'mailed' => 1, 'subject' => $asunto, 'message' => $texto, 'messageformat' => FORMAT_HTML, 'messagetrust' => 0,
            'attachment' => '', 'totalscore' => 0, 'mailnow' => 0, 'deleted' => 0, 'privatereplyto' => 0,
            'wordcount' => count_words($texto), 'charcount' => count_letters($texto),
        ]);
        if ($padre) {
            $DB->update_record('forum_discussions', (object)['id' => $discusion, 'timemodified' => $cuando,
                'usermodified' => $userid]);
        }
        return $id;
    }

    /**
     * The private conversation between two users, created if needed.
     *
     * @param int $a
     * @param int $b
     * @return int
     */
    private static function conversation(int $a, int $b): int {
        $id = \core_message\api::get_conversation_between_users([$a, $b]);
        if ($id) {
            return (int)$id;
        }
        return (int)\core_message\api::create_conversation(
            \core_message\api::MESSAGE_CONVERSATION_TYPE_INDIVIDUAL,
            [$a, $b]
        )->id;
    }

    /**
     * A private message written at a past time, without notifications.
     *
     * @param int $conversacion
     * @param int $de
     * @param string $texto
     * @param int $cuando
     * @return int
     */
    private static function message(int $conversacion, int $de, string $texto, int $cuando): int {
        global $DB;
        return (int)$DB->insert_record('messages', (object)[
            'useridfrom' => $de, 'conversationid' => $conversacion, 'subject' => '', 'fullmessage' => $texto,
            'fullmessageformat' => FORMAT_PLAIN, 'fullmessagehtml' => '', 'smallmessage' => $texto, 'timecreated' => $cuando,
        ]);
    }

    /**
     * Removes everything the demo created: the rows of the plugin about its people and courses, the
     * conversations among its people, its courses, its users and its category; and gives back the
     * tracking start the site had.
     *
     * @return \stdClass courses, users and categories removed
     */
    public static function purge(): \stdClass {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/user/lib.php');
        $r = (object)['courses' => 0, 'users' => 0, 'categories' => 0];

        $like = $DB->sql_like('username', ':u', false, false);
        $usuarios = $DB->get_records_select(
            'user',
            "$like AND deleted = 0",
            ['u' => $DB->sql_like_escape(self::PREFIX . '_') . '%']
        );
        $cursos = $DB->get_fieldset_select(
            'course',
            'id',
            $DB->sql_like('idnumber', ':c', false, false),
            ['c' => $DB->sql_like_escape(self::PREFIX . '_') . '%']
        );
        $ids = array_keys($usuarios);

        if ($cursos) {
            $DB->delete_records_list('local_flowsupervisor_pending', 'courseid', $cursos);
        }
        if ($ids) {
            foreach (['learnerid', 'tutorid', 'closedby'] as $campo) {
                $DB->delete_records_list('local_flowsupervisor_pending', $campo, $ids);
            }
            foreach (['session', 'day', 'flag', 'index'] as $tabla) {
                $DB->delete_records_list('local_flowsupervisor_' . $tabla, 'userid', $ids);
            }
            [$in, $params] = $DB->get_in_or_equal($ids);
            $DB->delete_records_select(
                'local_flowsupervisor_periodcourse',
                "periodid IN (SELECT id FROM {local_flowsupervisor_week} WHERE userid $in)",
                $params
            );
            $DB->delete_records_list('local_flowsupervisor_week', 'userid', $ids);
            $DB->delete_records_select('local_flowsupervisor_minimum', "scope = 'user' AND instanceid $in", $params);
            self::purge_conversations($ids);
            $DB->delete_records_list('notifications', 'useridto', $ids);
        }

        foreach ($cursos as $courseid) {
            delete_course((int)$courseid, false);
            $r->courses++;
        }
        foreach ($usuarios as $usuario) {
            delete_user($usuario);
            $r->users++;
        }
        $categorias = $DB->get_fieldset_select(
            'course_categories',
            'id',
            $DB->sql_like('idnumber', ':c', false, false),
            ['c' => $DB->sql_like_escape(self::PREFIX) . '%']
        );
        foreach ($categorias as $id) {
            if ($categoria = \core_course_category::get((int)$id, IGNORE_MISSING, true)) {
                $categoria->delete_full(false);
                $r->categories++;
            }
        }

        $antes = get_config('local_flowsupervisor', 'demotrackingsince');
        if ($antes !== false) {
            if ($antes === '') {
                unset_config('trackingsince', 'local_flowsupervisor');
            } else {
                set_config('trackingsince', $antes, 'local_flowsupervisor');
            }
            unset_config('demotrackingsince', 'local_flowsupervisor');
        }
        \cache::make('local_flowsupervisor', 'tutorcourses')->purge();
        return $r;
    }

    /**
     * Deletes the private conversations whose members are all people of the demo.
     *
     * @param int[] $ids
     * @return void
     */
    private static function purge_conversations(array $ids): void {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        [$fuera, $pfuera] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'f', false);
        $sql = "SELECT DISTINCT m.conversationid
                  FROM {message_conversation_members} m
                 WHERE m.userid $in
                   AND NOT EXISTS (SELECT 1
                                     FROM {message_conversation_members} o
                                    WHERE o.conversationid = m.conversationid AND o.userid $fuera)";
        $conversaciones = $DB->get_fieldset_sql($sql, $params + $pfuera);
        if (!$conversaciones) {
            return;
        }
        [$inc, $pc] = $DB->get_in_or_equal($conversaciones);
        $mensajes = "messageid IN (SELECT id FROM {messages} WHERE conversationid $inc)";
        $DB->delete_records_select('message_user_actions', $mensajes, $pc);
        $DB->delete_records_list('messages', 'conversationid', $conversaciones);
        $DB->delete_records_list('message_conversation_actions', 'conversationid', $conversaciones);
        $DB->delete_records_list('message_conversation_members', 'conversationid', $conversaciones);
        $DB->delete_records_list('message_conversations', 'id', $conversaciones);
    }
}
