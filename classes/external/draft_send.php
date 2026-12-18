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
 * Sends a reply draft, as the tutor edited it, from the tutor's own account.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class draft_send extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'draftid' => new external_value(PARAM_INT, 'Draft'),
            'text' => new external_value(PARAM_RAW, 'Text as the tutor left it, plain'),
        ]);
    }

    /**
     * Sends it.
     *
     * @param int $draftid
     * @param string $text
     * @return array
     */
    public static function execute(int $draftid, string $text): array {
        global $USER;
        $p = self::validate_parameters(self::execute_parameters(), ['draftid' => $draftid, 'text' => $text]);
        self::validate_context(\context_system::instance());
        \local_flowsupervisor\local\license::require_unlocked_service();
        $r = ai_drafts::send($p['draftid'], clean_param($p['text'], PARAM_TEXT), (int)$USER->id);
        return ['sentid' => $r->sentid, 'url' => $r->url];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'sentid' => new external_value(PARAM_INT, 'Forum post or message sent'),
            'url' => new external_value(PARAM_URL, 'Where to see it'),
        ]);
    }
}
