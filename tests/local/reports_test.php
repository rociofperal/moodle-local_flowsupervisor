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
use local_flowsupervisor\output\helper;
use local_flowsupervisor\output\panel;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the reports (phase 8) on the demo data: the CSV and Excel exports give the same figures
 * as the panel, the dossier of a group is a PDF with a stable fingerprint and the report for a
 * tutor says what is still missing.
 *
 * Site in Madrid; the demo is anchored on Wednesday 25 November 2026 at noon.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\local\export
 * @covers     \local_flowsupervisor\local\dossier
 * @covers     \local_flowsupervisor\local\tutor_report
 */
#[CoversClass(export::class)]
#[CoversClass(dossier::class)]
#[CoversClass(tutor_report::class)]
final class reports_test extends advanced_testcase {
    /** @var int */
    private $ahora;

    /** @var \stdClass demo::create() */
    private $demo;

    /**
     * Madrid, the anchor time and the demo.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->setTimezone('Europe/Madrid', 'Europe/Madrid');
        $this->ahora = make_timestamp(2026, 11, 25, 12, 0, 0, 'Europe/Madrid');
        $this->demo = demo::create($this->ahora);
    }

    /**
     * Every row of the panel export has the figures of report::tutor_row and of the panel on screen,
     * in the same order, and the CSV file carries them.
     *
     * @return void
     */
    public function test_panel_export(): void {
        global $PAGE;
        $semana = report::last_week($this->ahora);
        $filas = export::panel_rows($this->ahora, $semana, null);
        $mapa = report::tutors($this->ahora, null);
        $this->assertCount(count($mapa), $filas);
        $this->assertSame(array_keys(export::panel_columns()), array_keys($filas[0]));

        $PAGE->set_url('/local/flowsupervisor/index.php');
        $pantalla = (new panel($this->ahora, $semana, null))->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame(array_column($pantalla['rows'], 'fullname'), array_column($filas, 'fullname'));

        foreach ($filas as $i => $fila) {
            $userid = (int)\core_user::get_user_by_username($fila['username'])->id;
            $r = report::tutor_row($userid, $mapa[$userid], $semana, $this->ahora);
            $this->assertSame(export::hours($r->week->seconds), $fila['weekhours']);
            $this->assertSame(export::hours($r->total), $fila['totalhours']);
            $this->assertSame($r->weeksmet, $fila['weeksmet']);
            $this->assertSame($r->open, $fila['open']);
            $this->assertSame($r->overdue, $fila['overdue']);
            $this->assertSame(export::score($r->index->index), $fila['index']);

            $p = $pantalla['rows'][$i];
            $this->assertSame($p['weekhours'], $fila['weekhourstext']);
            $this->assertSame($p['weekmin'], $fila['weekmintext']);
            $this->assertSame($p['total'], $fila['totaltext']);
            $this->assertSame($p['open'], $fila['open']);
            $this->assertSame($p['overdue'], $fila['overdue']);
            $this->assertSame($p['index']['score'], $fila['index'] === '' ? '–' : (string)$fila['index']);
            $this->assertEqualsWithDelta($r->week->seconds / HOURSECS, $fila['weekhours'], 0.005);
        }

        $ruta = \core\dataformat::write_data('panel', 'csv', export::panel_columns(), $filas);
        $csv = file_get_contents($ruta);
        $this->assertStringContainsString(get_string('export:weekhours', 'local_flowsupervisor'), $csv);
        $this->assertStringContainsString($filas[0]['fullname'], $csv);
        $this->assertStringContainsString((string)$filas[0]['totalhours'], $csv);
    }

    /**
     * The history of a tutor: one row per closed week, newest first, with the hours of the week and
     * the saved index.
     *
     * @return void
     */
    public function test_tutor_export(): void {
        global $DB;
        $userid = $this->demo->tutors['excellent'];
        $filas = export::tutor_rows($userid, $this->ahora);
        $this->assertCount(demo::WEEKS, $filas);
        $this->assertSame(array_keys(export::tutor_columns()), array_keys($filas[0]));
        $ultima = report::last_week($this->ahora);
        $this->assertSame(helper::week($ultima), $filas[0]['week']);
        $this->assertSame('2026-11-16', $filas[0]['weekstart']);
        $this->assertSame('2026-11-09', $filas[1]['weekstart']);
        $semana = $DB->get_record('local_flowsupervisor_week', ['userid' => $userid, 'weekstart' => $ultima]);
        $this->assertSame(export::hours((int)$semana->seconds), $filas[0]['hours']);
        $this->assertSame((int)$semana->days, $filas[0]['days']);
        $foto = $DB->get_record('local_flowsupervisor_index', ['userid' => $userid, 'weekstart' => $ultima, 'courseid' => 0]);
        $this->assertSame((int)round((float)$foto->score), $filas[0]['index']);
        $this->assertSame(get_string('light:' . $foto->light, 'local_flowsupervisor'), $filas[0]['light']);
    }

    /**
     * The dossier of a course with groups: every tutor of the course, or only those of a group; the
     * same index as the view of the course; a PDF; a fingerprint that stays the same for the same
     * data and changes when the data change.
     *
     * @return void
     */
    public function test_dossier(): void {
        global $DB, $PAGE;
        $curso = get_course($this->demo->courses['admin']);
        $r = dossier::pdf($curso, 0, $this->ahora);
        $this->assertStringStartsWith('%PDF', $r->content);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $r->fingerprint);
        $this->assertCount(3, $r->data['tutors']);
        $this->assertSame($r->fingerprint, dossier::pdf($curso, 0, $this->ahora)->fingerprint);

        $PAGE->set_url('/local/flowsupervisor/course.php');
        $vista = (new course_view($curso, $this->ahora, (int)get_admin()->id))->export_for_template($PAGE->get_renderer('core'));
        $this->assertTrue($vista['candossier']);
        $this->assertTrue($vista['hasgroups']);
        $enpantalla = array_combine(array_column($vista['tutors'], 'fullname'), array_column($vista['tutors'], 'index'));
        foreach ($r->data['summary'] as $fila) {
            $this->assertSame($enpantalla[$fila['name']]['score'], $fila['index']['score'], $fila['name']);
        }
        foreach ($r->data['tutors'] as $t) {
            $this->assertNotEmpty($t['weeks']);
            $this->assertNotEmpty($t['sessions']);
            $this->assertSame(count($t['weeks']), count($t['index']));
        }

        $grupo = $DB->get_record('groups', ['courseid' => $curso->id, 'name' => 'Grupo A'], '*', MUST_EXIST);
        $solo = dossier::build($curso, (int)$grupo->id, $this->ahora);
        $this->assertCount(1, $solo['tutors']);
        $this->assertSame('Grupo A', $solo['course']['group']);
        $this->assertSame(25, $solo['course']['learners']);

        $DB->insert_record('local_flowsupervisor_flag', ['userid' => $this->demo->tutors['excellent'],
            'timecreated' => $this->ahora - DAYSECS, 'ip1' => '10.0.0.1', 'ip2' => '10.0.0.2']);
        $this->assertNotSame($r->fingerprint, dossier::pdf($curso, 0, $this->ahora)->fingerprint);
    }

    /**
     * The report for each tutor states the hours and days missing this week, lists every question
     * and submission past the deadline, and is a PDF.
     *
     * @return void
     */
    public function test_tutor_report(): void {
        $semana = report::last_week($this->ahora);
        $vistos = ['week' => 0, 'questions' => 0];
        foreach ($this->demo->tutors as $perfil => $userid) {
            $data = tutor_report::build($userid, $semana, $this->ahora);
            $textos = implode("\n", array_column($data['missing'], 0));
            $p = hours::week_progress($userid, $this->ahora);
            if (!$p->met) {
                $vistos['week']++;
                if ($p->missingseconds) {
                    $this->assertStringContainsString(helper::hm($p->missingseconds), $textos, $perfil);
                }
                if ($p->missingdays) {
                    $this->assertStringContainsString((string)$p->missingdays, $textos, $perfil);
                }
            }
            $abiertos = report::open_items($userid, $this->ahora);
            $vencidas = array_filter($abiertos, fn($i) => $i->overdue && pending::is_response($i->type));
            $sincorregir = array_filter($abiertos, fn($i) => $i->overdue && !pending::is_response($i->type));
            $this->assertCount(count($vencidas), $data['pending']['questions']['overdue'], $perfil);
            $this->assertCount(count($sincorregir), $data['pending']['grading']['overdue'], $perfil);
            if ($vencidas) {
                $vistos['questions']++;
                $this->assertStringContainsString(helper::str('report:missing_questions', (object)['n' => count($vencidas),
                    'hours' => 48]), $textos, $perfil);
                $primera = helper::item(reset($vencidas), true);
                $this->assertContains($primera['label'], array_column($data['pending']['questions']['overdue'], 'label'));
            }
            $this->assertSame(!$data['missing'] && !$data['index']['advice'], $data['allmet']);
        }
        $this->assertGreaterThan(0, $vistos['week']);
        $this->assertGreaterThan(0, $vistos['questions']);

        $pdf = tutor_report::pdf($this->demo->tutors['absent'], $semana, $this->ahora);
        $this->assertStringStartsWith('%PDF', $pdf->content);
        $this->assertNotEmpty($pdf->data['index']['advice']);
    }

    /**
     * The general summary of the panel is the average of the saved weekly indexes of each tutor.
     *
     * @return void
     */
    public function test_panel_overview(): void {
        global $DB, $PAGE;
        $PAGE->set_url('/local/flowsupervisor/index.php');
        $panel = (new panel($this->ahora, report::last_week($this->ahora), null))
            ->export_for_template($PAGE->get_renderer('core'));
        $this->assertCount(count($panel['rows']), $panel['overview']);
        foreach ($panel['overview'] as $fila) {
            $userid = (int)\core_user::get_user_by_username($fila['username'])->id;
            $pesos = $DB->get_fieldset_select(
                'local_flowsupervisor_index',
                'presencescore',
                'userid = ? AND courseid = 0 AND presencescore IS NOT NULL AND weekstart >= ?',
                [$userid, report::overview_start($this->ahora)]
            );
            $media = $pesos ? (string)(int)round(array_sum($pesos) / count($pesos)) : '–';
            $this->assertSame($media, $fila['parts'][0]['score']);
        }
    }
}
