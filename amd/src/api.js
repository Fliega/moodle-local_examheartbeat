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
 * Thin promise wrappers around the plugin web services.
 *
 * @module     local_examheartbeat/api
 * @copyright  2026 Fliega
 * @author     Fliega (https://github.com/Fliega)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import Ajax from 'core/ajax';

/**
 * Calls one web service function.
 *
 * @param {string} name Function name without the plugin prefix.
 * @param {Object} args Arguments.
 * @returns {Promise<Object>}
 */
const call = (name, args) => Ajax.call([{methodname: `local_examheartbeat_${name}`, args}])[0];

/**
 * Parses the JSON that travels in a data field.
 *
 * @param {Object} response Web service response.
 * @returns {*}
 */
const data = (response) => JSON.parse(response.data);

export const beat = (attemptid, clientid, metrics, events) => call('beat', {attemptid, clientid, metrics, events});
export const ackCommand = (commandid) => call('ack_command', {commandid});
export const uploadScreenshot = (attemptid, image, reason, width, height) =>
    call('upload_screenshot', {attemptid, image, reason, width, height});
export const uploadLiveFrame = (attemptid, image, width, height) =>
    call('upload_live_frame', {attemptid, image, width, height});
export const getLiveFrame = (cmid, userid) => call('get_live_frame', {cmid, userid});
export const screenBeat = (attemptid, screenstate, events) => call('screen_beat', {attemptid, screenstate, events});
export const rtcLearner = (attemptid, gen, offer = '') => call('rtc_learner', {attemptid, gen, offer});
export const rtcViewer = (cmid, userid, step, answer = '') => call('rtc_viewer', {cmid, userid, step, answer});
export const poll = (cmid, since) => call('poll', {cmid, since}).then(data);
export const getSession = (cmid, userid) => call('get_session', {cmid, userid}).then(data);
export const action = (cmid, name, userids, params = {}) =>
    call('execute_action', {cmid, action: name, userids, params: JSON.stringify(params)});
export const saveConfig = (cmid, config) => call('save_config', {cmid, config: JSON.stringify(config)}).then(
    (r) => JSON.parse(r.config));
export const listMessages = (cmid) => call('list_messages', {cmid}).then(data);
export const saveNote = (cmid, note) => call('save_note', {cmid, note: JSON.stringify(note)});
export const listNotes = (cmid, userid = 0) => call('list_notes', {cmid, userid, noteid: 0}).then(data);
export const noteHistory = (cmid, noteid) => call('list_notes', {cmid, userid: 0, noteid}).then(data);
export const getReport = (cmid, anonymise) => call('get_report', {cmid, anonymise});
export const shareReport = (cmid, name, params = {}) =>
    call('share_report', {cmid, action: name, params: JSON.stringify(params)}).then(data);
