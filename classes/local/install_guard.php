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
 * The one installation guard of the plugin.
 *
 * A real failure of local_fundae broke the Moodle installer: a get_config() called from the
 * footer while the schema did not exist yet. To keep that from happening again, every piece of
 * code that runs on every request (output hooks, navigation callbacks, anything) asks this class
 * first and does not touch get_config(), the database, the cache or licencia::estado() until it
 * says so.
 *
 * Order of the checks (specification 6.5), cheapest and safest first:
 *  1. CLI, AJAX and web service requests are not drawn pages: out.
 *  2. A page under the admin directory is where Moodle repairs itself: out. Decided with
 *     $PAGE->url (or $SCRIPT when the URL is not set yet), which do not touch the database.
 *  3. Installation or upgrade in progress: out. The checks differ and all are needed:
 *     during_initial_install() (site installation), upgraderunning (the upgrade running now) and
 *     moodle_needs_upgrading() (the installation wizard of a plugin, where the new code is already
 *     on disk and its schema is not). The latter is called with $checkupgradeflag = false: it then
 *     only compares the version hash with $CFG->allversionshash, without the live read of the
 *     config table, and it also answers true during an outage-less CLI upgrade, which the default
 *     mode reports as false. It stays inside a try/catch for dml_exception, as the specification
 *     asks.
 *
 * The answer is computed once per request.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class install_guard {
    /**
     * @var array|null Only under PHPUnit: values used instead of the real ones. Keys: cli, ajax,
     * ws, initialinstall (bool) and upgrading (callable replacing moodle_needs_upgrading()).
     * In production PHPUNIT_TEST is false and this is never read.
     */
    public static $pruebas = null;

    /** @var string|false|null Per-request memo of skip_reason(): null = not computed, false = safe. */
    protected static $memo = null;

    /**
     * Whether it is safe to read configuration, the database or the cache in this request.
     *
     * @return bool
     */
    public static function page_is_safe(): bool {
        return self::skip_reason() === null;
    }

    /**
     * Why the request must be left alone, or null if it is safe to continue.
     *
     * @return string|null
     */
    public static function skip_reason(): ?string {
        if (self::$memo === null) {
            self::$memo = self::calcular() ?? false;
        }
        return self::$memo === false ? null : self::$memo;
    }

    /**
     * Whether the database is ready for the plugin: no initial install, no upgrade running and no
     * upgrade pending. Lighter than page_is_safe(), for what must also work on the admin pages (the
     * entry in the primary navigation).
     *
     * @return bool
     */
    public static function schema_ready(): bool {
        global $CFG;
        try {
            return !self::valor('initialinstall', static function () {
                return during_initial_install();
            }) && empty($CFG->upgraderunning) && !self::necesita_actualizar();
        } catch (\dml_exception $e) {
            return false;
        }
    }

    /**
     * Forgets the per-request memo. Only the tests need it.
     *
     * @return void
     */
    public static function reset(): void {
        self::$memo = null;
    }

    /**
     * A real or, under PHPUnit, an overridden value.
     *
     * @param string $clave
     * @param callable $real
     * @return mixed
     */
    protected static function valor(string $clave, callable $real) {
        if (defined('PHPUNIT_TEST') && PHPUNIT_TEST && is_array(self::$pruebas) && array_key_exists($clave, self::$pruebas)) {
            return self::$pruebas[$clave];
        }
        return $real();
    }

    /**
     * The checks, in order.
     *
     * @return string|null
     */
    protected static function calcular(): ?string {
        global $CFG, $PAGE, $SCRIPT;

        if (
            self::valor('cli', static function () {
                return CLI_SCRIPT;
            })
            || self::valor('ajax', static function () {
                return defined('AJAX_SCRIPT') && AJAX_SCRIPT;
            })
            || self::valor('ws', static function () {
                return defined('WS_SERVER') && WS_SERVER;
            })
        ) {
            return 'cli, ajax or web service request';
        }

        $admin = '/' . trim((string)($CFG->admin ?? 'admin'), '/') . '/';
        if (isset($PAGE) && $PAGE->has_set_url()) {
            if (strpos($PAGE->url->out_omit_querystring(), $CFG->wwwroot . $admin) === 0) {
                return 'the URL is under the admin directory';
            }
        } else if (isset($SCRIPT) && strpos((string)$SCRIPT, $admin) === 0) {
            return 'the script is under the admin directory';
        }

        try {
            if (
                self::valor('initialinstall', static function () {
                    return during_initial_install();
                })
                || !empty($CFG->upgraderunning)
                || self::necesita_actualizar()
            ) {
                return 'installation or upgrade in progress';
            }
        } catch (\dml_exception $e) {
            return 'installation or upgrade in progress (schema not available yet)';
        }

        return null;
    }

    /**
     * Moodle's own check, replaceable under PHPUnit so that the exception path can be tested.
     *
     * @return bool
     */
    protected static function necesita_actualizar(): bool {
        if (defined('PHPUNIT_TEST') && PHPUNIT_TEST && is_array(self::$pruebas) && isset(self::$pruebas['upgrading'])) {
            return (bool)(self::$pruebas['upgrading'])();
        }
        return moodle_needs_upgrading(false);
    }
}
