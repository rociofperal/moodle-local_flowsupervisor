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

/**
 * Heartbeat of a tutor who has the platform open and in use.
 *
 * A beat is sent every interval while the tab is visible and the tutor has used it (mouse, keyboard,
 * scroll or touch) within the inactivity cut-off. The server decides what is counted.
 *
 * @module     local_flowsupervisor/heartbeat
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';

let started = false;

/**
 * Starts the heartbeat.
 *
 * @param {Number} courseId Course of the page (the site id on platform pages).
 * @param {Number} interval Seconds between beats.
 * @param {Number} inactivity Minutes without use after which beats stop.
 */
export const init = (courseId, interval, inactivity) => {
    if (started) {
        return;
    }
    started = true;
    let lastUse = Date.now();
    ['mousemove', 'mousedown', 'keydown', 'scroll', 'touchstart', 'wheel'].forEach((name) => {
        document.addEventListener(name, () => {
            lastUse = Date.now();
        }, {passive: true});
    });

    const beat = () => {
        if (document.visibilityState !== 'visible' || Date.now() - lastUse > inactivity * 60000) {
            return;
        }
        Ajax.call([{methodname: 'local_flowsupervisor_heartbeat', args: {courseid: courseId}}])[0].catch(() => null);
    };

    beat();
    window.setInterval(beat, interval * 1000);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            lastUse = Date.now();
            beat();
        }
    });
};
