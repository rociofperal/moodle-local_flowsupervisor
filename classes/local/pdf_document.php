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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/pdflib.php');

/**
 * The PDF documents of Supervisor Flow (the dossier of a group and the report for a tutor), with
 * the look of the screens: a band in the brand colour of the theme darkened, clean tables with a
 * tinted header and the traffic lights of the panel.
 *
 * The same data always gives the same file: TCPDF's dates and random identifiers are pinned down
 * from the content, as the other FormaFlow plugins do with their dossiers.
 *
 * Every text arrives already translated; this class only draws.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pdf_document extends \pdf {
    /** @var string Main text. */
    public const TEXT = '#1f2937';

    /** @var string Secondary text. */
    public const TEXT2 = '#4b5563';

    /** @var string Lines. */
    public const LINE = '#e5e7eb';

    /** @var string Zebra rows. */
    public const SOFT = '#f8f9fa';

    /** @var string Brand colour when the theme sets none (Moodle blue, as the screens). */
    public const DEFAULT_BRAND = '#0f6cbf';

    /** @var string[] Figure colour of each light, the palette of the screens. */
    public const LIGHTS = [
        'green' => '#0f7b3d',
        'amber' => '#b45309',
        'red' => '#be185d',
        'neutral' => '#4b5563',
    ];

    /** @var string[] Pill background of each light. */
    public const PILLS = [
        'green' => '#dcfce7',
        'amber' => '#fef3c7',
        'red' => '#fce7f3',
        'neutral' => '#f1f2f4',
    ];

    /** @var string Line at the top of the pages after the first. */
    protected $headerline = '';

    /** @var string Line at the foot of every page. */
    protected $footerline = '';

    /**
     * A new A4 document.
     *
     * @param string $title
     * @param string $header Line at the top of the pages after the first.
     * @param string $footer Line at the foot of every page.
     * @param int $date Creation date written in the file.
     * @param string $seed Stable text of the content, for the identifiers of the file.
     */
    public function __construct(string $title, string $header, string $footer, int $date, string $seed) {
        parent::__construct('P', 'mm', 'A4');
        $this->headerline = $header;
        $this->footerline = $footer;
        $this->tcpdflink = false;
        $this->SetTitle($title);
        $this->SetCreator('Supervisor Flow');
        $this->SetAuthor(format_string(get_site()->fullname));
        $this->setDocCreationTimestamp($date);
        $this->setDocModificationTimestamp($date);
        $this->file_id = md5($seed);
        $this->hash_key = hash_hmac('sha256', $seed, 'local_flowsupervisor', false);
        $this->SetMargins(15, 16, 15);
        $this->SetHeaderMargin(8);
        $this->SetFooterMargin(12);
        $this->SetAutoPageBreak(true, 18);
        $this->setPrintHeader(true);
        $this->setPrintFooter(true);
        $this->SetFont('freesans', '', 9);
        $this->AddPage();
    }

    /**
     * Page header: nothing on the first page, which opens with the band.
     *
     * @return void
     */
    public function Header() { // phpcs:ignore moodle.NamingConventions.ValidFunctionName.LowercaseMethod
        if ($this->getPage() <= 1) {
            return;
        }
        $this->SetY(8);
        $this->SetFont('freesans', '', 7.5);
        $this->SetTextColor(...self::rgb(self::TEXT2));
        $this->Cell(0, 4, $this->headerline, 0, 1, 'L', false, '', 1);
        $this->SetDrawColor(...self::rgb(self::LINE));
        $this->SetLineWidth(0.2);
        $this->Line($this->lMargin, $this->GetY() + 0.5, $this->getPageWidth() - $this->rMargin, $this->GetY() + 0.5);
        $this->SetTextColor(...self::rgb(self::TEXT));
    }

    /**
     * Page footer: the fixed line and the page number.
     *
     * @return void
     */
    public function Footer() { // phpcs:ignore moodle.NamingConventions.ValidFunctionName.LowercaseMethod
        $this->SetY(-13);
        $this->SetDrawColor(...self::rgb(self::LINE));
        $this->SetLineWidth(0.2);
        $this->Line($this->lMargin, $this->GetY(), $this->getPageWidth() - $this->rMargin, $this->GetY());
        $this->SetY(-11);
        $this->SetFont('freesans', '', 7);
        $this->SetTextColor(...self::rgb(self::TEXT2));
        $this->Cell(0, 4, $this->footerline, 0, 0, 'L', false, '', 1);
        $this->Cell(0, 4, $this->getAliasNumPage() . ' / ' . $this->getAliasNbPages(), 0, 0, 'R');
        $this->SetTextColor(...self::rgb(self::TEXT));
    }

    /**
     * The brand colour of the theme.
     *
     * @return string #rrggbb
     */
    public static function brand(): string {
        global $CFG;
        foreach (array_unique(['theme_' . $CFG->theme, 'theme_boost']) as $tema) {
            foreach (['brandcolor', 'brandcolour'] as $ajuste) {
                $color = \core_text::strtolower(trim((string)get_config($tema, $ajuste)));
                if (preg_match('/^#[0-9a-f]{6}$/', $color)) {
                    return $color;
                }
                if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $color, $m)) {
                    return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
                }
            }
        }
        return self::DEFAULT_BRAND;
    }

    /**
     * The band colour: the brand darkened with the 45 % black layer of the screens.
     *
     * @return string #rrggbb
     */
    public static function band_colour(): string {
        return self::mix('#000000', self::brand(), 0.45);
    }

    /**
     * #rrggbb to [r, g, b].
     *
     * @param string $hex
     * @return int[]
     */
    public static function rgb(string $hex): array {
        return array_map('hexdec', str_split(ltrim($hex, '#'), 2));
    }

    /**
     * A colour laid over another with some opacity.
     *
     * @param string $front
     * @param string $back
     * @param float $alpha Opacity of the front colour.
     * @return string #rrggbb
     */
    public static function mix(string $front, string $back, float $alpha): string {
        $f = self::rgb($front);
        $b = self::rgb($back);
        $c = [];
        for ($i = 0; $i < 3; $i++) {
            $c[] = (int)round($f[$i] * $alpha + $b[$i] * (1 - $alpha));
        }
        return vsprintf('#%02x%02x%02x', $c);
    }

    /**
     * Writes HTML at the current position.
     *
     * @param string $html
     * @return void
     */
    public function html(string $html): void {
        $this->SetTextColor(...self::rgb(self::TEXT));
        $this->writeHTML($html, true, false, true, false, '');
    }

    /**
     * Starts a new page if less than some height is left, so a title never stays alone at the foot.
     *
     * @param float $alto mm
     * @return void
     */
    public function keep(float $alto): void {
        if ($this->GetY() + $alto > $this->getPageHeight() - 22) {
            $this->AddPage();
        }
    }

    /**
     * The header band: brand colour, a small line, the title and the data below it.
     *
     * @param string[] $linea
     * @param string $titulo
     * @param string[] $datos
     * @return void
     */
    public function band(array $linea, string $titulo, array $datos): void {
        $banda = self::band_colour();
        $html = '<div style="font-size:7.5pt; font-weight:bold; color:' . self::mix('#ffffff', $banda, 0.78) . ';">'
            . s(\core_text::strtoupper(implode('   ·   ', $linea))) . '</div>'
            . '<div style="font-size:19pt; font-weight:bold; color:#ffffff;">' . s($titulo) . '</div>'
            . '<div style="font-size:9pt; color:' . self::mix('#ffffff', $banda, 0.9) . ';">'
            . implode('<br>', array_map('s', $datos)) . '</div>';
        $x = $this->lMargin;
        $ancho = $this->getPageWidth() - $this->lMargin - $this->rMargin;
        $y = $this->GetY();
        $this->startTransaction();
        $this->writeHTMLCell($ancho - 14, 0, $x + 7, $y + 6, $html, 0, 1);
        $alto = $this->GetY() - $y + 5;
        $this->rollbackTransaction(true);
        $this->RoundedRect($x, $y, $ancho, $alto, 3, '1111', 'F', [], self::rgb($banda));
        $this->writeHTMLCell($ancho - 14, 0, $x + 7, $y + 6, $html, 0, 1);
        $this->SetY($y + $alto + 5);
    }

    /**
     * Title of a section, underlined in the brand colour.
     *
     * @param string $titulo
     * @param bool $nuevapagina Start it on a new page.
     * @return void
     */
    public function section(string $titulo, bool $nuevapagina = false): void {
        if ($nuevapagina) {
            $this->AddPage();
        } else {
            $this->keep(32);
            $this->Ln(2);
        }
        $this->html('<table cellpadding="0"><tr><td style="font-size:12.5pt; font-weight:bold; color:' . self::band_colour()
            . '; border-bottom:1px solid ' . self::brand() . ';">' . s($titulo) . '</td></tr></table>'
            . '<div style="font-size:3pt;"> </div>');
    }

    /**
     * A smaller title inside a section.
     *
     * @param string $titulo
     * @return void
     */
    public function heading(string $titulo): void {
        $this->keep(24);
        $this->html('<div style="font-size:10pt; font-weight:bold; color:' . self::TEXT . ';">' . s($titulo) . '</div>');
    }

    /**
     * A small grey note.
     *
     * @param string $texto
     * @return void
     */
    public function note(string $texto): void {
        $this->html('<div style="font-size:7.5pt; color:' . self::TEXT2 . ';">' . s($texto) . '</div>');
        $this->Ln(1);
    }

    /**
     * A paragraph of normal text.
     *
     * @param string $texto
     * @return void
     */
    public function para(string $texto): void {
        $this->html('<div style="font-size:9pt;">' . s($texto) . '</div>');
        $this->Ln(1);
    }

    /**
     * A list of points, each with an optional light on the left.
     *
     * @param array $puntos [text, light] pairs; light may be ''.
     * @return void
     */
    public function bullets(array $puntos): void {
        $html = '<table cellpadding="2.5">';
        foreach ($puntos as [$texto, $luz]) {
            $color = self::LIGHTS[$luz] ?? self::TEXT2;
            $html .= '<tr nobr="true"><td width="4%" style="color:' . $color . '; font-size:11pt; font-weight:bold;">•</td>'
                . '<td width="96%" style="font-size:9pt; border-bottom:0.3px solid ' . self::LINE . ';">'
                . s($texto) . '</td></tr>';
        }
        $this->html($html . '</table>');
        $this->Ln(1);
    }

    /**
     * A pill with the colours of a light.
     *
     * @param string $texto
     * @param string $luz green, amber, red or neutral.
     * @return string HTML
     */
    public static function pill(string $texto, string $luz): string {
        return '<span style="background-color:' . (self::PILLS[$luz] ?? self::PILLS['neutral']) . '; color:'
            . (self::LIGHTS[$luz] ?? self::TEXT) . '; font-weight:bold;">&nbsp;' . s($texto) . '&nbsp;</span>';
    }

    /**
     * A table: tinted header and zebra rows.
     *
     * @param array $cabecera [text, width %, align]
     * @param array $filas Cells already escaped (HTML).
     * @return void
     */
    public function table(array $cabecera, array $filas): void {
        $tinte = self::mix(self::brand(), '#ffffff', 0.12);
        $tinta = self::band_colour();
        $alinea = fn(array $col): string => !empty($col[2]) ? ' text-align:' . $col[2] . ';' : '';
        $html = '<table cellpadding="3"><thead><tr>';
        foreach ($cabecera as $col) {
            $html .= '<th width="' . $col[1] . '%" style="background-color:' . $tinte . '; color:' . $tinta
                . '; font-weight:bold; font-size:7pt;' . $alinea($col) . '">' . s($col[0]) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach (array_values($filas) as $i => $fila) {
            $fondo = $i % 2 ? self::SOFT : '#ffffff';
            $html .= '<tr nobr="true">';
            foreach (array_values($fila) as $j => $valor) {
                $html .= '<td width="' . $cabecera[$j][1] . '%" style="background-color:' . $fondo . '; font-size:7.5pt;'
                    . ' border-bottom:0.3px solid ' . self::LINE . ';' . $alinea($cabecera[$j]) . '">' . $valor . '</td>';
            }
            $html .= '</tr>';
        }
        $this->html($html . '</tbody></table>');
        $this->Ln(1);
    }

    /**
     * Two columns of label and value.
     *
     * @param array $pares [label, value already escaped]
     * @param int $ancho Width of the label column, %.
     * @return void
     */
    public function pairs(array $pares, int $ancho = 40): void {
        $html = '<table cellpadding="3">';
        foreach (array_values($pares) as $i => [$etiqueta, $valor]) {
            $fondo = $i % 2 ? self::SOFT : '#ffffff';
            $html .= '<tr nobr="true"><td width="' . $ancho . '%" style="background-color:' . $fondo . '; color:' . self::TEXT2
                . '; font-size:8pt; border-bottom:0.3px solid ' . self::LINE . ';">' . s($etiqueta) . '</td>'
                . '<td width="' . (100 - $ancho) . '%" style="background-color:' . $fondo . '; font-size:8pt; font-weight:bold;'
                . ' border-bottom:0.3px solid ' . self::LINE . ';">' . $valor . '</td></tr>';
        }
        $this->html($html . '</table>');
        $this->Ln(1);
    }

    /**
     * The fingerprint of the content, at the end.
     *
     * @param string $titulo
     * @param string $texto Explanation.
     * @param array $pares [label, value] already escaped: the fingerprint and the date.
     * @return void
     */
    public function fingerprint(string $titulo, string $texto, array $pares): void {
        $this->section($titulo);
        $this->note($texto);
        $this->pairs($pares, 30);
    }

    /**
     * The file as a string.
     *
     * @return string
     */
    public function content(): string {
        return $this->Output('', 'S');
    }
}
