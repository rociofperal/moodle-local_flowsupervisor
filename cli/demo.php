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
 * Creates or removes the demo data of Supervisor Flow.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognized] = cli_get_params(
    ['create' => false, 'purge' => false, 'help' => false],
    ['h' => 'help']
);

if ($unrecognized) {
    cli_error(get_string('cliunknowoption', 'admin', implode("\n  ", $unrecognized)));
}

$help = "Demo data of Supervisor Flow: a category with four running courses, five tutors with different
profiles, about 150 learners and twelve weeks of connection time, pending items and weekly index.
Everything it creates carries the prefix 'sfdemo' (usernames and id numbers). Never run it on a
production site.

Options:
--create      Create the demo data (refused if a demo already exists).
--purge       Remove everything the demo created.
-h, --help    Print this help.

Examples:
\$ sudo -u www-data /usr/bin/php local/flowsupervisor/cli/demo.php --create
\$ sudo -u www-data /usr/bin/php local/flowsupervisor/cli/demo.php --purge
";

if ($options['help'] || (!$options['create'] && !$options['purge']) || ($options['create'] && $options['purge'])) {
    cli_writeln($help);
    exit(0);
}

\core\session\manager::set_user(get_admin());

if ($options['purge']) {
    $r = \local_flowsupervisor\local\demo::purge();
    cli_writeln("Demo removed: {$r->courses} courses, {$r->users} users, {$r->categories} categories.");
    exit(0);
}

if (\local_flowsupervisor\local\demo::exists()) {
    cli_error('A demo already exists on this site. Remove it first with --purge.');
}
$r = \local_flowsupervisor\local\demo::create(time());
cli_writeln("Demo created in category {$r->categoryid}, with {$r->learners} learners.");
foreach ($r->courses as $clave => $id) {
    cli_writeln("  Course {$clave}: {$id}");
}
foreach ($r->tutors as $perfil => $id) {
    $usuario = $DB->get_field('user', 'username', ['id' => $id]);
    cli_writeln("  Tutor {$perfil}: {$usuario} ({$id})");
}
