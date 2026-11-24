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
$string['coursehours'] = 'Course hours';
$string['coursehours_help'] = 'Length of the course in hours. Supervisor Flow uses it when the dedication of the tutors is a percentage of the course hours.';
$string['error:demoexists'] = 'The demo data is already on this site. Remove it first with the --purge option.';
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
$string['privacy:metadata:index'] = 'Weekly snapshot of the quality index of each tutor, with the score of each dimension and the weights used.';
$string['privacy:metadata:index:courseid'] = 'The course, or 0 for all the courses of the tutor.';
$string['privacy:metadata:index:score'] = 'The index, from 0 to 100.';
$string['privacy:metadata:index:userid'] = 'The tutor.';
$string['privacy:metadata:index:weekstart'] = 'The week.';
$string['privacy:metadata:licencias_formaflow'] = 'To manage the licence and the updates, once a week the plugin sends licencias.formaflow.es the address of this site and the Moodle and plugin versions. No data about students or users is sent.';
$string['privacy:metadata:licencias_formaflow:clave'] = 'The licence key of this site.';
$string['privacy:metadata:licencias_formaflow:moodle_release'] = 'The Moodle version.';
$string['privacy:metadata:licencias_formaflow:plugin_version'] = 'The plugin version.';
$string['privacy:metadata:licencias_formaflow:siteidentifier'] = 'The internal identifier of this Moodle site.';
$string['privacy:metadata:licencias_formaflow:wwwroot'] = 'The address of this site.';
$string['privacy:metadata:minimum'] = 'Exceptions to the weekly minimum. When the scope is a tutor, the row belongs to that person.';
$string['privacy:metadata:minimum:instanceid'] = 'The tutor (or the category) the exception applies to.';
$string['privacy:metadata:minimum:mindays'] = 'Minimum days with a connection.';
$string['privacy:metadata:minimum:minseconds'] = 'Minimum seconds of connection.';
$string['privacy:metadata:pending'] = 'Things a learner did that a tutor has to answer or grade (forum posts, private messages, submissions and quiz attempts). Only ids and times are kept, never the text.';
$string['privacy:metadata:pending:closedby'] = 'The tutor who answered or graded.';
$string['privacy:metadata:pending:courseid'] = 'The course.';
$string['privacy:metadata:pending:learnerid'] = 'The learner who posted, wrote or submitted.';
$string['privacy:metadata:pending:seconds'] = 'Time the answer or grade took.';
$string['privacy:metadata:pending:timeclosed'] = 'When the tutor answered or graded.';
$string['privacy:metadata:pending:timeopened'] = 'When the learner posted, wrote or submitted.';
$string['privacy:metadata:pending:tutorid'] = 'The tutor who has to answer.';
$string['privacy:metadata:periodcourse'] = 'Result of each course in a closed control period of a tutor.';
$string['privacy:metadata:periodcourse:courseid'] = 'The course.';
$string['privacy:metadata:periodcourse:met'] = 'Whether the tutor met what the course asks.';
$string['privacy:metadata:periodcourse:seconds'] = 'Seconds of the tutor in the course.';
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
$string['region:AN'] = 'Andalusia';
$string['region:AR'] = 'Aragon';
$string['region:AS'] = 'Asturias';
$string['region:CB'] = 'Cantabria';
$string['region:CE'] = 'Ceuta';
$string['region:CL'] = 'Castile and León';
$string['region:CM'] = 'Castilla-La Mancha';
$string['region:CN'] = 'Canary Islands';
$string['region:CT'] = 'Catalonia';
$string['region:EX'] = 'Extremadura';
$string['region:GA'] = 'Galicia';
$string['region:IB'] = 'Balearic Islands';
$string['region:MC'] = 'Region of Murcia';
$string['region:MD'] = 'Community of Madrid';
$string['region:ML'] = 'Melilla';
$string['region:NC'] = 'Navarre';
$string['region:PV'] = 'Basque Country';
$string['region:RI'] = 'La Rioja';
$string['region:VC'] = 'Valencian Community';
$string['region:none'] = 'National holidays only';
$string['settings:amber'] = 'Amber from';
$string['settings:amber_desc'] = 'An index from this value up to the green threshold is shown in amber; below it, in red.';
$string['settings:calendar'] = 'Working calendar';
$string['settings:calendar_desc'] = 'Times to answer forums and messages are counted in business hours: only working days that are not holidays, and inside the working hours. Grading times are counted in calendar days.';
$string['settings:dedication'] = 'Weekly dedication';
$string['settings:dedication_wizard'] = 'What each tutor must reach is set in the <a href="{$a}">set-up wizard</a>: fixed hours, a percentage of the course hours, minutes per learner, the control period and the frequency of connection.';
$string['settings:dynamictarget'] = 'Engagement target per week and course';
$string['settings:dynamictarget_desc'] = 'Initiatives a tutor is expected to take each week in each course with learners: discussions they start in a forum and private messages they send on their own, not as a reply. 0 leaves engagement out of the index. FormaFlow recommends 1.';
$string['settings:gradingdays'] = 'Grading deadline (days)';
$string['settings:gradingdays_desc'] = 'Days a submission may wait for its grade before it counts as late.';
$string['settings:green'] = 'Green from';
$string['settings:green_desc'] = 'An index from this value up is shown in green.';
$string['settings:heartbeat'] = 'Heartbeat interval (seconds)';
$string['settings:heartbeat_desc'] = 'How often the tutor\'s browser reports that the platform is open and in use.';
$string['settings:inactivity'] = 'Inactivity cut-off (minutes)';
$string['settings:inactivity_desc'] = 'After this many minutes without activity the session is closed and stops counting.';
$string['settings:index'] = 'Quality index';
$string['settings:index_desc'] = 'Every tutor gets a score from 0 to 100 for all their courses and for each course, with a traffic light. It is the weighted mean of four dimensions: presence (hours and days against the minimum), answers (forum posts and messages answered on time), grading (submissions and essays graded on time) and engagement (their own initiatives against the weekly target). A dimension with nothing to judge gives its weight to the others. The index is a tool for a person to review the case; it never decides anything on its own.';
$string['settings:localholidays'] = 'Local holidays';
$string['settings:localholidays_desc'] = 'The two local holidays of the town and any other day the centre is closed, one per line: the date in the form 2026-05-15 and, if you wish, a name. For example: 2026-05-15 San Isidro.';
$string['settings:localholidays_error'] = 'This line is not a valid date: {$a}';
$string['settings:measure'] = 'How connection time is measured';
$string['settings:measure_desc'] = 'The heartbeat counts only while the tab is open and in use. The Moodle log is less precise and is meant for sites that do not want the heartbeat.';
$string['settings:measure_heartbeat'] = 'Heartbeat in the browser (recommended)';
$string['settings:measure_log'] = 'Moodle log';
$string['settings:measurement'] = 'How time is measured';
$string['settings:nudgehours'] = 'Reminder to the tutor (business hours)';
$string['settings:nudgehours_desc'] = 'After this many business hours without an answer the tutor gets a reminder.';
$string['settings:ownactivity'] = '"My activity" page';
$string['settings:ownactivity_desc'] = 'Each tutor can see their own figures and what they have pending. Informing the tutors of what is measured is a legal duty; this page helps with it.';
$string['settings:region'] = 'Autonomous community';
$string['settings:region_desc'] = 'National holidays always count. Choose the community of the centre to add its own holidays, from the official tables the BOE publishes every year (2026 and 2027 are included). For a later year without a table yet, only the national holidays that fall on the same day every year are used until the plugin is updated. The holidays of each Canary island and of Aran go in the local holidays.';
$string['settings:response'] = 'Response and grading';
$string['settings:response_desc'] = 'Deadlines counted in business hours, with the site calendar and holidays.';
$string['settings:responsehours'] = 'Response deadline (business hours)';
$string['settings:responsehours_desc'] = 'Business hours a learner\'s question may wait for the tutor\'s first answer. 48 is the maximum set by Orden TMS/369/2019 for the learner support service.';
$string['settings:retentionyears'] = 'Keep the data (years)';
$string['settings:retentionyears_desc'] = 'Connection times, pending items, closed weeks and the weekly index older than this are deleted. 0 keeps everything.';
$string['settings:transparency'] = 'Transparency';
$string['settings:tutorroles'] = 'Tutoring roles';
$string['settings:tutorroles_desc'] = 'Someone is a tutor in the courses where they hold one of these roles. What they do as a learner in other courses never counts.';
$string['settings:tutors'] = 'Who is a tutor';
$string['settings:weight_desc'] = 'Weight of this dimension in the index. The weights do not need to add up to 100: each one counts in proportion to the sum. 0 leaves the dimension out.';
$string['settings:weight_dynamic'] = 'Weight of engagement';
$string['settings:weight_grading'] = 'Weight of grading';
$string['settings:weight_presence'] = 'Weight of presence';
$string['settings:weight_response'] = 'Weight of answers';
$string['settings:workdays'] = 'Working days';
$string['settings:workdays_desc'] = 'Days of the week on which the clock of answers runs.';
$string['settings:workfrom'] = 'Working hours from';
$string['settings:workfrom_desc'] = 'From 00:00 to 24:00 the whole working day counts.';
$string['settings:workto'] = 'Working hours until';
$string['settings:workto_desc'] = 'If it is not later than the start, the whole day counts.';
$string['tarea:comprobar_licencia'] = 'Check the FormaFlow licence';
$string['task:closeweeks'] = 'Close the finished weeks and save the weekly quality index';
$string['task:maintenance'] = 'Close idle sessions and read the Moodle log';
$string['wizard:countplatform'] = 'Count time on platform pages';
$string['wizard:countplatform_help'] = 'Messages, the dashboard and other pages outside the courses. If not, only the time inside the courses each tutor teaches counts.';
$string['wizard:error_norule'] = 'Choose at least one rule.';
$string['wizard:error_range'] = 'Between 0 and {$a}.';
$string['wizard:example_fixed'] = 'Every tutor: {$a} hours a week, on top of what their courses ask.';
$string['wizard:example_percent'] = '{$a->pct} % of the course hours: a 300-hour course over 10 weeks asks {$a->largo} hours a week; a 30-hour course over 2 weeks asks {$a->corto}.';
$string['wizard:example_perlearner'] = '{$a->min} minutes per learner and week: a tutor with 10 learners needs {$a->diez} hours a week; with 30 learners, {$a->treinta}.';
$string['wizard:fix'] = 'Fill in the hours';
$string['wizard:intro'] = 'Answer these questions to decide what each tutor must reach. You can change the answers at any time; periods already closed keep the rules they were closed with.';
$string['wizard:learnerminutes'] = 'Minutes per learner and week';
$string['wizard:maxgapdays'] = 'Maximum working days in a row without entering a course with learners';
$string['wizard:mindays'] = 'Minimum days with a connection per week';
$string['wizard:minhours'] = 'Hours per week';
$string['wizard:nolimit'] = 'No limit';
$string['wizard:now'] = 'With the saved rules:';
$string['wizard:percent'] = 'Percentage of the course hours';
$string['wizard:period'] = 'Period';
$string['wizard:period_month'] = 'Calendar month';
$string['wizard:period_week'] = 'Week, Monday to Sunday';
$string['wizard:preset_certificados'] = 'Certificados de profesionalidad';
$string['wizard:preset_certificados_desc'] = 'Royal Decree 34/2008, article 13, set a minimum dedication of the tutor of 10 hours a week for every 20 learners in e-learning. That decree was repealed by Royal Decree 659/2023, but the same criterion remains in regional rules and calls (for example Extremadura, Decree 184/2025), so 30 minutes per learner and week are recommended. Check the call of your region.';
$string['wizard:preset_fundae'] = 'E-learning subsidised by FUNDAE';
$string['wizard:preset_fundae_desc'] = 'FUNDAE sets no minimum connection time for tutors; it checks that the tutor is the one notified, that there is interaction with the learners between the dates of the group and the limit of 80 learners per tutor. FormaFlow recommends a connection on at least 2 days a week and 25 % of the course hours.';
$string['wizard:preset_loaded'] = 'Template "{$a}" loaded below. Review it and press Save; nothing changes until then.';
$string['wizard:preset_privada'] = 'Private training';
$string['wizard:preset_privada_desc'] = 'No rule applies to private training. FormaFlow recommends a connection on at least 1 day a week and 2 hours a week.';
$string['wizard:presets'] = 'Start from a template';
$string['wizard:presets_help'] = 'A template fills in the answers with a starting point that you can adjust.';
$string['wizard:q1'] = '1. How is the dedication of each tutor measured?';
$string['wizard:q1_help'] = 'Choose one or several: they add up.';
$string['wizard:q2'] = '2. Course hours';
$string['wizard:q2_help'] = 'For the percentage rule, each course needs its hours. They are filled in the course settings, in the Supervisor Flow section, like the start date. Courses created before the plugin have them empty: they are listed above until someone fills them in.';
$string['wizard:q3'] = '3. Control period';
$string['wizard:q4'] = '4. Frequency of connection';
$string['wizard:q5'] = '5. Time outside the courses';
$string['wizard:q6'] = '6. Exceptions';
$string['wizard:q6_help'] = 'A category or a single tutor (for example, part-time) can have its own weekly hours and days. They are set in the tutor\'s record or in the category view.';
$string['wizard:reason'] = 'Why it cannot be evaluated';
$string['wizard:reason_noenddate'] = 'The course has no end date';
$string['wizard:reason_nohours'] = 'The course hours are empty';
$string['wizard:rule_fixed'] = 'Fixed hours per week for every tutor';
$string['wizard:rule_percent'] = 'A percentage of the hours of each course';
$string['wizard:rule_perlearner'] = 'Minutes per learner and week';
$string['wizard:save'] = 'Save';
$string['wizard:saved'] = 'Rules saved.';
$string['wizard:title'] = 'Dedication of the tutors';
$string['wizard:withouthours'] = '{$a} running courses cannot be evaluated by percentage. Until they are fixed, the other rules still apply to them.';
