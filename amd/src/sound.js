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
 * Audible and desktop notifications for critical alerts.
 *
 * @module     local_examheartbeat/sound
 * @copyright  2026 Fliega
 * @author     Fliega (https://github.com/Fliega)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
let context = null;

/**
 * Plays a short tone.
 *
 * @param {number} freq Frequency in Hz.
 * @param {number} start Seconds from now.
 * @param {number} length Seconds.
 * @param {number} volume 0 to 1.
 */
const tone = (freq, start, length, volume) => {
    const osc = context.createOscillator();
    const gain = context.createGain();
    osc.type = 'sine';
    osc.frequency.value = freq;
    gain.gain.setValueAtTime(0.0001, context.currentTime + start);
    gain.gain.exponentialRampToValueAtTime(volume, context.currentTime + start + 0.02);
    gain.gain.exponentialRampToValueAtTime(0.0001, context.currentTime + start + length);
    osc.connect(gain);
    gain.connect(context.destination);
    osc.start(context.currentTime + start);
    osc.stop(context.currentTime + start + length + 0.05);
};

/**
 * Plays a chime. Warnings get one soft note, critical alerts a double beat like a monitor alarm.
 *
 * @param {string} level warning or critical.
 */
export const chime = (level) => {
    try {
        context = context || new (window.AudioContext || window.webkitAudioContext)();
        if (context.state === 'suspended') {
            context.resume();
        }
        if (level === 'critical') {
            tone(880, 0, 0.14, 0.25);
            tone(880, 0.2, 0.14, 0.25);
            tone(660, 0.45, 0.25, 0.22);
        } else {
            tone(520, 0, 0.18, 0.15);
        }
    } catch (e) {
        // Sound is a convenience, so a blocked audio context is fine.
    }
};

/**
 * Shows a desktop notification when the user allowed them.
 *
 * @param {string} title Title.
 * @param {string} body Text.
 */
export const notify = (title, body) => {
    try {
        if ('Notification' in window && window.Notification.permission === 'granted' && document.hidden) {
            new window.Notification(title, {body, tag: 'ehb-alert'});
        }
    } catch (e) {
        // Desktop notifications are optional.
    }
};

/**
 * Asks for permission to show desktop notifications, from a click.
 *
 * @returns {Promise<string>} The resulting permission.
 */
export const askPermission = async() => {
    if (!('Notification' in window)) {
        return 'denied';
    }
    return window.Notification.permission === 'default' ? window.Notification.requestPermission() : window.Notification.permission;
};
