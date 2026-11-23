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
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the installation guard: each way of being unsafe, the safe case and the ORDER of the
 * checks (the cheap ones first, and nothing touches the database before them).
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\local\install_guard
 */
#[CoversClass(install_guard::class)]
final class install_guard_test extends advanced_testcase {
    /** @var mixed $SCRIPT before the test: resetAfterTest() does not restore it. */
    private $scriptantes;

    /**
     * PHPUnit runs in CLI: pretend to be a drawn page unless the test says otherwise.
     *
     * @return void
     */
    protected function setUp(): void {
        global $SCRIPT;
        parent::setUp();
        $this->resetAfterTest();
        $this->scriptantes = $SCRIPT ?? null;
        $this->pretend([]);
    }

    /**
     * Back to the real checks.
     *
     * @return void
     */
    protected function tearDown(): void {
        global $SCRIPT;
        $SCRIPT = $this->scriptantes;
        install_guard::$pruebas = null;
        install_guard::reset();
        parent::tearDown();
    }

    /**
     * A drawn page, with some values changed. The memo is forgotten.
     *
     * @param array $cambios
     * @return void
     */
    protected function pretend(array $cambios): void {
        install_guard::$pruebas = array_merge([
            'cli' => false,
            'ajax' => false,
            'ws' => false,
            'initialinstall' => false,
            'upgrading' => static function (): bool {
                return false;
            },
        ], $cambios);
        install_guard::reset();
    }

    /**
     * A normal page is safe.
     *
     * @return void
     */
    public function test_normal_page_is_safe(): void {
        $this->assertTrue(install_guard::page_is_safe());
        $this->assertNull(install_guard::skip_reason());
    }

    /**
     * CLI, AJAX and web service requests are each left alone, and nothing else is consulted.
     *
     * @return void
     */
    public function test_cli_ajax_and_ws_are_not_safe(): void {
        foreach (['cli', 'ajax', 'ws'] as $clave) {
            $this->pretend([$clave => true, 'upgrading' => function (): bool {
                $this->fail('The database check ran before the cheap checks');
            }]);
            $this->assertFalse(install_guard::page_is_safe(), $clave);
        }
    }

    /**
     * The site installation in progress.
     *
     * @return void
     */
    public function test_initial_install_is_not_safe(): void {
        $this->pretend(['initialinstall' => true]);
        $this->assertFalse(install_guard::page_is_safe());
    }

    /**
     * (a) While an upgrade is running, the guard says no.
     *
     * @return void
     */
    public function test_upgrade_running_is_not_safe(): void {
        global $CFG;
        $CFG->upgraderunning = time() + 600;
        install_guard::reset();
        $this->assertFalse(install_guard::page_is_safe());
        $this->assertSame('installation or upgrade in progress', install_guard::skip_reason());
    }

    /**
     * A plugin installation wizard (code on disk, schema pending) is not safe either.
     *
     * @return void
     */
    public function test_pending_upgrade_is_not_safe(): void {
        $this->pretend(['upgrading' => static function (): bool {
            return true;
        }]);
        $this->assertFalse(install_guard::page_is_safe());
    }

    /**
     * (b) The check of Moodle throws dml_exception when the schema is not there yet: the guard
     * absorbs it, says no and does not propagate it.
     *
     * @return void
     */
    public function test_dml_exception_is_absorbed(): void {
        $this->pretend(['upgrading' => static function (): bool {
            throw new \dml_read_exception('config table does not exist yet');
        }]);
        $this->assertFalse(install_guard::page_is_safe());
        $this->assertStringContainsString('schema not available yet', (string)install_guard::skip_reason());
    }

    /**
     * Administration pages are left alone, decided from the URL WITHOUT touching the database:
     * the database check is not even reached and no query is made.
     *
     * @return void
     */
    public function test_admin_page_is_not_safe_without_touching_the_database(): void {
        global $CFG, $DB, $PAGE;
        $PAGE->set_url(new \moodle_url($CFG->wwwroot . '/admin/index.php'));
        $this->pretend(['upgrading' => function (): bool {
            $this->fail('The database check ran before the /admin/ check');
        }]);
        $reads = $DB->perf_get_reads();

        $this->assertFalse(install_guard::page_is_safe());
        $this->assertSame('the URL is under the admin directory', install_guard::skip_reason());
        $this->assertSame($reads, $DB->perf_get_reads(), 'The guard made a query');
    }

    /**
     * Without a URL set yet (after_config), $SCRIPT decides.
     *
     * @return void
     */
    public function test_admin_script_without_url(): void {
        global $PAGE, $SCRIPT;
        $PAGE = new \moodle_page();
        $SCRIPT = '/admin/index.php';
        $this->pretend(['upgrading' => function (): bool {
            $this->fail('The database check ran before the /admin/ check');
        }]);

        $this->assertFalse(install_guard::page_is_safe());
        $this->assertSame('the script is under the admin directory', install_guard::skip_reason());
    }

    /**
     * A page outside the admin directory stays safe.
     *
     * @return void
     */
    public function test_other_page_is_safe(): void {
        global $CFG, $PAGE;
        $PAGE->set_url(new \moodle_url($CFG->wwwroot . '/course/view.php', ['id' => 2]));
        install_guard::reset();
        $this->assertTrue(install_guard::page_is_safe());
    }

    /**
     * The answer is computed once per request.
     *
     * @return void
     */
    public function test_answer_is_memoised(): void {
        $calls = 0;
        $this->pretend(['upgrading' => function () use (&$calls): bool {
            $calls++;
            return false;
        }]);
        install_guard::page_is_safe();
        install_guard::page_is_safe();
        install_guard::page_is_safe();
        $this->assertSame(1, $calls);
    }
}
