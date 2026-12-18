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
 * Information for the workers' representatives (article 64.4.d of the Spanish Workers' Statute).
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

require_login(null, false);
if (!\local_flowsupervisor\output\workers_info::can_view((int)$USER->id)) {
    throw new require_login_exception('workers:title');
}
$contexto = context_system::instance();
$PAGE->set_context($contexto);
$PAGE->set_url(new moodle_url('/local/flowsupervisor/workers.php'));
$PAGE->set_pagelayout('report');
$titulo = get_string('workers:title', 'local_flowsupervisor');
$PAGE->set_title($titulo);
$PAGE->set_heading($titulo);
$PAGE->navbar->add($titulo);

echo $OUTPUT->header();
$output = $PAGE->get_renderer('core');
echo $output->render_from_template(
    'local_flowsupervisor/workers',
    (new \local_flowsupervisor\output\workers_info())->export_for_template($output)
);
echo $OUTPUT->footer();
