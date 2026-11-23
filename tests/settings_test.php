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

namespace local_flowsupervisor;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * The defaults decided in the specification (decisions D2 to D6) and the capabilities of section 6.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
#[CoversNothing]
final class settings_test extends advanced_testcase {
    /**
     * The settings tree applies its defaults on install: these are the decided values.
     *
     * @return void
     */
    public function test_defaults_after_install(): void {
        $this->resetAfterTest();
        $esperado = [
            'minhours' => '5',
            'mindays' => '3',
            'measure' => 'heartbeat',
            'heartbeat' => '60',
            'inactivity' => '15',
            'responsehours' => '48',
            'nudgehours' => '24',
            'gradingdays' => '7',
            'ownactivity' => '1',
        ];
        foreach ($esperado as $clave => $valor) {
            $this->assertSame($valor, (string)get_config('local_flowsupervisor', $clave), $clave);
        }
        $roles = explode(',', (string)get_config('local_flowsupervisor', 'tutorroles'));
        global $DB;
        $esperados = $DB->get_fieldset_select('role', 'id', "archetype IN ('editingteacher', 'teacher')");
        sort($roles);
        sort($esperados);
        $this->assertEquals($esperados, $roles);
    }

    /**
     * The seven capabilities exist with the context level of the specification.
     *
     * @return void
     */
    public function test_capabilities(): void {
        $niveles = [
            'viewall' => CONTEXT_SYSTEM,
            'viewcategory' => CONTEXT_COURSECAT,
            'viewcourse' => CONTEXT_COURSE,
            'viewown' => CONTEXT_SYSTEM,
            'exportdossier' => CONTEXT_COURSE,
            'receivealerts' => CONTEXT_COURSECAT,
            'configure' => CONTEXT_SYSTEM,
        ];
        foreach ($niveles as $nombre => $nivel) {
            $cap = get_capability_info('local/flowsupervisor:' . $nombre);
            $this->assertNotEmpty($cap, $nombre);
            $this->assertEquals($nivel, $cap->contextlevel, $nombre);
        }
    }

    /**
     * The manager archetype can see everything; an ordinary user only their own activity.
     *
     * @return void
     */
    public function test_archetype_defaults(): void {
        global $DB;
        $this->resetAfterTest();
        $sistema = \context_system::instance();
        $usuario = $this->getDataGenerator()->create_user();
        $gestor = $this->getDataGenerator()->create_user();
        $rolgestor = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($rolgestor, $gestor->id, $sistema->id);

        $this->assertTrue(has_capability('local/flowsupervisor:viewall', $sistema, $gestor));
        $this->assertFalse(has_capability('local/flowsupervisor:viewall', $sistema, $usuario));
        $this->assertTrue(has_capability('local/flowsupervisor:viewown', $sistema, $usuario));
        $this->assertFalse(has_capability('local/flowsupervisor:configure', $sistema, $gestor));
    }
}
