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
 * Tests for the exceptions to the weekly minimum managed from their page: a category and a tutor
 * get their own hours and days, they are listed with their names, and they can be removed.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\local\hours
 */
#[CoversClass(hours::class)]
final class minimum_test extends advanced_testcase {
    /**
     * Create, list, apply and delete exceptions.
     *
     * @return void
     */
    public function test_exceptions(): void {
        $this->resetAfterTest();
        foreach (requirement::DEFAULTS as $clave => $valor) {
            set_config($clave, $valor, 'local_flowsupervisor');
        }
        $gen = $this->getDataGenerator();
        $cat = $gen->create_category(['name' => 'Teleformación FUNDAE']);
        $curso = $gen->create_course(['category' => $cat->id, 'startdate' => time() - DAYSECS]);
        $tutor = $gen->create_user(['firstname' => 'Isabel', 'lastname' => 'Sanz']);
        $otro = $gen->create_user(['firstname' => 'Marcos', 'lastname' => 'Ibáñez']);
        $gen->enrol_user($tutor->id, $curso->id, 'editingteacher');
        $gen->enrol_user($otro->id, $curso->id, 'editingteacher');

        hours::set_minimum('category', (int)$cat->id, 8, 4);
        hours::set_minimum('user', (int)$tutor->id, 2.5, 2);

        $lista = hours::list_minimums();
        $this->assertCount(2, $lista);
        $nombres = array_map(fn($f) => $f->name, $lista);
        $this->assertContains('Teleformación FUNDAE', $nombres);
        $this->assertContains('Isabel Sanz', $nombres);

        $this->assertSame('user', hours::minimum_for((int)$tutor->id, time())->source);
        $this->assertSame(9000, hours::minimum_for((int)$tutor->id, time())->minseconds);
        $this->assertSame('category', hours::minimum_for((int)$otro->id, time())->source);
        $this->assertSame(4, hours::minimum_for((int)$otro->id, time())->mindays);

        hours::delete_minimum('user', (int)$tutor->id);
        $this->assertCount(1, hours::list_minimums());
        $this->assertSame('category', hours::minimum_for((int)$tutor->id, time())->source);
        hours::delete_minimum('category', (int)$cat->id);
        $this->assertSame('site', hours::minimum_for((int)$tutor->id, time())->source);
        $this->assertSame([], hours::list_minimums());
    }
}
