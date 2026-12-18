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

/**
 * Tutoring dossier of a course or of one of its groups, as a PDF.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

use local_flowsupervisor\local\dossier;
use local_flowsupervisor\local\license;

$courseid = required_param('courseid', PARAM_INT);
$groupid = optional_param('groupid', 0, PARAM_INT);
$curso = get_course($courseid);

require_login($curso);
$contexto = context_course::instance($courseid);
require_capability('local/flowsupervisor:exportdossier', $contexto);
if ($groupid && !groups_group_exists($groupid)) {
    throw new moodle_exception('invalidgroupid');
}
if ($groupid && (int)groups_get_group($groupid)->courseid !== $courseid) {
    throw new moodle_exception('invalidgroupid');
}
$PAGE->set_url(new moodle_url('/local/flowsupervisor/dossier.php', ['courseid' => $courseid, 'groupid' => $groupid]));
license::require_unlocked();

core_php_time_limit::raise(300);
raise_memory_limit(MEMORY_EXTRA);
$r = dossier::pdf($curso, $groupid, time());
send_file($r->content, $r->filename, 0, 0, true, true, 'application/pdf');
