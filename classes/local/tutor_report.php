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

use local_flowsupervisor\output\helper;

/**
 * Report for a tutor (phase 8): a PDF written to the tutor that says first what is still missing to
 * comply (hours and days of this week, closed weeks below the minimum, courses left without
 * entering, questions and work past the deadline), then the detail behind it and the index of the
 * chosen week with one concrete step for each part below green.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tutor_report {
    /**
     * Setting of the plugin with a default.
     *
     * @param string $clave
     * @param int $defecto
     * @return int
     */
    protected static function cfg(string $clave, int $defecto): int {
        return (int)get_config('local_flowsupervisor', $clave) ?: $defecto;
    }

    /**
     * The content of the report.
     *
     * @param int $userid
     * @param int $weekstart Week of the index.
     * @param int $now
     * @return array
     */
    public static function build(int $userid, int $weekstart, int $now): array {
        global $DB;
        $u = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
        $horas = self::cfg('responsehours', 48);
        $dias = self::cfg('gradingdays', 7);
        $maxgap = self::cfg('maxgapdays', 5);
        $faltas = [];

        // This week.
        $p = hours::week_progress($userid, $now);
        $a = (object)['done' => helper::hm($p->seconds), 'days' => $p->days, 'min' => helper::hm($p->minseconds),
            'mindays' => $p->mindays, 'missing' => helper::hm($p->missingseconds), 'missingdays' => $p->missingdays];
        if (!$p->met) {
            $clave = $p->missingseconds && $p->missingdays ? 'both' : ($p->missingseconds ? 'hours' : 'days');
            $faltas[] = [helper::str('report:missing_week_' . $clave, $a), 'amber'];
        }

        // Closed weeks.
        $semanas = report::closed_weeks($userid, hours::week_start($now));
        $fallidas = array_values(array_filter($semanas, fn($s) => !(int)$s->met));
        if ($fallidas) {
            $faltas[] = [helper::str('report:missing_closed', (object)[
                'met' => count($semanas) - count($fallidas),
                'count' => count($semanas),
                'weeks' => implode(', ', array_map(fn($s) => helper::week_short((int)$s->weekstart), $fallidas)),
            ]), 'red'];
        }

        // Courses left without entering.
        $huecos = [];
        foreach (tutor_map::tutor_courses($userid, $now) as $id => $c) {
            if (!tutor_map::learners($userid, $id)) {
                continue;
            }
            $hueco = requirement::longest_gap($userid, $id, $now - 4 * WEEKSECS, $now, $now);
            if ($hueco >= $maxgap) {
                $huecos[] = ['course' => format_string($c->fullname), 'days' => $hueco];
                $faltas[] = [helper::str('report:missing_gap', (object)['course' => format_string($c->fullname),
                    'days' => $hueco, 'max' => $maxgap]), 'red'];
            }
        }

        // Questions and work waiting.
        $pendientes = ['questions' => ['overdue' => [], 'intime' => []], 'grading' => ['overdue' => [], 'intime' => []]];
        foreach (report::open_items($userid, $now) as $i) {
            $grupo = pending::is_response($i->type) ? 'questions' : 'grading';
            $pendientes[$grupo][$i->overdue ? 'overdue' : 'intime'][] = helper::item($i, true);
        }
        $vencidasr = count($pendientes['questions']['overdue']);
        $vencidasc = count($pendientes['grading']['overdue']);
        if ($vencidasr) {
            $faltas[] = [helper::str('report:missing_questions', (object)['n' => $vencidasr, 'hours' => $horas]), 'red'];
        }
        if ($vencidasc) {
            $faltas[] = [helper::str('report:missing_grading', (object)['n' => $vencidasc, 'days' => $dias]), 'red'];
        }

        // Index of the chosen week and what would raise each part below green.
        $r = report::index_of($userid, 0, $weekstart, $now);
        $consejos = [];
        foreach (index::DIMENSIONS as $d) {
            if ($r->$d === null || index::level($r->$d) === index::GREEN) {
                continue;
            }
            switch ($d) {
                case 'presence':
                    $texto = helper::str($p->met ? 'report:advice_presence_ok' : 'report:advice_presence', $a);
                    break;
                case 'response':
                    $texto = helper::str($vencidasr ? 'report:advice_response' : 'report:advice_response_ok', (object)[
                        'n' => $vencidasr, 'hours' => $horas]);
                    break;
                case 'grading':
                    $texto = helper::str($vencidasc ? 'report:advice_grading' : 'report:advice_grading_ok', (object)[
                        'n' => $vencidasc, 'days' => $dias]);
                    break;
                default:
                    $texto = helper::str('report:advice_dynamic');
            }
            $consejos[] = ['dimension' => helper::str('dimension:' . $d), 'score' => helper::score($r->$d),
                'light' => helper::light($r->$d), 'text' => $texto];
        }

        return [
            'site' => format_string(get_site()->fullname),
            'name' => fullname($u),
            'firstname' => $u->firstname,
            'username' => $u->username,
            'date' => helper::date($now, helper::str('format:fulldate')),
            'week' => helper::week($weekstart),
            'missing' => $faltas,
            'allmet' => !$faltas && !$consejos,
            'thisweek' => [
                'done' => $a->done, 'days' => $p->days, 'minimum' => $a->min, 'mindays' => $p->mindays,
                'missing' => $a->missing, 'missingdays' => $p->missingdays, 'met' => (bool)$p->met,
                'label' => helper::week($p->weekstart),
            ],
            'closed' => [
                'met' => count($semanas) - count($fallidas),
                'count' => count($semanas),
                'notmet' => array_map(fn($s) => [
                    'week' => helper::week((int)$s->weekstart),
                    'hours' => helper::hm((int)$s->seconds),
                    'days' => (int)$s->days,
                    'minimum' => helper::str('dossier:minimum', (object)['hours' => helper::hm((int)$s->minseconds),
                        'days' => (int)$s->mindays]),
                ], $fallidas),
            ],
            'gaps' => $huecos,
            'maxgap' => $maxgap,
            'responsehours' => $horas,
            'gradingdays' => $dias,
            'pending' => $pendientes,
            'index' => [
                'score' => helper::score($r->index),
                'light' => helper::light($r->index),
                'breakdown' => helper::breakdown($r),
                'advice' => $consejos,
            ],
        ];
    }

    /**
     * The PDF of the report.
     *
     * @param int $userid
     * @param int $weekstart
     * @param int $now
     * @return \stdClass content, filename, data
     */
    public static function pdf(int $userid, int $weekstart, int $now): \stdClass {
        $data = self::build($userid, $weekstart, $now);
        $titulo = helper::str('report:title');
        $pdf = new pdf_document(
            $titulo . ' · ' . $data['name'],
            implode(' · ', [$data['site'], $titulo, $data['name']]),
            helper::str('report:footer', (object)['name' => $data['name'], 'date' => $data['date']]),
            $now,
            dossier::fingerprint($data)
        );
        self::draw($pdf, $data);
        $nombre = clean_filename(helper::str('report:filename', $data['username']) . '.pdf');
        return (object)['content' => $pdf->content(), 'filename' => $nombre, 'data' => $data];
    }

    /**
     * Draws the report.
     *
     * @param pdf_document $pdf
     * @param array $data
     * @return void
     */
    protected static function draw(pdf_document $pdf, array $data): void {
        $pdf->band([$data['site'], helper::str('report:title')], $data['name'], [
            helper::str('report:date', $data['date']) . '   ·   ' . helper::str('report:indexweek', $data['week']),
        ]);
        $pdf->para(helper::str('report:hello', $data['firstname']));
        $pdf->para(helper::str('report:intro'));

        $pdf->section(helper::str('report:missing'));
        if ($data['missing']) {
            $pdf->bullets($data['missing']);
        } else if ($data['allmet']) {
            $pdf->bullets([[helper::str('report:allmet'), 'green']]);
        } else {
            $pdf->bullets([[helper::str('report:minimumsmet'), 'green']]);
        }
        if ($data['index']['advice']) {
            $pdf->heading(helper::str('report:advice'));
            $pdf->bullets(array_map(fn($c) => [$c['dimension'] . ': ' . $c['text'], $c['light']], $data['index']['advice']));
        }

        // Weekly minimum.
        $s = $data['thisweek'];
        $pdf->section(helper::str('report:minimum'));
        $pdf->pairs([
            [helper::str('report:thisweek', $s['label']), s(helper::str('report:doneof', (object)$s))],
            [helper::str('report:stillmissing'), $s['met'] ? pdf_document::pill(helper::str('report:nothing'), 'green')
                : pdf_document::pill(helper::str('report:missingvalue', (object)$s), 'amber')],
            [helper::str('report:closedweeks'), s(helper::str('panel:weeksof', (object)$data['closed']))],
        ], 40);
        if ($data['closed']['notmet']) {
            $pdf->heading(helper::str('report:notmet'));
            $pdf->table([
                [helper::str('panel:week'), 40],
                [helper::str('export:hourstext'), 16, 'right'],
                [helper::str('export:days'), 14, 'right'],
                [helper::str('dossier:col_minimum'), 30, 'right'],
            ], array_map(fn($w) => [s($w['week']), s($w['hours']), $w['days'], s($w['minimum'])], $data['closed']['notmet']));
        }
        if ($data['gaps']) {
            $pdf->heading(helper::str('report:gaps', $data['maxgap']));
            $pdf->table([
                [helper::str('report:col_course'), 75],
                [helper::str('report:col_gap'), 25, 'right'],
            ], array_map(fn($g) => [
                s($g['course']),
                pdf_document::pill(helper::count_str('record:days', $g['days']), 'red'),
            ], $data['gaps']));
        }

        // Questions and work waiting.
        $pdf->section(helper::str('report:pending'));
        $grupos = [
            'questions' => helper::str('report:questions', $data['responsehours']),
            'grading' => helper::str('report:grading', $data['gradingdays']),
        ];
        foreach ($grupos as $clave => $titulo) {
            $pdf->heading($titulo);
            $items = $data['pending'][$clave];
            if (!$items['overdue'] && !$items['intime']) {
                $pdf->note(helper::str('record:noitems'));
                continue;
            }
            $filas = [];
            foreach (['overdue' => 'red', 'intime' => 'amber'] as $estado => $luz) {
                foreach ($items[$estado] as $i) {
                    $filas[] = [s($i['course']), s($i['label']), pdf_document::pill($i['wait'], $luz),
                        s(helper::str('report:state_' . $estado))];
                }
            }
            $pdf->table([
                [helper::str('report:col_course'), 26],
                [helper::str('report:col_item'), 40],
                [helper::str('report:col_wait'), 18, 'right'],
                [helper::str('report:col_state'), 16, 'right'],
            ], $filas);
        }

        // Index.
        $i = $data['index'];
        $pdf->section(helper::str('report:index', $data['week']));
        $pdf->pairs([[helper::str('panel:col_index'), pdf_document::pill($i['score'], $i['light'])]], 40);
        $pdf->table([
            [helper::str('record:dimension'), 40],
            [helper::str('record:score'), 20, 'right'],
            [helper::str('record:weight'), 20, 'right'],
            [helper::str('record:points'), 20, 'right'],
        ], array_map(fn($b) => [s($b['name']), pdf_document::pill($b['score'], $b['light']), s($b['weight']),
            s($b['points'])], $i['breakdown']));
        $pdf->note(helper::str('record:breakdown_note'));
        $pdf->note(helper::str('report:closing'));
    }
}
