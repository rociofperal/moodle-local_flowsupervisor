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
 * Drawing of the tutoring dossier: the summary on the first page, one part per tutor and the
 * fingerprint at the end.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dossier_layout {
    /**
     * Draws the whole dossier.
     *
     * @param pdf_document $pdf
     * @param array $data dossier::build()
     * @param string $huella
     * @param string $fecha
     * @return void
     */
    public static function draw(pdf_document $pdf, array $data, string $huella, string $fecha): void {
        $c = $data['course'];
        $pdf->band(
            [$data['site'], helper::str('dossier:title')],
            $c['name'],
            [
                helper::str('dossier:dates', $c['dates']) . '   ·   '
                    . ($c['group'] !== '' ? helper::str('dossier:group', $c['group']) : helper::str('dossier:wholecourse')),
                helper::str('dossier:learners', $c['learners']) . '   ·   ' . helper::str('dossier:period', $c['period']),
            ]
        );
        self::summary($pdf, $data['summary']);
        foreach ($data['tutors'] as $t) {
            self::tutor($pdf, $t);
        }
        $pdf->fingerprint(helper::str('dossier:fingerprint'), helper::str('dossier:fingerprint_text'), [
            [helper::str('dossier:fingerprint_value'), '<span style="font-family:freemono; font-size:7.5pt;">'
                . s($huella) . '</span>'],
            [helper::str('dossier:generated'), s($fecha)],
        ]);
    }

    /**
     * Summary table, one row per tutor.
     *
     * @param pdf_document $pdf
     * @param array $filas
     * @return void
     */
    protected static function summary(pdf_document $pdf, array $filas): void {
        $pdf->section(helper::str('dossier:summary'));
        if (!$filas) {
            $pdf->para(helper::str('dossier:notutors'));
            return;
        }
        $pdf->note(helper::str('dossier:summary_note'));
        $pdf->table([
            [helper::str('panel:col_tutor'), 22],
            [helper::str('panel:col_learners'), 9, 'right'],
            [helper::str('dossier:col_coursehours'), 11, 'right'],
            [helper::str('dossier:col_weeksmet'), 12, 'right'],
            [helper::str('dossier:col_answered'), 13, 'right'],
            [helper::str('dossier:col_graded'), 13, 'right'],
            [helper::str('dossier:col_overdue'), 10, 'right'],
            [helper::str('dossier:col_lastindex'), 10, 'right'],
        ], array_map(fn($f) => [
            '<b>' . s($f['name']) . '</b>',
            $f['learners'],
            s($f['hours']),
            s($f['weeks']),
            s($f['answered']),
            s($f['graded']),
            $f['overdue'] ? pdf_document::pill((string)$f['overdue'], 'red') : '0',
            pdf_document::pill($f['index']['score'], $f['index']['light']),
        ], $filas));
    }

    /**
     * The part of one tutor.
     *
     * @param pdf_document $pdf
     * @param array $t
     * @return void
     */
    protected static function tutor(pdf_document $pdf, array $t): void {
        $pdf->section($t['name'], true);
        $pdf->pairs([
            [helper::str('export:username'), s($t['username'])],
            [helper::str('dossier:email'), s($t['email'])],
            [helper::str('course:col_groups'), s($t['groups'])],
            [helper::str('panel:col_learners'), $t['learners']],
        ], 30);

        $pdf->heading(helper::str('dossier:weeks'));
        if ($t['weeks']) {
            $pdf->table([
                [helper::str('panel:week'), 30],
                [helper::str('dossier:col_total'), 13, 'right'],
                [helper::str('dossier:col_course'), 13, 'right'],
                [helper::str('export:days'), 9, 'right'],
                [helper::str('dossier:col_minimum'), 22, 'right'],
                [helper::str('export:met'), 13, 'right'],
            ], array_map(fn($s) => [
                s($s['week']),
                s($s['hours']),
                s($s['course']),
                $s['days'],
                s($s['minimum']),
                pdf_document::pill(get_string($s['met'] ? 'yes' : 'no'), $s['met'] ? 'green' : 'red'),
            ], $t['weeks']));
        } else {
            $pdf->note(helper::str('dossier:noweeks'));
        }

        $pdf->heading(helper::str('dossier:index'));
        if ($t['index']) {
            $cabecera = [[helper::str('panel:week'), 16], [helper::str('panel:col_index'), 16, 'right']];
            foreach (index::DIMENSIONS as $d) {
                $cabecera[] = [helper::str('dimension:' . $d), 17, 'right'];
            }
            $pdf->table($cabecera, array_map(function ($f) {
                $fila = [s($f['week']), pdf_document::pill($f['score'], $f['light'])];
                foreach (index::DIMENSIONS as $d) {
                    $fila[] = pdf_document::pill($f[$d], $f[$d . 'light']);
                }
                return $fila;
            }, $t['index']));
            $pdf->note(helper::str('dossier:index_note'));
        } else {
            $pdf->note(helper::str('dossier:noweeks'));
        }

        $pdf->heading(helper::str('dossier:activity'));
        $a = $t['activity'];
        $r = $t['answers'];
        $pdf->pairs([
            [helper::str('dossier:discussions'), $a['discussions']],
            [helper::str('dossier:replies'), $a['replies']],
            [helper::str('dossier:messages'), $a['messages']],
            [helper::str('dossier:answered'), s(helper::str('dossier:closedsummary', (object)$r['response']))],
            [helper::str('dossier:graded'), s(helper::str('dossier:closedsummary', (object)$r['grading']))],
            [helper::str('dossier:opennow'), s(helper::str('dossier:openoverdue', (object)['open' => $t['open'],
                'overdue' => $t['overdue']]))],
        ], 45);
        $pdf->note(helper::str('dossier:activity_note'));

        if ($t['items']) {
            $pdf->heading(helper::str('dossier:items'));
            $pdf->table([
                [helper::str('dossier:col_type'), 18],
                [helper::str('dossier:col_learner'), 22],
                [helper::str('dossier:col_opened'), 17],
                [helper::str('dossier:col_closed'), 17],
                [helper::str('dossier:col_time'), 14, 'right'],
                [helper::str('dossier:col_ontime'), 12, 'right'],
            ], array_map(fn($i) => [
                s($i['type']),
                s($i['learner']),
                s($i['opened']),
                s($i['closed']),
                s($i['time']),
                pdf_document::pill(get_string($i['ontime'] ? 'yes' : 'no'), $i['ontime'] ? 'green' : 'red'),
            ], $t['items']));
            if ($t['moreitems']) {
                $pdf->note(helper::str('record:moreitems', $t['moreitems']));
            }
        }

        $pdf->heading(helper::str('dossier:sessions'));
        if ($t['sessions']) {
            $pdf->table([
                [helper::str('record:start'), 28],
                [helper::str('dossier:col_end'), 14],
                [helper::str('record:duration'), 16, 'right'],
                [helper::str('record:ip'), 24],
                [helper::str('record:source'), 18],
            ], array_map(
                fn($s) => array_map('s', [$s['start'], $s['end'], $s['duration'], $s['ip'], $s['source']]),
                $t['sessions']
            ));
            if ($t['moresessions']) {
                $pdf->note(helper::str('record:moreitems', $t['moresessions']));
            }
        } else {
            $pdf->note(helper::str('dossier:nosessions'));
        }

        $pdf->heading(helper::str('dossier:flags'));
        if ($t['flags']) {
            $pdf->bullets(array_map(fn($f) => [$f, 'red'], $t['flags']));
        } else {
            $pdf->note(helper::str('dossier:noflags'));
        }
    }
}
