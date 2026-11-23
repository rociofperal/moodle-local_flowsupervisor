# Supervisor Flow (local_flowsupervisor)

Supervisor Flow lets the administration or the coordination of a training centre follow its tutors:
weekly connection hours against a mandatory minimum, response time to learners in business hours,
grading, follow-up of learners, load per tutor and the tutoring dossier of a group for FUNDAE or the
Servicio Público de Empleo Estatal.

Status: in development (phase 3 of 11: connection hours and weekly minimum). See `CHANGELOG.md`.

## Requirements

- Moodle 4.5 to 5.3, PHP 8.1 or later (Moodle 5.2 and 5.3 need PHP 8.3; Moodle 5.3 needs MariaDB 11.4).
- Moodle cron running.

## Installation

*Site administration > Plugins > Install plugins*, upload the ZIP and complete the upgrade in
*Site administration > Notifications*. By hand: copy the folder to `local/flowsupervisor`
(Moodle 4.5 and 5.0) or `public/local/flowsupervisor` (Moodle 5.1 and later).

## Licence

GNU GPL v3 or later. See [LICENSE](LICENSE).

**FormaFlow licence.** This licence is valid for a single virtual campus and its test environment. It includes updates, technical support and FormaFlow's guidance on that platform. Using the plugin on another virtual campus requires its own licence: hola@formaflow.es.

**Licencia FormaFlow.** Esta licencia es válida para un único campus virtual y su entorno de pruebas. Incluye las actualizaciones, el soporte técnico y el acompañamiento de FormaFlow en esa plataforma. Para usar el plugin en otro campus virtual es necesaria una licencia propia: hola@formaflow.es.

© 2026 FormaFlow (Rocío Fernández Peral)
