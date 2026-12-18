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
 * FormaFlow licence: activation, weekly check and the unlock decision.
 *
 * Follows the "plugin <-> licence server" contract shared by the FormaFlow plugins:
 * a signed proof (datos + firma) is stored only when the signature, component, nonce,
 * siteidentifier and normalised wwwroot all match; the plugin is unlocked only while that proof
 * verifies, still matches THIS site, says "valida" or "pruebas" and has not expired. If the server
 * does not answer, nothing changes until valido_hasta (the server grants 30 days of grace).
 *
 * The call never happens while a page is being drawn: only from the licence page buttons and the
 * weekly task.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class license {
    /** @var string Component that this licence protects. */
    public const COMPONENT = 'local_flowsupervisor';

    /** @var string Product name, as the licence server knows it. */
    public const PRODUCT = 'Supervisor Flow';

    /**
     * @var string Prefix of the licence keys of this product, by the FF-<slug> convention of the
     * other FormaFlow plugins (FF-FUN-...). Informative: the client never validates the key format,
     * the server does. Confirmed by the registration on the licence server (24 November 2026).
     */
    public const KEY_PREFIX = 'FF-SUP';

    /** @var string Licence server endpoint. */
    public const URL = 'https://licencias.formaflow.es/v1/licencias';

    /** @var string FormaFlow licence server public key (RSA 2048, PEM): the same in the three plugins. */
    public const PUBLIC_KEY = "-----BEGIN PUBLIC KEY-----\n"
        . "MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEA06fPzgjIfjgPKPHwKdLa\n"
        . "i3/WsxzURsMYQr7/F2ivpU2jqAW8iyMYXP4P+qlg/tC5op5ugCSUXLFExMVuTnnH\n"
        . "jeiPBoo854Z2UwAxO8Pjhn0mqOwSIvAuWUMkLxOuGuDQlvZyDO37uPtp1bALipOH\n"
        . "STUZCbffKuuCTjCfVo/i4uAuQLTDzEjlJj8cb+WL/6G6ME1dHuE8VdZgpEWBgYHE\n"
        . "VT09AbzMT9/l3V0tS3525P1GHR6NRmAe95kO/L22v512unG5WZkBdq9KX4d1jTG3\n"
        . "J8JCs4egxx1nWykh1C0PDuVTdKSyaMjT5nX7K0AjICMaVOy8Kn/ArJ80OkmD9cPo\n"
        . "AQIDAQAB\n"
        . "-----END PUBLIC KEY-----\n";

    /** @var string[] States that unlock the plugin. */
    public const VALID_STATES = ['valida', 'pruebas'];

    /** @var string[] States that are not an answer: never stored, they change nothing. */
    public const NOT_AN_ANSWER = ['peticion_invalida', 'error_servidor'];

    /** @var string|null Public key used instead of CLAVE_PUBLICA, only under PHPUnit. */
    public static $testpublickey = null;

    /** @var \stdClass|null Per-request cache of estado(). */
    protected static $cache = null;

    /**
     * Normalises a site address as the server does.
     *
     * Lower case, without http:// or https://, without a leading www., without anything from ? or #,
     * without trailing slashes: https://www.Campus.Centro.es/moodle/ becomes campus.centro.es/moodle.
     *
     * @param string $url
     * @return string
     */
    public static function normalise(string $url): string {
        $url = strtolower(trim($url));
        $url = preg_replace('#^https?://#', '', $url);
        $url = preg_replace('#^www\.#', '', $url);
        $url = preg_replace('/[?#].*$/', '', $url);
        return rtrim($url, '/');
    }

    /**
     * Activates the licence with the key typed by the administrator.
     *
     * @param string $clave
     * @return \stdClass {ok: bool, datos?: \stdClass, error?: string}
     */
    public static function activate(string $clave): \stdClass {
        return self::call_server('activar', preg_replace('/\s+/', '', $clave));
    }

    /**
     * Weekly check (and "Check now"). Also called without a key, so FormaFlow knows where the
     * plugin is installed without being activated.
     *
     * @return \stdClass {ok: bool, datos?: \stdClass, error?: string}
     */
    public static function check(): \stdClass {
        return self::call_server('comprobar', (string)get_config(self::COMPONENT, 'license_key'));
    }

    /**
     * Calls the licence server and stores the answer if, and only if, it is valid for this request.
     *
     * @param string $accion "activar" or "comprobar".
     * @param string $clave Licence key, without spaces (may be empty).
     * @param string|null $nonce Only for tests: the nonce to send. A new random one otherwise.
     * @return \stdClass {ok: bool, datos?: \stdClass, error?: string}
     */
    public static function call_server(string $accion, string $clave, ?string $nonce = null): \stdClass {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $nonce = $nonce ?? random_string(32);
        $version = self::version_on_disk();
        $cuerpo = json_encode([
            'accion' => $accion,
            'componente' => self::COMPONENT,
            'wwwroot' => $CFG->wwwroot,
            'siteidentifier' => $CFG->siteidentifier,
            'clave' => $clave,
            'nonce' => $nonce,
            'moodle_release' => $CFG->release,
            'plugin_version' => $version->version,
            'plugin_release' => $version->release,
        ]);

        $curl = new \curl();
        $curl->setHeader(['Content-Type: application/json']);
        $texto = $curl->post(self::URL, $cuerpo, ['CURLOPT_TIMEOUT' => 15, 'CURLOPT_CONNECTTIMEOUT' => 15]);
        $info = $curl->get_info();
        $codigo = (int)($info['http_code'] ?? 0);
        if ($curl->get_errno() || ($codigo !== 0 && $codigo >= 400)) {
            $detalle = $curl->error ?: 'HTTP ' . $codigo;
            return self::failure(get_string('license:error_connection', self::COMPONENT, $detalle));
        }

        $respuesta = json_decode((string)$texto);
        if (!is_object($respuesta) || !isset($respuesta->datos, $respuesta->firma) || !is_string($respuesta->datos)) {
            return self::failure(get_string('license:error_signature', self::COMPONENT));
        }
        if (!self::valid_signature($respuesta->datos, (string)$respuesta->firma)) {
            return self::failure(get_string('license:error_signature', self::COMPONENT));
        }
        $datos = json_decode($respuesta->datos);
        if (!is_object($datos)) {
            return self::failure(get_string('license:error_response', self::COMPONENT));
        }
        if (in_array((string)($datos->estado ?? ''), self::NOT_AN_ANSWER, true)) {
            return self::failure(get_string('license:error_server', self::COMPONENT, (string)$datos->estado));
        }
        if (
            (int)($datos->v ?? 0) !== 1
            || ($datos->componente ?? null) !== self::COMPONENT
            || ($datos->nonce ?? null) !== $nonce
            || ($datos->siteidentifier ?? null) !== $CFG->siteidentifier
            || ($datos->sitio ?? null) !== self::normalise($CFG->wwwroot)
        ) {
            return self::failure(get_string('license:error_response', self::COMPONENT));
        }

        set_config('license_data', $respuesta->datos, self::COMPONENT);
        set_config('license_signature', (string)$respuesta->firma, self::COMPONENT);
        set_config('license_key', $clave, self::COMPONENT);
        set_config('license_checked', time(), self::COMPONENT);
        unset_config('license_error', self::COMPONENT);
        self::$cache = null;

        return (object)['ok' => true, 'datos' => $datos];
    }

    /**
     * Whether the stored proof unlocks the plugin on this site, right now.
     *
     * @return \stdClass {desbloqueado: bool, motivo: string, datos: ?\stdClass}
     */
    public static function status(): \stdClass {
        global $CFG;

        if (self::$cache !== null) {
            return self::$cache;
        }
        $estado = (object)['unlocked' => false, 'reason' => 'sin_justificante', 'datos' => null];
        $texto = (string)get_config(self::COMPONENT, 'license_data');
        $firma = (string)get_config(self::COMPONENT, 'license_signature');
        if ($texto !== '' && $firma !== '') {
            $datos = self::valid_signature($texto, $firma) ? json_decode($texto) : null;
            if (!is_object($datos)) {
                $estado->reason = 'firma';
            } else {
                $estado->datos = $datos;
                if (
                    ($datos->componente ?? null) !== self::COMPONENT
                    || ($datos->siteidentifier ?? null) !== $CFG->siteidentifier
                    || ($datos->sitio ?? null) !== self::normalise($CFG->wwwroot)
                ) {
                    $estado->reason = 'otro_sitio';
                } else if (!in_array((string)($datos->estado ?? ''), self::VALID_STATES, true)) {
                    $estado->reason = (string)($datos->estado ?? '');
                } else if ((int)($datos->valido_hasta ?? 0) <= time()) {
                    $estado->reason = 'caducado';
                } else {
                    $estado->unlocked = true;
                    $estado->reason = '';
                }
            }
        }
        return self::$cache = $estado;
    }

    /**
     * Whether the plugin is unlocked.
     *
     * @return bool
     */
    public static function unlocked(): bool {
        return self::status()->unlocked;
    }

    /**
     * Guard for the protected pages: administrators go to the licence page, everyone else gets a
     * short notice. Call it after require_login().
     *
     * @return void
     */
    public static function require_unlocked(): void {
        if (self::unlocked()) {
            return;
        }
        if (has_capability('moodle/site:config', \context_system::instance())) {
            redirect(new \moodle_url('/local/flowsupervisor/license.php'));
        }
        throw new \moodle_exception('license:locked', self::COMPONENT);
    }

    /**
     * Guard for the web services of the ERP.
     *
     * @return void
     */
    public static function require_unlocked_service(): void {
        if (!self::unlocked()) {
            throw new \moodle_exception('license:locked', self::COMPONENT);
        }
    }

    /**
     * Forgets the per-request cache (after a change of the stored proof).
     *
     * @return void
     */
    public static function forget(): void {
        self::$cache = null;
    }

    /**
     * Verifies the signature of the exact text received.
     *
     * @param string $datos
     * @param string $firma Base64.
     * @return bool
     */
    protected static function valid_signature(string $datos, string $firma): bool {
        $pem = (defined('PHPUNIT_TEST') && PHPUNIT_TEST && self::$testpublickey !== null)
            ? self::$testpublickey : self::PUBLIC_KEY;
        if ($pem === '' || $firma === '') {
            return false;
        }
        $clave = openssl_pkey_get_public($pem);
        $binaria = base64_decode($firma, true);
        if ($clave === false || $binaria === false) {
            return false;
        }
        return openssl_verify($datos, $binaria, $clave, OPENSSL_ALGO_SHA256) === 1;
    }

    /**
     * Records the last failure without touching the stored proof.
     *
     * @param string $mensaje
     * @return \stdClass
     */
    protected static function failure(string $mensaje): \stdClass {
        set_config('license_error', userdate(time()) . ' · ' . $mensaje, self::COMPONENT);
        return (object)['ok' => false, 'error' => $mensaje];
    }

    /**
     * Version and release in version.php (the code on disk, which is what the server licenses).
     *
     * @return \stdClass {version: int, release: string}
     */
    protected static function version_on_disk(): \stdClass {
        $plugin = new \stdClass();
        include(__DIR__ . '/../../version.php');
        return (object)['version' => (int)$plugin->version, 'release' => (string)$plugin->release];
    }
}
