<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_flowsupervisor;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Checks of the Moodle Plugins directory requirements that can be tested on the code itself: GPL
 * header and copyright in every file, third party libraries declared, CSS scoped to the plugin,
 * English names for the licence page and its strings, and a stable release.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
#[CoversNothing]
final class marketplace_test extends advanced_testcase {
    /** @var string Root of the plugin. */
    private const ROOT = __DIR__ . '/..';

    /**
     * The PHP, JavaScript source and template files of the plugin.
     *
     * @return string[]
     */
    private function files(): array {
        $todos = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $ruta = str_replace('\\', '/', $f->getPathname());
            if (preg_match('~/(amd/build|\.git|vendor)/~', $ruta)) {
                continue;
            }
            if (preg_match('/\.(php|js|mustache)$/', $ruta)) {
                $todos[] = $ruta;
            }
        }
        return $todos;
    }

    /**
     * Every file has the GPL header and a copyright line.
     *
     * @return void
     */
    public function test_headers(): void {
        foreach ($this->files() as $f) {
            $texto = file_get_contents($f);
            $this->assertStringContainsString('GNU General Public License', $texto, $f);
            $this->assertMatchesRegularExpression('/@copyright\s+\d{4}/', $texto, $f);
        }
    }

    /**
     * The documentation comment of every template ends where it should: a "}}" inside the
     * example context would close it early and print the rest of the example on the page.
     *
     * @return void
     */
    public function test_template_comments(): void {
        foreach (glob(self::ROOT . '/templates/*.mustache') as $f) {
            $texto = file_get_contents($f);
            $inicio = strpos($texto, '@template');
            $this->assertNotFalse($inicio, $f);
            $fin = strpos($texto, '}}', $inicio);
            $this->assertMatchesRegularExpression('/\n}}\n/', substr($texto, $fin - 1, 4), $f);
        }
    }

    /**
     * The fonts are declared as third party libraries, with their licence.
     *
     * @return void
     */
    public function test_thirdpartylibs(): void {
        $xml = simplexml_load_file(self::ROOT . '/thirdpartylibs.xml');
        $this->assertNotFalse($xml);
        $rutas = [];
        foreach ($xml->library as $lib) {
            $rutas[] = (string)$lib->location;
            $this->assertNotEmpty((string)$lib->license);
        }
        foreach (glob(self::ROOT . '/fonts/*.woff2') as $fuente) {
            $this->assertContains('fonts/' . basename($fuente), $rutas, basename($fuente));
        }
    }

    /**
     * Every CSS rule is scoped to the pages of the plugin.
     *
     * @return void
     */
    public function test_css_scoped(): void {
        $css = preg_replace('~/\*.*?\*/~s', '', file_get_contents(self::ROOT . '/styles.css'));
        // Selectors are what comes before a "{" that is not inside an at-rule header.
        preg_match_all('/(^|})\s*([^{}@][^{}]*)\{/', $css, $m);
        $this->assertNotEmpty($m[2]);
        foreach ($m[2] as $grupo) {
            foreach (explode(',', $grupo) as $selector) {
                $selector = trim($selector);
                if ($selector === '' || $selector[0] === '@' || preg_match('/^(from|to|\d+%)$/', $selector)) {
                    continue;
                }
                $this->assertStringStartsWith('.path-local-flowsupervisor', $selector);
            }
        }
    }

    /**
     * The licence page and its strings have English names.
     *
     * @return void
     */
    public function test_english_names(): void {
        $string = [];
        include(self::ROOT . '/lang/en/local_flowsupervisor.php');
        foreach (array_keys($string) as $clave) {
            $this->assertStringStartsNotWith('licencia', $clave);
        }
        $this->assertFileExists(self::ROOT . '/license.php');
        $this->assertTrue(class_exists(\local_flowsupervisor\local\license::class));
    }

    /**
     * Version 1.0, stable.
     *
     * @return void
     */
    public function test_stable(): void {
        $plugin = new \stdClass();
        include(self::ROOT . '/version.php');
        $this->assertSame(MATURITY_STABLE, $plugin->maturity);
        $this->assertMatchesRegularExpression('/^1\.\d+\.\d+$/', $plugin->release);
    }
}
