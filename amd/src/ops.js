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
 * Keeps the operations center fresh without a full page reload.
 *
 * @module     local_examheartbeat/ops
 * @copyright  2026 Fliega
 * @author     Fliega (https://github.com/Fliega)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * Refreshes the list of exams every few seconds while the tab is visible.
 *
 * @param {Object} config interval in seconds.
 */
export const init = (config) => {
    const root = document.querySelector('[data-region="ops-root"]');
    if (!root) {
        return;
    }
    const refresh = async() => {
        if (document.hidden) {
            return;
        }
        try {
            const response = await fetch(window.location.href, {credentials: 'same-origin', cache: 'no-store'});
            const html = await response.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const fresh = doc.querySelector('[data-region="ops-root"]');
            if (fresh) {
                root.innerHTML = fresh.innerHTML;
            }
        } catch (e) {
            // The next tick tries again.
        }
    };
    setInterval(refresh, Math.max(10, config.interval) * 1000);
};
