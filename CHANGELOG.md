# Changelog

## 1.1.0 (2026122800)

### Added

- The panel of tutors has a general summary: average of the index and of each of its four parts in the
  last ten finished weeks, whatever week is chosen in the filter.
- Each row has a visible link to the record of the tutor, the score under each part of the index and,
  below the table, what each part measures.
- The tutoring view of a course also shows the score under each part of the index.

### Fixed

- Indentation of the stylesheet inside media queries, and the tests of the AI drafts on Moodle 4.5 and 5.0.

## 1.0.1 (2026121801)

### Fixed

- The English introduction of the page "Information for the workers' representatives" named the
  plugin in Spanish.

## 1.0.0 (2026121800)

First stable release.

### Added

- AI reply drafts for the tutor. In "My activity", each pending forum post, private message and
  submission has a "Propose a reply" button, and a new list shows the learners who have not
  entered a course for some days (setting "Days without entering", 7 by default), each with
  "Propose a message". The draft is written by the AI subsystem of Moodle (generate_text), only
  after the tutor has accepted the AI policy of the site. The tutor edits it and sends it from
  their own account: as a forum reply or as a private message. Nothing is sent alone.
  - For a submission the draft is a message to the learner, never grading feedback, and the work
    itself is never sent to the AI. The AI is told not to propose or mention any grade.
  - Only the first name of the learner goes to the AI, never their surname or email.
  - Every draft is recorded (table local_flowsupervisor_aidraft: who, course, learner, when it was
    sent, which post or message it became, whether the tutor changed it; only a SHA-256 of the
    draft is kept) and the log has the event "AI reply draft sent by the tutor".
  - The quality index does not use AI and drafts do not change it.
  - Setting "AI reply drafts": off (default), only in the courses that switch them on (new course
    field in the section Tutor supervision) or in every course. The course setting of Moodle that
    switches AI tools off is respected. Optional line at the end of the message saying it was
    drafted with the help of AI.
  - New capability local/flowsupervisor:aidraft (editing and non-editing teachers).
  - Web services local_flowsupervisor_draft_generate and local_flowsupervisor_draft_send.
- Page "Information for the workers' representatives" (workers.php), for article 64.4.d of the
  Spanish Workers' Statute: what is measured, with the values set on the site, the weights and
  thresholds of the index, what the plugin never does, which roles see the figures, digital
  disconnection and how long the data is kept. Linked from the settings and from "My activity".
- thirdpartylibs.xml with the fonts (Manrope 4.504 and IBM Plex Mono 2.3, SIL OFL 1.1).

### Changed

- The wizard templates and the README name the kind of training, not the bodies or the
  qualifications: "Training programmed by companies (subsidised)" and "Employment training with a
  minimum tutor dedication". The saved rules do not change.
- The ratio of 80 learners per tutor cites Real Decreto 694/2017, article 4.2 (it cited Orden
  TMS/369/2019 by mistake).
- English names for the licence: page license.php (licencia.php redirects to it), class
  local\license, task check_license, strings license:* and settings license_*. The upgrade moves
  the stored key and proof to the new settings, so an active licence stays active.
- The licence page and settings no longer point to getting another licence: they say what the
  licence covers and give the support address.
- Every CSS rule is scoped to the pages of the plugin (.path-local-flowsupervisor).
- Copyright line in every template.
- Privacy API: the AI drafts table and the link to the AI subsystem of Moodle are declared,
  exported and deleted.

## 0.10.6 (2026121500)

### Changed

- The header band of the panel of tutors says "Tutor supervision" ("Supervisión de tutores")
  instead of the product name, like the rest of what tutors and coordinators see.

## 0.10.5 (2026121400)

### Changed

- The entry "Tutor supervision" goes at the end of the primary navigation, after "Site
  administration", instead of before it.
- Nothing tutors, coordinators or course editors see says "Supervisor Flow" any more: the course
  tutoring view, the section of the course settings with the course hours, the subject of the
  messages, the footers of the PDF report and dossier, the report builder source and the help of the
  wizard now say "Tutor supervision" ("Supervisión de tutores"). The plugin name stays "Supervisor
  Flow", for the list of plugins and the settings.
- Upgrade step: the custom field category of the course hours is renamed from "Supervisor Flow" to
  "Tutor supervision" on sites that already have it; a name the centre chose itself is kept.

## 0.10.4 (2026113006)

### Added

- Entry "Tutor supervision" in the primary navigation (next to the dashboard), through the hook
  core\hook\navigation\primary_extend, for whoever has local/flowsupervisor:viewall in the system
  or viewcategory in some category, and for nobody else. Without a valid licence only site
  administrators see it, so they can reach the licence page. A setting hides it.
- The panel of a coordinator opens on their own categories ("All my categories").
- The tutoring view of a course opens for the coordination of its category even without being
  enrolled in the course, so the record of a tutor links to each of their courses; a course the
  viewer may not open is shown without a link.
- The panel and the record of a tutor mark "Tutor supervision" as the active tab of the top bar.
- install_guard::schema_ready(): lighter check used by the navigation entry, so it also shows on the
  admin pages.

## 0.10.3 (2026113005)

### Fixed

- Singular forms when the count is 1: "1 día", "1 día sin corregir", "1 alumno" (it said "1 días").

## 0.10.2 (2026113004)

### Fixed

- The tutor report and the course dossier PDFs failed with "Call to undefined function send_file()" when
  nothing else had loaded Moodle's filelib (the tutor report always did). Both pages load it now.

## 0.10.1 (2026113003)

### Added

- Page "Exceptions to the weekly minimum" (Site administration > Plugins > Local plugins): a
  category or a tutor gets their own hours and days per week, listed with their names, changed or
  removed. Until now the calculation supported them but nothing could create them. The wizard
  points to it.
- README for developers.

## 0.10.0 (2026113002)

### Changed

- The panel of tutors and its export read the data of all the tutors at once (closed weeks, pending
  items, connection, index, who is also a learner) instead of a dozen queries per tutor, and the
  courses a person tutors come from their role assignments in one query instead of asking every
  course. With 500 tutors in 100 courses and 12,500 learners the panel went from 66 s to 1.2 s.
  Same figures as before: the export tests compare them with the tutor-by-tutor calculation.
- Volume test (tests/local/volume_test.php), run with SF_VOLUME=1.

## 0.9.0 (2026113001)

### Added

- Export of the panel of tutors to Excel and CSV (buttons next to the filters), with the same
  figures as the panel row: courses, learners, hours this week and minimum, total, weeks met,
  average answer, pending items, the index with its light and its four dimensions. Times come
  twice: as decimal hours, which a spreadsheet can add up, and as on screen ("7 h 20").
- "Export record" on the record of a tutor: CSV of their closed weeks with hours, days, minimum,
  whether it was met, the index and its four dimensions.
- Tutoring dossier of a course or of one group as a PDF ("Dossier PDF" on the view of the course,
  with the capability `local/flowsupervisor:exportdossier`): a summary first, then for each tutor
  who they are, hours per closed week against the minimum, the index of each week with its parts,
  forum and message counts, questions answered and work graded with their times, sessions with
  their address and signs of a shared account; the SHA-256 fingerprint of its content at the end.
  Counts, dates and authorship only, never a text.
- Report for a tutor as a PDF ("Download report" on the record and on My activity), written to
  the tutor: what is still missing to comply first (hours and days of this week, closed weeks
  below the minimum, courses left without entering, questions and work past the deadline, and one
  concrete step for each part of the index below green), then the detail.
- Report builder source "Tutor activity": tutor and course fields, the closed week against the
  minimum and the weekly index with its light and four dimensions. Only for those who see every
  tutor.
- Legend of the four small bars of the index under the tables of the panel and the course view,
  and a clearer column header ("Index parts"); each bar keeps its tooltip, now numbered.

## 0.8.0 (2026113000)

### Added

- Reminders to tutors (Moodle messages): questions halfway to the 48 business-hour deadline and
  submissions halfway to the grading deadline; on Thursday, the hours and days still missing for
  the weekly minimum.
- Alerts to coordination (capability receivealerts in the category), grouped in one message per
  run: deadlines passed, tutor several working days without entering a course with learners,
  course with learners and no tutor, tutor over 80 learners, possibly shared account, week closed
  below the minimum.
- Monday summary of the past week for coordination, with a link to the panel.
- Right to digital disconnection: nothing is sent on non-working days, holidays or outside the
  alert hours (settings, 9 to 18 by default). Every alert is recorded and never sent twice
  (table local_flowsupervisor_alert, in the privacy API and the retention).

## 0.7.0 (2026112900)

### Added

- Panel of tutors (Reports, and in each category for coordination): headline figures, week and
  category filters, and one row per tutor with courses, learners (warning over 80), hours this
  week against the minimum, total, weeks met, average answer, pending items and the index with
  its four dimensions.
- Record of a tutor: hours per week against the minimum, calendar of connections of the last three
  months, what the index is made of (score, weight and points of each dimension), index per
  course, oldest pending items with a link to answer or grade them, last sessions with their
  address and signs of a shared account.
- Tutoring view of each course (course menu): tutors and groups, learners nobody answers for,
  open questions and submissions.
- My activity (profile of each tutor, when the setting allows it): the same record as coordination
  sees.
- Same design as the other FormaFlow plugins: theme colour band,
  white cards, Manrope (bundled, OFL), works with dark themes and on mobile.
## 0.7.0, also (phase 9: privacy, retention and demo data)

### Added

- Demo data (`local\demo`, `cli/demo.php --create` and `--purge`): a category with four running courses
  (one with separate groups, one with learners and no tutor), five tutors with different profiles
  (excellent, average and over the ratio of 80, falling since the middle of the period, irregular,
  almost absent), 150 learners and twelve weeks of connection time, pending items linked to real
  forum posts, messages, submissions and quiz attempts, the tutors' own initiatives, closed periods
  and the weekly index. Everything carries the prefix `sfdemo` and the purge removes it all and gives
  back the tracking start of the site.
- Full privacy API: tutor-wide data (sessions, shared-account flags, closed periods, the tutor's own
  minimum, platform time and the index for all courses) in the system context; connection time, index
  and pending items of a course in that course; rows of a deleted course in the system context.
  Deleting a learner deletes their pending items; deleting a tutor takes them out of the items, which
  are kept for the learner. The minimum exceptions are declared too.
- Retention: the maintenance task deletes the rows older than the `retentionyears` setting (4 years by
  default; 0 keeps everything).

## 0.6.0 (2026112800)

### Added

- Quality index of each tutor from 0 to 100, for all their courses and per course, with a traffic
  light (green from 80, amber from 60, red below; both thresholds are settings).
- Four dimensions with weights in the settings (presence 25, answers 35, grading 25, engagement 15).
  A dimension with nothing to judge gives its weight to the others, and the breakdown always adds up
  to the index.
  - Presence: half for the connection time against the minimum of the period, half for the days.
  - Answers and grading: items closed on time among those closed or overdue.
  - Engagement: forum discussions the tutor starts and private messages they send on their own (not
    replies) against a weekly target per course (setting, 1 by default).
- Weekly snapshot (`local_flowsupervisor_index`) saved by the daily task for the last three finished
  weeks, with the weights used; never changed once written.
- `pending::summary()` can be limited to one course.

## 0.5.0 (2026112700)

### Added

- Pending items: a learner's forum post, private message to a tutor, assignment submission or quiz
  attempt with questions graded by hand opens an item; the tutor's reply or grade closes it. Only
  ids and times are kept, never the text. The item belongs to the tutor of the learner's group, or
  is shared when several tutors answer for the learner.
- Answers are due in business hours (48 by default) and measured in business hours; grading is due
  in calendar days (7 by default) and measured in calendar time.
- Working calendar: working days, optional working hours, the autonomous community and the local
  holidays of the centre. National and regional holidays of 2026 and 2027 come from the BOE tables
  (BOE-A-2025-21667 and BOE-A-2026-21254); for a later year without a table only the fixed national
  holidays and Good Friday are used.
- Summary per tutor: answered on time and late, open, overdue and average time.

## 0.4.1 (2026112601)

### Changed

- Wizard templates decided by FormaFlow, each with its explanation: employment training with a minimum
  tutor dedication, 30 minutes per learner and week (the 10 hours a week for every 20 learners of Royal Decree 34/2008,
  article 13, repealed by Royal Decree 659/2023 but kept in regional rules); training programmed by
  companies, a connection on at least 2 days a week and 25 % of the course hours (no minimum is
  set for it: a FormaFlow recommendation); private training, 2 hours a week on at least 1 day.

## 0.4.0 (2026112600)

### Added

- Set-up wizard (*Site administration > Plugins > Local plugins > Dedication of the tutors*): how the
  centre measures the dedication of its tutors, with examples of what each rule asks and three
  starting templates (training programmed by companies, employment training with a minimum tutor
  dedication, private training) whose
  values are provisional. Rules add up: fixed hours per week, a percentage of the hours of each
  course (spread over the course dates, only the part inside the period) and minutes per learner and
  week. Control period of a week or a calendar month; minimum days with a connection; maximum working
  days in a row without entering a course with learners; whether platform pages count.
- "Course hours" field in the course settings (number custom field, created on install). Running
  courses that cannot be evaluated by percentage (empty hours or no end date) are listed in the wizard
  with a link to fix them; the other rules still apply to them.
- Each closed period stores the result of every course (time, what it asks, longest gap, met).

### Changed

- The weekly hours and days moved from the settings page to the wizard.

## 0.3.0 (2026112500)

### Added

- Connection hours of tutors (`local\hours`): sessions built from beats, per course (0 for platform
  pages) and per local day, split at midnight; a gap longer than the inactivity cut-off closes the
  session, a shorter one counts at most two beats; a change of address opens a new session and, if
  it came within two beats, is flagged as a possible shared account. Sessions, days and weeks are
  written from the same deltas and match to the second.
- Weekly minimum: hours and distinct days, from the setting, a category exception (the strictest of
  the tutor's categories) or the tutor's own exception. Each finished week is closed as met or not
  met, including tutors with no connection, and never changed; weeks before the installation are
  never closed.
- Heartbeat in the browser of tutors only (`local_flowsupervisor/heartbeat`), every 60 s while the
  tab is visible and in use; web service `local_flowsupervisor_heartbeat`. Time in a course where the
  person is not a tutor is never recorded.
- Log mode: the Moodle log events of tutors become beats with the same rules.
- Tasks: maintenance every ten minutes and the daily closing of weeks. Tables for sessions, days,
  weeks, minimum exceptions and shared-account flags, declared in the privacy provider.

## 0.2.0 (2026112400)

### Added

- Tutor map (`local\tutor_map`): running courses; tutors of a course by the tutoring roles of the
  settings, assigned in the course or inherited from its categories; with separate groups a tutor
  answers only for their groups; active learners (active enrolment and a student-archetype role);
  load of each tutor as distinct learners across their running courses against the ratio of 80;
  running courses with learners and no tutor; tutors who never entered their course. A person who
  is a learner in one course and a tutor in another is a tutor only where they tutor.
- Moodle 5.3 support, tested in CI (PHP 8.3, MariaDB 11.4).

## 0.1.0 (2026112300)

### Added

- Base plugin: settings with the decided defaults (5 hours in at least 3 days a week, heartbeat
  every 60 s with a 15-minute inactivity cut-off, 48 business hours to answer with a reminder at 24,
  7 days to grade, "My activity" on), tutoring roles (editing and non-editing teacher by default)
  and the seven capabilities of the specification.
- FormaFlow licence: activation page, weekly check against licencias.formaflow.es (component
  `local_flowsupervisor`), same contract as the other FormaFlow plugins.
- Single installation guard for every hook, copied from Flow CAP, with its tests.
- Privacy API: the licence check is declared as an external location.
