# Changelog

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

- Tutor map (`local	utor_map`): running courses; tutors of a course by the tutoring roles of the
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
