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
class licencia {
    /** @var string Component that this licence protects. */
    public const COMPONENTE = 'local_flowsupervisor';

    /** @var string Product name, as the licence server knows it. */
    public const PRODUCTO = 'Supervisor Flow';

    /**
     * @var string Prefix of the licence keys of this product, by the FF-<slug> convention of the
     * other FormaFlow plugins (FF-FUN-...). Informative: the client never validates the key format,
     * the server does. The definitive prefix is fixed when the server registers the plugin (B14).
     */
    public const PREFIJO_CLAVE = 'FF-SUP';

    /** @var string Licence server endpoint. */
    public const URL = 'https://licencias.formaflow.es/v1/licencias';

    /** @var string FormaFlow licence server public key (RSA 2048, PEM): the same in the three plugins. */
    public const CLAVE_PUBLICA = "-----BEGIN PUBLIC KEY-----\n"
        . "MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEA06fPzgjIfjgPKPHwKdLa\n"
        . "i3/WsxzURsMYQr7/F2ivpU2jqAW8iyMYXP4P+qlg/tC5op5ugCSUXLFExMVuTnnH\n"
        . "jeiPBoo854Z2UwAxO8Pjhn0mqOwSIvAuWUMkLxOuGuDQlvZyDO37uPtp1bALipOH\n"
        . "STUZCbffKuuCTjCfVo/i4uAuQLTDzEjlJj8cb+WL/6G6ME1dHuE8VdZgpEWBgYHE\n"
        . "VT09AbzMT9/l3V0tS3525P1GHR6NRmAe95kO/L22v512unG5WZkBdq9KX4d1jTG3\n"
        . "J8JCs4egxx1nWykh1C0PDuVTdKSyaMjT5nX7K0AjICMaVOy8Kn/ArJ80OkmD9cPo\n"
        . "AQIDAQAB\n"
        . "-----END PUBLIC KEY-----\n";

    /** @var string[] States that unlock the plugin. */
    public const ESTADOS_VALIDOS = ['valida', 'pruebas'];

    /** @var string[] States that are not an answer: never stored, they change nothing. */
    public const NO_ES_RESPUESTA = ['peticion_invalida', 'error_servidor'];

    /** @var string|null Public key used instead of CLAVE_PUBLICA, only under PHPUnit. */
    public static $clavepublicapruebas = null;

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
    public static function normalizar(string $url): string {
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
    public static function activar(string $clave): \stdClass {
        return self::llamar('activar', preg_replace('/\s+/', '', $clave));
    }

    /**
     * Weekly check (and "Check now"). Also called without a key, so FormaFlow knows where the
     * plugin is installed without being activated.
     *
     * @return \stdClass {ok: bool, datos?: \stdClass, error?: string}
     */
    public static function comprobar(): \stdClass {
        return self::llamar('comprobar', (string)get_config(self::COMPONENTE, 'licencia_clave'));
    }

    /**
     * Calls the licence server and stores the answer if, and only if, it is valid for this request.
     *
     * @param string $accion "activar" or "comprobar".
     * @param string $clave Licence key, without spaces (may be empty).
     * @param string|null $nonce Only for tests: the nonce to send. A new random one otherwise.
     * @return \stdClass {ok: bool, datos?: \stdClass, error?: string}
     */
    public static function llamar(string $accion, string $clave, ?string $nonce = null): \stdClass {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $nonce = $nonce ?? random_string(32);
        $version = self::version_en_disco();
        $cuerpo = json_encode([
            'accion' => $accion,
            'componente' => self::COMPONENTE,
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
            return self::fallo(get_string('licencia:error_conexion', self::COMPONENTE, $detalle));
        }

        $respuesta = json_decode((string)$texto);
        if (!is_object($respuesta) || !isset($respuesta->datos, $respuesta->firma) || !is_string($respuesta->datos)) {
            return self::fallo(get_string('licencia:error_firma', self::COMPONENTE));
        }
        if (!self::firma_valida($respuesta->datos, (string)$respuesta->firma)) {
            return self::fallo(get_string('licencia:error_firma', self::COMPONENTE));
        }
        $datos = json_decode($respuesta->datos);
        if (!is_object($datos)) {
            return self::fallo(get_string('licencia:error_respuesta', self::COMPONENTE));
        }
        if (in_array((string)($datos->estado ?? ''), self::NO_ES_RESPUESTA, true)) {
            return self::fallo(get_string('licencia:error_servidor', self::COMPONENTE, (string)$datos->estado));
        }
        if (
            (int)($datos->v ?? 0) !== 1
            || ($datos->componente ?? null) !== self::COMPONENTE
            || ($datos->nonce ?? null) !== $nonce
            || ($datos->siteidentifier ?? null) !== $CFG->siteidentifier
            || ($datos->sitio ?? null) !== self::normalizar($CFG->wwwroot)
        ) {
            return self::fallo(get_string('licencia:error_respuesta', self::COMPONENTE));
        }

        set_config('licencia_datos', $respuesta->datos, self::COMPONENTE);
        set_config('licencia_firma', (string)$respuesta->firma, self::COMPONENTE);
        set_config('licencia_clave', $clave, self::COMPONENTE);
        set_config('licencia_comprobada_el', time(), self::COMPONENTE);
        unset_config('licencia_error', self::COMPONENTE);
        self::$cache = null;

        return (object)['ok' => true, 'datos' => $datos];
    }

    /**
     * Whether the stored proof unlocks the plugin on this site, right now.
     *
     * @return \stdClass {desbloqueado: bool, motivo: string, datos: ?\stdClass}
     */
    public static function estado(): \stdClass {
        global $CFG;

        if (self::$cache !== null) {
            return self::$cache;
        }
        $estado = (object)['desbloqueado' => false, 'motivo' => 'sin_justificante', 'datos' => null];
        $texto = (string)get_config(self::COMPONENTE, 'licencia_datos');
        $firma = (string)get_config(self::COMPONENTE, 'licencia_firma');
        if ($texto !== '' && $firma !== '') {
            $datos = self::firma_valida($texto, $firma) ? json_decode($texto) : null;
            if (!is_object($datos)) {
                $estado->motivo = 'firma';
            } else {
                $estado->datos = $datos;
                if (
                    ($datos->componente ?? null) !== self::COMPONENTE
                    || ($datos->siteidentifier ?? null) !== $CFG->siteidentifier
                    || ($datos->sitio ?? null) !== self::normalizar($CFG->wwwroot)
                ) {
                    $estado->motivo = 'otro_sitio';
                } else if (!in_array((string)($datos->estado ?? ''), self::ESTADOS_VALIDOS, true)) {
                    $estado->motivo = (string)($datos->estado ?? '');
                } else if ((int)($datos->valido_hasta ?? 0) <= time()) {
                    $estado->motivo = 'caducado';
                } else {
                    $estado->desbloqueado = true;
                    $estado->motivo = '';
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
    public static function desbloqueado(): bool {
        return self::estado()->desbloqueado;
    }

    /**
     * Guard for the protected pages: administrators go to the licence page, everyone else gets a
     * short notice. Call it after require_login().
     *
     * @return void
     */
    public static function exigir(): void {
        if (self::desbloqueado()) {
            return;
        }
        if (has_capability('moodle/site:config', \context_system::instance())) {
            redirect(new \moodle_url('/local/flowsupervisor/licencia.php'));
        }
        throw new \moodle_exception('licencia:bloqueado', self::COMPONENTE);
    }

    /**
     * Guard for the web services of the ERP.
     *
     * @return void
     */
    public static function exigir_servicio(): void {
        if (!self::desbloqueado()) {
            throw new \moodle_exception('licencia:bloqueado', self::COMPONENTE);
        }
    }

    /**
     * Forgets the per-request cache (after a change of the stored proof).
     *
     * @return void
     */
    public static function olvidar(): void {
        self::$cache = null;
    }

    /**
     * Verifies the signature of the exact text received.
     *
     * @param string $datos
     * @param string $firma Base64.
     * @return bool
     */
    protected static function firma_valida(string $datos, string $firma): bool {
        $pem = (defined('PHPUNIT_TEST') && PHPUNIT_TEST && self::$clavepublicapruebas !== null)
            ? self::$clavepublicapruebas : self::CLAVE_PUBLICA;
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
    protected static function fallo(string $mensaje): \stdClass {
        set_config('licencia_error', userdate(time()) . ' · ' . $mensaje, self::COMPONENTE);
        return (object)['ok' => false, 'error' => $mensaje];
    }

    /**
     * Version and release in version.php (the code on disk, which is what the server licenses).
     *
     * @return \stdClass {version: int, release: string}
     */
    protected static function version_en_disco(): \stdClass {
        $plugin = new \stdClass();
        include(__DIR__ . '/../../version.php');
        return (object)['version' => (int)$plugin->version, 'release' => (string)$plugin->release];
    }
}
