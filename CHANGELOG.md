# Changelog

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
