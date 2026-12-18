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

namespace local_flowsupervisor\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_flowsupervisor\local\ai_drafts;

/**
 * Asks the AI for a reply draft for one of the tutor's pending items or inactive learners.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class draft_generate extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'kind' => new external_value(PARAM_ALPHA, 'forum, message, assign or inactive'),
            'itemid' => new external_value(PARAM_INT, 'Pending item, or the learner for inactive'),
            'courseid' => new external_value(PARAM_INT, 'Course, only for inactive', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Generates the draft.
     *
     * @param string $kind
     * @param int $itemid
     * @param int $courseid
     * @return array
     */
    public static function execute(string $kind, int $itemid, int $courseid = 0): array {
        global $USER;
        $p = self::validate_parameters(self::execute_parameters(), ['kind' => $kind, 'itemid' => $itemid,
            'courseid' => $courseid]);
        self::validate_context(\context_system::instance());
        \local_flowsupervisor\local\license::require_unlocked_service();
        $borrador = ai_drafts::generate($p['kind'], $p['itemid'], (int)$USER->id, $p['courseid']);
        return ['draftid' => $borrador->id, 'text' => $borrador->text];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'draftid' => new external_value(PARAM_INT, 'Draft'),
            'text' => new external_value(PARAM_RAW, 'Text of the draft, plain'),
        ]);
    }
}
