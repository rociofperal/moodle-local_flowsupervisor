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

namespace local_flowsupervisor\event;

/**
 * A tutor sent a message that started as an AI draft (EU AI Act, article 50: the record of which
 * messages started as AI drafts).
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_draft_sent extends \core\event\base {
    /**
     * Init.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'local_flowsupervisor_aidraft';
    }

    /**
     * Name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event:aidraftsent', 'local_flowsupervisor');
    }

    /**
     * Description.
     *
     * @return string
     */
    public function get_description() {
        $edit = empty($this->other['edited']) ? 'without changes' : 'after changing it';
        return "The user with id '{$this->userid}' sent the AI draft with id '{$this->objectid}' to the user with id "
            . "'{$this->relateduserid}' as a {$this->other['kind']} message, {$edit}.";
    }

    /**
     * Checks.
     *
     * @return void
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->relateduserid)) {
            throw new \coding_exception('The relateduserid must be set.');
        }
        foreach (['kind', 'sentid', 'edited'] as $clave) {
            if (!isset($this->other[$clave])) {
                throw new \coding_exception("The '$clave' value must be set in other.");
            }
        }
    }

    /**
     * Mapping for restore.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'local_flowsupervisor_aidraft', 'restore' => \core\event\base::NOT_MAPPED];
    }

    /**
     * Mapping of other for restore.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
