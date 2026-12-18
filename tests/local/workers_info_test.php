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

namespace local_flowsupervisor\local;

use advanced_testcase;
use local_flowsupervisor\output\workers_info;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the page "Information for the workers' representatives": what the plugin measures, with
 * which rules of this site and what for (article 64.4.d of the Spanish Workers' Statute).
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_flowsupervisor\output\workers_info
 */
#[CoversClass(workers_info::class)]
final class workers_info_test extends advanced_testcase {
    /**
     * The page as HTML.
     *
     * @return string
     */
    private function html(): string {
        global $PAGE;
        $PAGE->set_url('/local/flowsupervisor/workers.php');
        $output = $PAGE->get_renderer('core');
        return $output->render_from_template('local_flowsupervisor/workers', (new workers_info())->export_for_template($output));
    }

    /**
     * The rules shown are the ones this site has set, not the defaults.
     *
     * @return void
     */
    public function test_rules_of_the_site(): void {
        $this->resetAfterTest();
        set_config('responsehours', 24, 'local_flowsupervisor');
        set_config('gradingdays', 9, 'local_flowsupervisor');
        set_config('weight_response', 50, 'local_flowsupervisor');
        set_config('inactivity', 20, 'local_flowsupervisor');
        set_config('retentionyears', 3, 'local_flowsupervisor');
        $this->setAdminUser();
        $html = $this->html();
        $this->assertStringContainsString('24', $html);
        $this->assertStringContainsString('9', $html);
        $this->assertStringContainsString('50', $html);
        $this->assertStringContainsString('20', $html);
        foreach (index::DIMENSIONS as $d) {
            $this->assertStringContainsString(get_string('dimension:' . $d, 'local_flowsupervisor'), $html);
        }
    }

    /**
     * It cites the article that gives the right, the source of the ratio of 80 and says what the
     * plugin does not do: no content of messages, no AI in the index, no decision on its own.
     *
     * @return void
     */
    public function test_sources_and_limits(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $html = $this->html();
        $this->assertStringContainsString('64.4.d', $html);
        $this->assertStringContainsString('694/2017', $html);
        $this->assertStringNotContainsString('TMS/369', $html);
        $this->assertStringContainsString(get_string('workers:noai', 'local_flowsupervisor'), $html);
        $this->assertStringContainsString(get_string('workers:nocontent', 'local_flowsupervisor'), $html);
        $this->assertStringContainsString(get_string('workers:nodecision', 'local_flowsupervisor'), $html);
    }

    /**
     * Who sees the figures: the roles that hold the capabilities on this site.
     *
     * @return void
     */
    public function test_who_sees(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $rol = $DB->get_record('role', ['shortname' => 'manager']);
        $this->assertStringContainsString(role_get_name($rol), $this->html());
    }

    /**
     * With the AI drafts on, the page says what they are and that they never score the tutor.
     *
     * @return void
     */
    public function test_ai_drafts_explained(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertStringNotContainsString(get_string('workers:aidrafts', 'local_flowsupervisor'), $this->html());
        set_config('aidrafts', ai_drafts::ALL, 'local_flowsupervisor');
        $this->assertStringContainsString(get_string('workers:aidrafts', 'local_flowsupervisor'), $this->html());
    }

    /**
     * Any user of the site may read it; a guest may not.
     *
     * @return void
     */
    public function test_who_may_read(): void {
        $this->resetAfterTest();
        $u = $this->getDataGenerator()->create_user();
        $this->assertTrue(workers_info::can_view((int)$u->id));
        $this->assertFalse(workers_info::can_view((int)guest_user()->id));
        $this->assertFalse(workers_info::can_view(0));
    }

    /**
     * The ratio of 80 learners per tutor cites Royal Decree 694/2017, article 4.2.
     *
     * @return void
     */
    public function test_ratio_source(): void {
        $this->assertSame(80, tutor_map::RATIO);
        $this->assertStringContainsString('694/2017', tutor_map::RATIO_SOURCE);
        $this->assertStringContainsString('4.2', tutor_map::RATIO_SOURCE);
    }
}
