# Supervisor Flow (local_flowsupervisor)

Supervisor Flow lets the administration or the coordination of a training centre follow the work
of its tutors on Moodle: weekly connection hours against a required minimum, response time to
learners in business hours, grading time, initiatives of the tutor, load of learners per tutor, a
quality index per tutor and per course, alerts to coordination and the tutoring dossier of a course
or group for the inspection of employment training.

> **Who it is for.** Spanish training providers that deliver e-learning on Moodle, in particular
> subsidised training and employment training. The interface is available in English and Spanish.

Status: 1.1.0, stable. See [CHANGELOG.md](CHANGELOG.md).

## Features

- **Connection hours of tutors.** A heartbeat every 60 seconds from the browser of tutors only,
  while the tab is visible and in use; 15 minutes without activity close the session. Sessions are
  split per course and per local day; sessions, days and weeks match to the second. A Moodle log
  mode is available for sites that do not want the heartbeat.
- **Weekly (or monthly) minimum** set in a wizard: fixed hours per tutor, a percentage of the hours
  of each course and minutes per learner, which add up; minimum days with a connection; maximum
  working days in a row without entering a course. Three starting templates (training programmed by
  companies, employment training with a minimum tutor dedication, private training). Each finished period is closed as met or
  not met and never changed.
- **Response and grading.** A learner's forum post, private message, assignment submission or
  quiz attempt with manually graded questions opens a pending item; the tutor's reply or grade
  closes it. Answers are due in business hours (48 by default, with the site's working days,
  hours, the national and regional holidays of the autonomous community and local holidays);
  grading in calendar days (7 by default). Only ids and times are stored, never the text.
- **Tutor map.** Tutors by the tutoring roles of the settings (course or inherited from the
  category), separate groups, active learners, load against the ratio of 80 learners per tutor
  (Real Decreto 694/2017, art. 4.2), courses with learners and no tutor, possibly shared accounts.
- **Quality index** from 0 to 100 per tutor and per course with a traffic light, the weighted
  mean of presence, answers, grading and engagement. A dimension with nothing to judge gives its
  weight to the others; the breakdown always adds up to the index. Weekly snapshots are immutable.
  The scoring is a FormaFlow design, not a legal rule, and the index never decides anything on its
  own (GDPR art. 22).
- **Screens.** Panel of tutors (site and category), record of a tutor, tutoring view of a course
  and *My activity* for each tutor. The panel shows the week chosen and, below, a general
  summary with the average of the last ten finished weeks.
- **Alerts** through Moodle messaging: reminders to tutors and grouped alerts plus a Monday summary
  to coordination, only on working days and inside the alert hours (right to digital disconnection,
  LOPDGDD art. 88). Every alert is recorded and never sent twice.
- **Reports.** Panel export to Excel and CSV, tutor record export to CSV, tutoring dossier PDF of a
  course or group with a SHA-256 fingerprint, report PDF for the tutor ("Lo que te falta por
  cumplir"), and the report builder source *Tutor activity*.
- **AI reply drafts** (off by default). In *My activity* the tutor can ask the AI subsystem of
  Moodle for a draft reply to a pending forum post, private message or submission, or for a short
  message to a learner who has not entered the course for some days. The tutor accepts the AI
  policy of the site first, edits the draft and sends it from their own account; nothing is sent
  alone. For a submission the draft is a message, never grading feedback: the work is not sent to
  the AI and the AI is told not to propose or mention grades. Only the first name of the learner
  goes to the AI. Each draft is recorded (who, course, learner, when it was sent, what it became,
  whether the tutor changed it) and logged. The quality index does not use AI and drafts do not
  change it.
- **Information for the workers' representatives** (`workers.php`): what is measured, with the
  values set on the site, the weights and thresholds of the index, what the plugin never does, who
  sees the figures, digital disconnection and retention (article 64.4.d of the Spanish Workers'
  Statute).

## Requirements

- Moodle 4.5 to 5.3 (`$plugin->supported = [405, 503]`).
- PHP 8.1 or later. Moodle 5.2 and 5.3 need PHP 8.3; Moodle 5.3 needs MariaDB 11.4 or
  PostgreSQL 17.
- Moodle cron running: it closes the periods, saves the weekly index, sends the alerts and checks
  the licence.
- For the AI drafts only: an AI provider enabled in *Site administration > General > AI* with the
  action *Generate text*.

## Installation

1. *Site administration > Plugins > Install plugins*, upload the ZIP.
2. Complete the upgrade in *Site administration > Notifications* and save the new settings.

By hand: copy the folder to `local/flowsupervisor` (Moodle 4.5 and 5.0) or
`public/local/flowsupervisor` (Moodle 5.1 and later) and visit *Notifications*.

The installation creates the plugin tables and the course custom fields *Course hours* and *AI reply
drafts* (category *Tutor supervision*): the first is used by the percentage rule, the second switches
the drafts on in a course when the setting asks for it.

## FormaFlow licence

The screens and the exports need an active FormaFlow licence on the site. The key starts with
`FF-SUP-` and is sent by FormaFlow. Activate it in *Site administration > Plugins > Local plugins >
FormaFlow licence* (`/local/flowsupervisor/license.php`, capability
`local/flowsupervisor:configure`, administrators only by default).

Without an active licence the screens and the exports are blocked, but the heartbeat and the event
observers keep recording, so that there are no gaps in the history.

A scheduled task checks the licence once a week against `licencias.formaflow.es`. It sends the
address of the site, the site identifier, the licence key and the Moodle and plugin versions; it
never sends data about learners or users.

## Setting up

1. *Site administration > Plugins > Local plugins > Supervisor Flow*: tutoring roles, measurement,
   deadlines, working calendar (autonomous community, working days and hours, local holidays),
   index weights and thresholds, alerts, *My activity*, retention and AI reply drafts.
2. *Site administration > Plugins > Local plugins > Dedication of the tutors* (`wizard.php`): what
   each tutor has to meet, with the three templates. Running courses that cannot be evaluated by
   percentage (no course hours or no end date) are listed with a link to fix them.
3. For coordination per category, create a role assignable in the category context with
   `viewcategory`, `viewcourse`, `exportdossier` and `receivealerts`, and assign it in each
   category.

## Where the screens are

| Screen | Path | Capability |
|---|---|---|
| Panel of tutors | *Site administration > Reports > Panel of tutors* (`index.php`) | `viewall` |
| Panel of a category | Category *More > Panel of tutors* (`index.php?category=`) | `viewcategory` |
| Record of a tutor | From the panel (`tutor.php?id=`) | `viewall` or `viewcategory` |
| Tutoring view of a course | Course *More > Tutoring (Supervisor Flow)* (`course.php?id=`) | `viewcourse` |
| Dossier PDF | Button on the course view (`dossier.php?courseid=&groupid=`) | `exportdossier` |
| My activity | Profile of the tutor (`my.php`) | `viewown` and the `ownactivity` setting |
| Information for the workers' representatives | Settings and *My activity* (`workers.php`) | Any logged-in user |

## Capabilities

| Capability | Context | Default | Purpose |
|---|---|---|---|
| `local/flowsupervisor:viewall` | System | Manager | Every tutor of the site, the panel exports and the report builder source |
| `local/flowsupervisor:viewcategory` | Category | Manager | The tutors of the courses of a category |
| `local/flowsupervisor:viewcourse` | Course | Manager | The tutoring view of a course |
| `local/flowsupervisor:viewown` | System | Authenticated user | *My activity*, only for people who tutor a running course |
| `local/flowsupervisor:exportdossier` | Course | Manager | The tutoring dossier PDF |
| `local/flowsupervisor:receivealerts` | Category | Manager | Alerts and the Monday summary for coordination |
| `local/flowsupervisor:configure` | System | Nobody (administrators) | The licence page |
| `local/flowsupervisor:aidraft` | Course | Editing and non-editing teacher | AI reply drafts in *My activity* |

## Settings

| Setting | Default | Notes |
|---|---|---|
| `tutorroles` | editingteacher, teacher | Roles that make a person a tutor in a course |
| `measure` | `heartbeat` | `heartbeat` or `log` |
| `heartbeat` | 60 | Seconds between beats |
| `inactivity` | 15 | Minutes without activity that close a session |
| `responsehours` | 48 | Business hours to answer a learner |
| `nudgehours` | 24 | Business hours before reminding the tutor |
| `gradingdays` | 7 | Calendar days to grade |
| `region` | empty | Autonomous community whose holidays are added to the national ones |
| `workdays` | Monday to Friday | Days on which the response clock runs |
| `workfrom`, `workto` | 0, 24 | Working hours; the whole day by default |
| `localholidays` | empty | One date per line, `YYYY-MM-DD` and an optional name |
| `weight_presence`, `weight_response`, `weight_grading`, `weight_dynamic` | 25, 35, 25, 15 | Weights of the index, used in proportion to their sum |
| `green`, `amber` | 80, 60 | Traffic light thresholds |
| `dynamictarget` | 1 | Initiatives expected per week and course with learners |
| `alertstutor`, `alertscoordination`, `weeklysummary` | on | Kinds of message |
| `alertfrom`, `alertto` | 9, 18 | Hours inside which alerts may be sent |
| `alertgapdays` | 5 | Working days without entering a course before alerting coordination |
| `ownactivity` | on | *My activity* page |
| `retentionyears` | 4 | Years of data kept; 0 keeps everything |
| `aidrafts` | off | AI reply drafts: off, only in the courses that switch them on, or in every course |
| `inactivedays` | 7 | Days without entering a course before a learner shows in the list of *My activity* |
| `aidisclose` | off | Adds a line at the end of the message saying it was drafted with the help of AI |

The dedication rules (hours, percentage, minutes per learner, period, minimum days, maximum gap,
platform time) are set in the wizard and stored as plugin config too.

National and regional holidays of 2026 and 2027 come from the BOE tables (BOE-A-2025-21667 and
BOE-A-2026-21254) in `classes/local/holiday_data.php`. For a year without a table only the fixed
national holidays and Good Friday are used; the table of the next year has to be added every
autumn in a new release.

## Scheduled tasks

| Task | When | What it does |
|---|---|---|
| `\local_flowsupervisor\task\maintenance` | Every 10 minutes | Closes inactive sessions, reads the Moodle log in log mode, applies the retention |
| `\local_flowsupervisor\task\close_weeks` | Daily at 00:30 | Closes finished periods and saves the weekly index snapshot |
| `\local_flowsupervisor\task\send_alerts` | Every 15 minutes | Sends reminders and alerts, only on working days inside the alert hours |
| `\local_flowsupervisor\task\check_license` | Weekly, random time | Checks the FormaFlow licence |

## Privacy

The plugin stores, for tutors: connection sessions with their IP address, time per course and day,
closed periods and per-course results, shared-account flags, the weekly index and their own minimum
exception; for learners: the pending items they opened (course, ids and times, never the text); for
everyone who receives a message: the alerts sent; for tutors and learners: the AI drafts (who asked
for them, for which learner, when they were sent and whether they were changed; only a SHA-256 of
the text). It implements the Moodle Privacy API for metadata,
export and deletion. Deleting a learner deletes their pending items; deleting a tutor removes them
from the items, which are kept for the learner. Messages go through Moodle messaging. The only
external connections are the weekly licence check described above and, only when the AI drafts are
on, the AI provider configured in Moodle, through the AI subsystem of Moodle.

Data older than `retentionyears` is deleted by the maintenance task.

## Command line: demo data

```
sudo -u www-data php local/flowsupervisor/cli/demo.php --create
sudo -u www-data php local/flowsupervisor/cli/demo.php --purge
```

(`public/local/flowsupervisor/...` on Moodle 5.1 and later.) It creates a category with four running
courses (one with separate groups, one with learners and no tutor), five tutors with different
profiles, about 150 learners, twelve weeks of connections, pending items linked to real forum posts,
messages, submissions and quiz attempts, closed periods and the weekly index. Everything carries the
prefix `sfdemo`; `--purge` removes it all. Never run it on a production site.

## Tests

```
php admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite local_flowsupervisor_testsuite
```

(`php public/admin/tool/phpunit/cli/init.php` on Moodle 5.1 and later.)

The volume test (`tests/local/volume_test.php`: 500 tutors, 100 courses, 12,500 learners; the
panel must be built in under 2 seconds) is skipped unless `SF_VOLUME=1` is set:

```
SF_VOLUME=1 vendor/bin/phpunit --filter volume_test
```

## Spanish language pack

The Spanish strings are not in this repository. They live in
`traducciones/local_flowsupervisor/es/local_flowsupervisor.php`, next to it, like the other
FormaFlow plugins, and the ZIP for Spanish centres ships them in
`flowsupervisor/lang/es/local_flowsupervisor.php`, which Moodle loads directly.

## Support

Email: rocio@formaflow.es

## Licence

GNU GPL v3 or later. See [LICENSE](LICENSE).

**FormaFlow licence.** This licence is valid for a single virtual campus and its test environment. It includes updates, technical support and FormaFlow's guidance on that platform. Using the plugin on another virtual campus requires its own licence: hola@formaflow.es.

**Licencia FormaFlow.** Esta licencia es válida para un único campus virtual y su entorno de pruebas. Incluye las actualizaciones, el soporte técnico y el acompañamiento de FormaFlow en esa plataforma. Para usar el plugin en otro campus virtual es necesaria una licencia propia: hola@formaflow.es.

© 2026 FormaFlow (Rocío Fernández Peral)
