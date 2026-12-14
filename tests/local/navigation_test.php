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
 * Tests for the entry "Tutor supervision" in the primary navigation: who sees it (whoever may see
 * the tutors of the site or of some category), who does not (a tutor, anyone else), the setting
 * that hides it, the licence, and who may open the tutoring view of a course from the record.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\local\navigation
 */
#[CoversClass(navigation::class)]
final class navigation_test extends advanced_testcase {
    /** @var \stdClass */
    private $cat;

    /** @var \stdClass */
    private $otra;

    /** @var \stdClass */
    private $curso;

    /** @var \stdClass */
    private $fuera;

    /** @var \stdClass Manager of the site. */
    private $gestor;

    /** @var \stdClass Coordinator of one category. */
    private $coord;

    /** @var \stdClass Tutor of a course. */
    private $tutor;

    /** @var \OpenSSLAsymmetricKey|resource */
    private static $privada;

    /**
     * One key pair for the whole class, to sign a licence as the server does.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        self::$privada = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    }

    /**
     * Two categories, a course in each, a manager, a coordinator of the first category and a tutor;
     * a valid licence for this site.
     *
     * @return void
     */
    protected function setUp(): void {
        global $CFG, $DB;
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->cat = $gen->create_category();
        $this->otra = $gen->create_category();
        $this->curso = $gen->create_course(['category' => $this->cat->id]);
        $this->fuera = $gen->create_course(['category' => $this->otra->id]);
        $this->gestor = $gen->create_user();
        $this->coord = $gen->create_user();
        $this->tutor = $gen->create_user();
        $manager = (int)$DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($manager, $this->gestor->id, \context_system::instance()->id);
        $rol = $gen->create_role(['shortname' => 'sfcoord']);
        assign_capability('local/flowsupervisor:viewcategory', CAP_ALLOW, $rol, \context_system::instance()->id);
        role_assign($rol, $this->coord->id, \context_coursecat::instance($this->cat->id)->id);
        $gen->enrol_user($this->tutor->id, $this->curso->id, 'editingteacher');

        licencia::$clavepublicapruebas = openssl_pkey_get_details(self::$privada)['key'];
        $texto = json_encode([
            'v' => 1, 'accion' => 'activar', 'componente' => licencia::COMPONENTE, 'clave' => 'CLAVE-PRUEBA',
            'nonce' => 'n', 'sitio' => licencia::normalizar($CFG->wwwroot), 'siteidentifier' => $CFG->siteidentifier,
            'emitido' => time(), 'valido_hasta' => time() + 37 * DAYSECS, 'estado' => 'valida', 'bloquear' => false,
            'mensaje' => '', 'plugin' => licencia::PRODUCTO,
        ]);
        openssl_sign($texto, $firma, self::$privada, OPENSSL_ALGO_SHA256);
        set_config('licencia_datos', $texto, licencia::COMPONENTE);
        set_config('licencia_firma', base64_encode($firma), licencia::COMPONENTE);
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
     * The manager and the coordinator see the entry; the tutor and a plain user do not.
     *
     * @return void
     */
    public function test_who_sees_it(): void {
        $this->assertTrue(navigation::show_entry((int)$this->gestor->id));
        $this->assertTrue(navigation::show_entry((int)$this->coord->id));
        $this->assertTrue(navigation::show_entry((int)get_admin()->id));
        $this->assertFalse(navigation::show_entry((int)$this->tutor->id));
        $this->assertFalse(navigation::show_entry((int)$this->getDataGenerator()->create_user()->id));
        $this->assertFalse(navigation::show_entry(0));
    }

    /**
     * The setting hides it for everyone.
     *
     * @return void
     */
    public function test_setting_hides_it(): void {
        set_config('primarynav', 0, 'local_flowsupervisor');
        $this->assertFalse(navigation::show_entry((int)$this->gestor->id));
        $this->assertFalse(navigation::show_entry((int)$this->coord->id));
        set_config('primarynav', 1, 'local_flowsupervisor');
        $this->assertTrue(navigation::show_entry((int)$this->gestor->id));
    }

    /**
     * Without a valid licence only the administrators see it (they need it to reach the licence page).
     *
     * @return void
     */
    public function test_licence(): void {
        unset_config('licencia_firma', licencia::COMPONENTE);
        licencia::olvidar();
        $this->assertFalse(navigation::show_entry((int)$this->gestor->id));
        $this->assertFalse(navigation::show_entry((int)$this->coord->id));
        $this->assertTrue(navigation::show_entry((int)get_admin()->id));
    }

    /**
     * The hook adds the node to the primary navigation, for the user who may see it, and only once.
     *
     * @return void
     */
    public function test_primary_navigation(): void {
        global $PAGE;
        $PAGE->set_url('/my/');
        $this->setUser($this->coord);
        $primaria = new \core\navigation\views\primary($PAGE);
        $primaria->initialise();
        $nodo = $primaria->find(navigation::NODEKEY, null);
        $this->assertNotEmpty($nodo);
        $this->assertStringContainsString('/local/flowsupervisor/index.php', $nodo->action()->out(false));

        $this->setUser($this->tutor);
        $PAGE = new \moodle_page();
        $PAGE->set_url('/my/');
        $primaria = new \core\navigation\views\primary($PAGE);
        $primaria->initialise();
        $this->assertEmpty($primaria->find(navigation::NODEKEY, null));
    }

    /**
     * The entry goes after "Site administration", not before it.
     *
     * @return void
     */
    public function test_primary_navigation_order(): void {
        global $PAGE;
        $this->setAdminUser();
        $PAGE->set_url('/my/');
        $primaria = new \core\navigation\views\primary($PAGE);
        $primaria->initialise();
        $claves = $primaria->get_children_key_list();
        $this->assertContains('siteadminnode', $claves);
        $this->assertContains(navigation::NODEKEY, $claves);
        $this->assertGreaterThan(
            array_search('siteadminnode', $claves),
            array_search(navigation::NODEKEY, $claves),
            implode(', ', $claves)
        );
    }

    /**
     * What tutors and coordinators see never says "Supervisor Flow": the menu entry, the course view,
     * the messages, the PDF footers and the report source. Only the plugin name keeps it, for the
     * list of plugins.
     *
     * @return void
     */
    public function test_visible_strings_without_product_name(): void {
        $claves = ['nav:title', 'course:title', 'coursehours_help', 'alert:tutor_subject', 'alert:coordination_subject',
            'alert:summary_subject', 'dossier:footer', 'report:footer', 'rb:source', 'wizard:q2_help'];
        foreach ($claves as $clave) {
            $this->assertStringNotContainsString('Flow', get_string($clave, 'local_flowsupervisor'), $clave);
        }
        $this->assertSame('Supervisor Flow', get_string('pluginname', 'local_flowsupervisor'));
    }

    /**
     * The section of the course settings with the course hours is called "Tutor supervision", and a
     * site that already has it as "Supervisor Flow" gets it renamed.
     *
     * @return void
     */
    public function test_course_settings_section_name(): void {
        global $DB;
        $campo = $DB->get_record('customfield_field', ['shortname' => course_hours::FIELD], '*', MUST_EXIST);
        $nombre = $DB->get_field('customfield_category', 'name', ['id' => $campo->categoryid]);
        $this->assertSame(get_string('nav:title', 'local_flowsupervisor'), $nombre);

        $DB->set_field('customfield_category', 'name', 'Supervisor Flow', ['id' => $campo->categoryid]);
        course_hours::rename_category();
        $nombre = $DB->get_field('customfield_category', 'name', ['id' => $campo->categoryid]);
        $this->assertSame(get_string('nav:title', 'local_flowsupervisor'), $nombre);

        // A name the centre chose itself is kept.
        $DB->set_field('customfield_category', 'name', 'Horas FUNDAE', ['id' => $campo->categoryid]);
        course_hours::rename_category();
        $this->assertSame('Horas FUNDAE', $DB->get_field('customfield_category', 'name', ['id' => $campo->categoryid]));
    }

    /**
     * The tutoring view of a course opens for the manager, for the coordinator of its category and for
     * whoever has the course capability; not for the coordinator of another category nor the tutor.
     *
     * @return void
     */
    public function test_course_view(): void {
        $this->assertTrue(navigation::can_view_course((int)$this->gestor->id, $this->curso));
        $this->assertTrue(navigation::can_view_course((int)$this->coord->id, $this->curso));
        $this->assertFalse(navigation::can_view_course((int)$this->coord->id, $this->fuera));
        $this->assertFalse(navigation::can_view_course((int)$this->tutor->id, $this->curso));
    }
}
