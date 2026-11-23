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
 * English strings of Supervisor Flow.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['cachedef_tutorcourses'] = 'Running courses each user tutors';
$string['flowsupervisor:configure'] = 'Configure Supervisor Flow';
$string['flowsupervisor:exportdossier'] = 'Export the tutoring dossier of a group';
$string['flowsupervisor:receivealerts'] = 'Receive tutoring alerts and the weekly summary';
$string['flowsupervisor:viewall'] = 'View the activity of every tutor';
$string['flowsupervisor:viewcategory'] = 'View the activity of the tutors of a category';
$string['flowsupervisor:viewcourse'] = 'View the tutoring of a course';
$string['flowsupervisor:viewown'] = 'View my own tutoring activity';
$string['licencia:activa'] = 'Active licence: the plugin works on this site.';
$string['licencia:activar'] = 'Activate';
$string['licencia:ajustes'] = 'This licence is valid for a single virtual campus and its test environment. It includes updates, technical support and FormaFlow\'s guidance on that platform. Using the plugin on another virtual campus requires its own licence: hola@formaflow.es. <a href="{$a}">Activate or check the licence</a>.';
$string['licencia:bloqueado'] = 'This plugin has no active licence on this site. Tell the administrator.';
$string['licencia:campus'] = 'Licensed site';
$string['licencia:clave'] = 'Licence key';
$string['licencia:comprobada'] = 'Last check';
$string['licencia:comprobar'] = 'Check now';
$string['licencia:empresa'] = 'Company';
$string['licencia:error'] = 'Last error';
$string['licencia:error_conexion'] = 'Could not reach the licence server ({$a}). Nothing has been changed.';
$string['licencia:error_firma'] = 'The licence server answer is not signed, or the signature does not match. Nothing has been changed.';
$string['licencia:error_respuesta'] = 'The licence server answer does not belong to this site or to this request. Nothing has been changed.';
$string['licencia:error_servidor'] = 'The licence server could not process the request ({$a}). Nothing has been changed.';
$string['licencia:estado'] = 'Status';
$string['licencia:inactiva'] = 'No active licence: the plugin is blocked on this site. Enter the key and press Activate.';
$string['licencia:nunca'] = 'Never';
$string['licencia:pruebas'] = 'Test environment';
$string['licencia:sin_datos'] = 'No licence data yet.';
$string['licencia:texto'] = 'This licence is valid for a single virtual campus and its test environment. It includes updates, technical support and FormaFlow\'s guidance on that platform. Using the plugin on another virtual campus requires its own licence: hola@formaflow.es.';
$string['licencia:titulo'] = 'FormaFlow licence';
$string['licencia:valido_hasta'] = 'Valid until';
$string['pluginname'] = 'Supervisor Flow';
$string['privacy:metadata:day'] = 'Connection time of each tutor per course and day.';
$string['privacy:metadata:day:courseid'] = 'The course (0 for platform pages).';
$string['privacy:metadata:day:seconds'] = 'Seconds of connection.';
$string['privacy:metadata:day:userid'] = 'The tutor.';
$string['privacy:metadata:flag'] = 'Signs that a tutor account may be used by several people.';
$string['privacy:metadata:flag:ip1'] = 'The address of the session that was open.';
$string['privacy:metadata:flag:ip2'] = 'The new address.';
$string['privacy:metadata:flag:userid'] = 'The tutor.';
$string['privacy:metadata:licencias_formaflow'] = 'To manage the licence and the updates, once a week the plugin sends licencias.formaflow.es the address of this site and the Moodle and plugin versions. No data about students or users is sent.';
$string['privacy:metadata:licencias_formaflow:clave'] = 'The licence key of this site.';
$string['privacy:metadata:licencias_formaflow:moodle_release'] = 'The Moodle version.';
$string['privacy:metadata:licencias_formaflow:plugin_version'] = 'The plugin version.';
$string['privacy:metadata:licencias_formaflow:siteidentifier'] = 'The internal identifier of this Moodle site.';
$string['privacy:metadata:licencias_formaflow:wwwroot'] = 'The address of this site.';
$string['privacy:metadata:session'] = 'Connection sessions of tutors.';
$string['privacy:metadata:session:ip'] = 'The address the tutor connected from.';
$string['privacy:metadata:session:seconds'] = 'Seconds counted in the session.';
$string['privacy:metadata:session:timeend'] = 'Time of the last sign of use.';
$string['privacy:metadata:session:timestart'] = 'Start of the session.';
$string['privacy:metadata:session:userid'] = 'The tutor.';
$string['privacy:metadata:week'] = 'Closed weeks of each tutor against the weekly minimum.';
$string['privacy:metadata:week:met'] = 'Whether the minimum was met.';
$string['privacy:metadata:week:seconds'] = 'Seconds of connection in the week.';
$string['privacy:metadata:week:userid'] = 'The tutor.';
$string['settings:dedication'] = 'Weekly dedication';
$string['settings:dedication_desc'] = 'The minimum every tutor must reach each week, from Monday to Sunday. It can be changed for a category or for a single tutor.';
$string['settings:gradingdays'] = 'Grading deadline (days)';
$string['settings:gradingdays_desc'] = 'Days a submission may wait for its grade before it counts as late.';
$string['settings:heartbeat'] = 'Heartbeat interval (seconds)';
$string['settings:heartbeat_desc'] = 'How often the tutor\'s browser reports that the platform is open and in use.';
$string['settings:inactivity'] = 'Inactivity cut-off (minutes)';
$string['settings:inactivity_desc'] = 'After this many minutes without activity the session is closed and stops counting.';
$string['settings:measure'] = 'How connection time is measured';
$string['settings:measure_desc'] = 'The heartbeat counts only while the tab is open and in use. The Moodle log is less precise and is meant for sites that do not want the heartbeat.';
$string['settings:measure_heartbeat'] = 'Heartbeat in the browser (recommended)';
$string['settings:measure_log'] = 'Moodle log';
$string['settings:mindays'] = 'Minimum days with a connection';
$string['settings:mindays_desc'] = 'Different days of the week with at least one session.';
$string['settings:minhours'] = 'Minimum hours per week';
$string['settings:minhours_desc'] = 'Hours of connection a tutor must reach each week.';
$string['settings:nudgehours'] = 'Reminder to the tutor (business hours)';
$string['settings:nudgehours_desc'] = 'After this many business hours without an answer the tutor gets a reminder.';
$string['settings:ownactivity'] = '"My activity" page';
$string['settings:ownactivity_desc'] = 'Each tutor can see their own figures and what they have pending. Informing the tutors of what is measured is a legal duty; this page helps with it.';
$string['settings:response'] = 'Response and grading';
$string['settings:response_desc'] = 'Deadlines counted in business hours, with the site calendar and holidays.';
$string['settings:responsehours'] = 'Response deadline (business hours)';
$string['settings:responsehours_desc'] = 'Business hours a learner\'s question may wait for the tutor\'s first answer. 48 is the maximum set by Orden TMS/369/2019 for the learner support service.';
$string['settings:transparency'] = 'Transparency';
$string['settings:tutorroles'] = 'Tutoring roles';
$string['settings:tutorroles_desc'] = 'Someone is a tutor in the courses where they hold one of these roles. What they do as a learner in other courses never counts.';
$string['settings:tutors'] = 'Who is a tutor';
$string['tarea:comprobar_licencia'] = 'Check the FormaFlow licence';
$string['task:closeweeks'] = 'Close the finished weeks against the weekly minimum';
$string['task:maintenance'] = 'Close idle sessions and read the Moodle log';
