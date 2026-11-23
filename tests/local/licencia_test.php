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
 * Tests for the FormaFlow licence: what unlocks, what blocks and what is never stored.
 *
 * A key pair generated for the tests stands in for FormaFlow's; the server answers are mocked.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\local\licencia
 */
#[CoversClass(licencia::class)]
final class licencia_test extends advanced_testcase {
    /** @var \OpenSSLAsymmetricKey|resource Private key of the tests. */
    protected static $privada;

    /** @var string Public key of the tests (PEM). */
    protected static $publica;

    /**
     * One key pair for the whole class: generating RSA keys is slow.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::$privada = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        self::$publica = openssl_pkey_get_details(self::$privada)['key'];
    }

    /**
     * Uses the test public key.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        licencia::$clavepublicapruebas = self::$publica;
        licencia::olvidar();
    }

    /**
     * Back to the real public key.
     *
     * @return void
     */
    protected function tearDown(): void {
        licencia::$clavepublicapruebas = null;
        licencia::olvidar();
        parent::tearDown();
    }

    /**
     * A server answer for this site, with some fields changed.
     *
     * @param array $cambios
     * @return array
     */
    protected function datos(array $cambios = []): array {
        global $CFG;
        return array_merge([
            'v' => 1,
            'accion' => 'activar',
            'componente' => licencia::COMPONENTE,
            'clave' => 'CLAVE-PRUEBA',
            'nonce' => 'nonce-de-prueba',
            'sitio' => licencia::normalizar($CFG->wwwroot),
            'siteidentifier' => $CFG->siteidentifier,
            'emitido' => time(),
            'valido_hasta' => time() + 37 * DAYSECS,
            'estado' => 'valida',
            'bloquear' => false,
            'mensaje' => 'Licencia válida.',
            'plugin' => licencia::PRODUCTO,
        ], $cambios);
    }

    /**
     * Signs an answer as the server does: the exact JSON text.
     *
     * @param array $datos
     * @return array [texto, firma en base64]
     */
    protected function firmar(array $datos): array {
        $texto = json_encode($datos);
        openssl_sign($texto, $firma, self::$privada, OPENSSL_ALGO_SHA256);
        return [$texto, base64_encode($firma)];
    }

    /**
     * Stores a proof directly, as if it had been received.
     *
     * @param array $datos
     * @return void
     */
    protected function guardar(array $datos): void {
        [$texto, $firma] = $this->firmar($datos);
        set_config('licencia_datos', $texto, licencia::COMPONENTE);
        set_config('licencia_firma', $firma, licencia::COMPONENTE);
        licencia::olvidar();
    }

    /**
     * Addresses are normalised as the server does.
     *
     * @return void
     */
    public function test_normalizar(): void {
        $this->assertSame('campus.centro.es/moodle', licencia::normalizar('https://www.Campus.Centro.es/moodle/'));
        $this->assertSame('campus.centro.es', licencia::normalizar('http://campus.centro.es?x=1#a'));
        $this->assertSame('localhost:8088', licencia::normalizar('http://localhost:8088//'));
    }

    /**
     * Without a proof, the plugin is blocked.
     *
     * @return void
     */
    public function test_sin_justificante_bloquea(): void {
        $this->assertFalse(licencia::desbloqueado());
        $this->assertSame('sin_justificante', licencia::estado()->motivo);
    }

    /**
     * A valid proof unlocks, both for the licensed site and for its test environment.
     *
     * @return void
     */
    public function test_valida_y_pruebas_desbloquean(): void {
        $this->guardar($this->datos());
        $this->assertTrue(licencia::desbloqueado());
        $this->guardar($this->datos(['estado' => 'pruebas']));
        $this->assertTrue(licencia::desbloqueado());
    }

    /**
     * Any other state, an expired proof or a tampered one blocks.
     *
     * @return void
     */
    public function test_lo_que_bloquea(): void {
        foreach (['otro_campus', 'mismo_sitio_otra_direccion', 'revocada', 'suspendida', 'sin_clave'] as $estado) {
            $this->guardar($this->datos(['estado' => $estado, 'bloquear' => true]));
            $this->assertFalse(licencia::desbloqueado(), $estado);
        }

        $this->guardar($this->datos(['valido_hasta' => time() - 1]));
        $this->assertSame('caducado', licencia::estado()->motivo);

        [$texto, $firma] = $this->firmar($this->datos());
        set_config('licencia_datos', str_replace('valida', 'valida ', $texto), licencia::COMPONENTE);
        set_config('licencia_firma', $firma, licencia::COMPONENTE);
        licencia::olvidar();
        $this->assertSame('firma', licencia::estado()->motivo);
    }

    /**
     * A copy of the database on another address does not inherit the licence.
     *
     * @return void
     */
    public function test_copia_en_otra_direccion_bloquea(): void {
        global $CFG;
        $this->guardar($this->datos());
        $this->assertTrue(licencia::desbloqueado());

        $CFG->wwwroot = 'https://copia.example.com';
        licencia::olvidar();
        $this->assertFalse(licencia::desbloqueado());
        $this->assertSame('otro_sitio', licencia::estado()->motivo);
    }

    /**
     * A correct answer is stored and unlocks the plugin.
     *
     * @return void
     */
    public function test_activar_guarda_una_respuesta_correcta(): void {
        [$texto, $firma] = $this->firmar($this->datos());
        \curl::mock_response(json_encode(['datos' => $texto, 'firma' => $firma]));

        $resultado = licencia::llamar('activar', 'CLAVE-PRUEBA', 'nonce-de-prueba');

        $this->assertTrue($resultado->ok);
        $this->assertSame('CLAVE-PRUEBA', get_config(licencia::COMPONENTE, 'licencia_clave'));
        $this->assertTrue(licencia::desbloqueado());
    }

    /**
     * Answers that must never be stored: another nonce, no signature, or a server error.
     *
     * @return void
     */
    public function test_respuestas_que_no_se_guardan(): void {
        $casos = [
            'otro nonce' => $this->firmar($this->datos(['nonce' => 'otro'])),
            'sin firma' => [json_encode($this->datos()), ''],
            'error del servidor' => $this->firmar($this->datos(['estado' => 'error_servidor'])),
            'otro componente' => $this->firmar($this->datos(['componente' => 'block_otro'])),
        ];
        foreach ($casos as $caso => [$texto, $firma]) {
            \curl::mock_response(json_encode(['datos' => $texto, 'firma' => $firma]));
            $resultado = licencia::llamar('activar', 'CLAVE-PRUEBA', 'nonce-de-prueba');
            $this->assertFalse($resultado->ok, $caso);
            $this->assertFalse(get_config(licencia::COMPONENTE, 'licencia_datos'), $caso);
            $this->assertNotEmpty(get_config(licencia::COMPONENTE, 'licencia_error'), $caso);
        }
        $this->assertFalse(licencia::desbloqueado());
    }
}
