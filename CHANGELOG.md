# Changelog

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
