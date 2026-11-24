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

namespace local_flowsupervisor\admin;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/adminlib.php');

use local_flowsupervisor\local\holidays;

/**
 * Local holidays of the centre: one per line, a date YYYY-MM-DD and an optional name. Refuses
 * a line that is not a real date.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_localholidays extends \admin_setting_configtextarea {
    /**
     * Checks every line.
     *
     * @param string $data
     * @return bool|string True, or the error to show.
     */
    public function validate($data) {
        $mala = holidays::invalid_line((string)$data);
        if ($mala !== null) {
            return get_string('settings:localholidays_error', 'local_flowsupervisor', s($mala));
        }
        holidays::reset();
        return true;
    }
}
