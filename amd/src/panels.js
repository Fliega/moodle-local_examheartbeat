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
 * Dialogs and the learner drawer of the exam dashboard.
 *
 * @module     local_examheartbeat/panels
 * @copyright  2026 Fliega
 * @author     Fliega (https://github.com/Fliega)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable camelcase, complexity, no-nested-ternary, promise/always-return */
import * as Api from 'local_examheartbeat/api';
import {esc, fmtDur, ago, clock, stamp, localInput, hue, dom, modal, copyText} from 'local_examheartbeat/util';
import {ring} from 'local_examheartbeat/charts';

export const EVENT_ICONS = {
    started: 'fa-play', submitted: 'fa-flag-checkered', abandoned: 'fa-ban', deleted: 'fa-trash', ipchanged: 'fa-network-wired',
    uachanged: 'fa-laptop', concurrent: 'fa-clone', reconnected: 'fa-plug-circle-check', lost: 'fa-heart-crack',
    idle: 'fa-bed', stuck: 'fa-hourglass-half', message_sent: 'fa-paper-plane', message_delivered: 'fa-envelope-circle-check',
    message_ack: 'fa-check-double', locked: 'fa-lock', unlocked: 'fa-lock-open', blocked: 'fa-hand', unblocked: 'fa-lock-open',
    snapshot_requested: 'fa-camera', snapshot_taken: 'fa-image', timer_extended: 'fa-clock', override_changed: 'fa-sliders',
    forcesubmit: 'fa-gavel', role_granted: 'fa-user-shield', role_revoked: 'fa-user-slash', alert_resolved: 'fa-circle-check',
    overdue: 'fa-bell', note_added: 'fa-clipboard', report_shared: 'fa-share-nodes', batterylow: 'fa-battery-quarter',
    slownet: 'fa-wifi', stalled: 'fa-snowflake', clientrestart: 'fa-rotate', sebmissing: 'fa-shield-halved',
    camera_lost: 'fa-video-slash', camera_denied: 'fa-video-slash', camera_ok: 'fa-video', page: 'fa-file-lines',
    tabhidden: 'fa-eye-slash', tabvisible: 'fa-eye', blur: 'fa-window-minimize', focus: 'fa-window-maximize', copy: 'fa-copy',
    cut: 'fa-scissors', paste: 'fa-paste', contextmenu: 'fa-computer-mouse', printscreen: 'fa-print', fullscreenenter: 'fa-expand',
    fullscreenexit: 'fa-compress', offline: 'fa-wifi', online: 'fa-signal', reload: 'fa-arrows-rotate', helprequest: 'fa-hand',
    screenshare_started: 'fa-display', screenshare_stopped: 'fa-display', screenshare_declined: 'fa-ban',
    screenshare_partial: 'fa-window-restore',
};

export const ALERT_ICONS = {
    lost: 'fa-heart-crack', inactive: 'fa-bed', stuck: 'fa-hourglass-half', ipchanged: 'fa-network-wired',
    uachanged: 'fa-laptop', concurrent: 'fa-clone', tabswitch: 'fa-eye-slash', focuslost: 'fa-window-minimize',
    copypaste: 'fa-copy', fullscreen: 'fa-compress', offline: 'fa-wifi', screenstopped: 'fa-display',
    screendeclined: 'fa-ban', screenpartial: 'fa-window-restore', helprequested: 'fa-hand', timelow: 'fa-hourglass-end',
    behind: 'fa-gauge-simple', fastfinish: 'fa-bolt', reloads: 'fa-arrows-rotate', printscreen: 'fa-print',
    batterylow: 'fa-battery-quarter', slownet: 'fa-wifi', stalled: 'fa-snowflake', camera: 'fa-video-slash',
    sebmissing: 'fa-shield-halved', restarts: 'fa-rotate',
};

const ROUTINE = ['page', 'focus', 'tabvisible', 'online', 'message_delivered', 'snapshot_taken'];
const STATUS_ICON = {
    active: 'fa-heart-pulse',
    idle: 'fa-bed',
    away: 'fa-eye-slash',
    lost: 'fa-heart-crack',
    finished: 'fa-flag-checkered'
};

/**
 * The avatar circle of a learner.
 *
 * @param {Object} s Session.
 * @param {number} size Size in px.
 * @returns {string}
 */
export const avatar = (s, size = 40) => `<span class="ehb-avatar" style="--h:${hue(s.userid)};width:${size}px;height:${size}px;` +
    `font-size:${Math.round(size * 0.38)}px"><span class="ehb-initials">${esc(s.initials)}</span></span>`;

/**
 * Builds a labelled form row.
 *
 * @param {string} id Control id.
 * @param {string} label Label.
 * @param {string} control Markup of the control.
 * @param {string} help Optional help text.
 * @returns {string}
 */
const row = (id, label, control, help = '') => `<div class="mb-3"><label class="form-label"
    for="${id}">${esc(label)}</label>${control}` +
    `${help ? `<div class="form-text">${esc(help)}</div>` : ''}</div>`;

/**
 * Opens the message composer.
 *
 * @param {Object} ctx Dashboard context.
 * @param {number[]} userids Learners, empty for everyone taking the quiz.
 */
export const openMessage = (ctx, userids) => {
    const {t} = ctx;
    const who = userids.length === 1 ? (ctx.sessionByUser(userids[0]) || {}).name :
        (userids.length ? t('js_selected', userids.length) : t('js_everyone', ctx.liveCount()));
    const body = dom(`<div>
        <p class="ehb-recipient"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> ${esc(t('js_to'))}:
            <strong>${esc(who)}</strong></p>
        <div class="ehb-chips mb-3">${['time', 'focus', 'tech'].map((k) =>
        `<button type="button" class="ehb-chip" data-tpl="${k}">${esc(t('js_tpl_' + k + '_s'))}</button>`).join('')}</div>
        ${row('ehb-m-subject', t('js_subject'), '<input id="ehb-m-subject" class="form-control" maxlength="120">')}
        ${row('ehb-m-body', t('js_body'), '<textarea id="ehb-m-body" class="form-control" rows="4" maxlength="2000"></textarea>')}
        <div class="row">
            <div class="col">${row('ehb-m-level', t('js_level'), `<select id="ehb-m-level" class="form-select">
                ${['info', 'warning', 'critical'].map((l) => `<option
                    value="${l}">${esc(t('sev_' + l))}</option>`).join('')}</select>`)}</div>
            <div class="col">${row('ehb-m-style', t('js_style'), `<select id="ehb-m-style" class="form-select">
                ${['toast', 'drawer', 'modal'].map((l) => `<option
                    value="${l}" ${l === 'drawer' ? 'selected' : ''}>${esc(t('js_style_' + l))}</option>`).join('')}
                </select>`)}</div>
        </div>
        <div class="form-check"><input class="form-check-input" type="checkbox" id="ehb-m-ack"><label class="form-check-label"
            for="ehb-m-ack">${esc(t('js_requireack'))}</label></div>
        <hr><h3 class="ehb-h3">${esc(t('js_history'))}</h3><div data-region="history" class="ehb-history"><span
            class="ehb-dim">…</span></div></div>`);
    body.querySelectorAll('[data-tpl]').forEach((b) => b.addEventListener('click', () => {
        body.querySelector('#ehb-m-subject').value = t('js_tpl_' + b.dataset.tpl + '_s');
        body.querySelector('#ehb-m-body').value = t('js_tpl_' + b.dataset.tpl + '_b');
    }));
    Api.listMessages(ctx.cfg.cmid).then((list) => {
        const box = body.querySelector('[data-region="history"]');
        box.innerHTML = list.length ? list.slice(0, 8).map((m) => `<div class="ehb-hist ehb-lvl-${esc(m.level)}">
            <strong>${esc(m.subject || '…')}</strong> <span
                class="ehb-dim">${esc(clock(m.time))} · ${esc(m.target || t('js_everyone_short'))}</span>
            <div class="ehb-dim">${esc(t(
                'js_delivered',
                {n: m.delivered, of: m.expected}
            ))}${m.requireack ? ' · ' + esc(t('js_acked', {n: m.acked, of: m.expected})) : ''}</div></div>`).join('') :
            `<span class="ehb-dim">${esc(t('js_nomessages'))}</span>`;
    }).catch(() => null);
    modal(ctx.host, {
        title: t('js_message'), body, closeLabel: t('js_close'),
        actions: [
            {label: t('js_cancel')},
            {label: t('js_send'), primary: true, onClick: async(ctrl) => {
                const params = {
                    subject: body.querySelector('#ehb-m-subject').value,
                    body: body.querySelector('#ehb-m-body').value,
                    level: body.querySelector('#ehb-m-level').value,
                    style: body.querySelector('#ehb-m-style').value,
                    requireack: body.querySelector('#ehb-m-ack').checked,
                };
                if (!params.subject.trim() && !params.body.trim()) {
                    body.querySelector('#ehb-m-subject').focus();
                    return false;
                }
                ctrl.busy(true);
                try {
                    const result = await Api.action(ctx.cfg.cmid, 'message', userids, params);
                    ctx.toast(t('js_sent', result.affected), 'ok');
                    ctx.refresh();
                } catch (e) {
                    ctrl.busy(false);
                    ctx.error(e);
                    return false;
                }
                return true;
            }},
        ],
    });
};

/**
 * Opens the dialog that stops a learner from continuing.
 *
 * @param {Object} ctx Dashboard context.
 * @param {Object} s The learner's session.
 * @param {Function} done Called after the learner was blocked.
 */
export const openBlock = (ctx, s, done) => {
    const {t} = ctx;
    const body = dom(`<form class="ehb-form"><div class="ehb-block-warn"><i class="fa-solid fa-hand fa-lg" aria-hidden="true"></i>
        <div><strong>${esc(s.name)}</strong><p>${esc(t('js_block_help'))}</p></div></div>
        ${row('ehb-b-reason', t('js_block_reason'), `<textarea id="ehb-b-reason" class="form-control" rows="3" maxlength="500"
            required>${esc(t('js_block_default'))}</textarea>`,
        t('js_block_reason_help'))}
        <div class="form-check"><input class="form-check-input" type="checkbox" id="ehb-b-end">
        <label class="form-check-label" for="ehb-b-end">${esc(t('js_block_end'))}</label>
        <div class="form-text">${esc(t('js_block_end_help'))}</div></div></form>`);
    modal(ctx.host, {
        title: t('js_block'), body, closeLabel: t('js_close'),
        actions: [
            {label: t('js_cancel')},
            {label: t('js_block'), danger: true, onClick: async(ctrl) => {
                const reason = body.querySelector('#ehb-b-reason').value.trim();
                if (!reason) {
                    body.querySelector('#ehb-b-reason').focus();
                    return false;
                }
                ctrl.busy(true);
                try {
                    await Api.action(ctx.cfg.cmid, 'block', [s.userid], {reason, end: body.querySelector('#ehb-b-end').checked});
                    ctx.toast(t('js_blocked_done', s.name), 'warn');
                    ctx.refresh();
                    if (done) {
                        done();
                    }
                } catch (e) {
                    ctrl.busy(false);
                    ctx.error(e);
                    return false;
                }
                return true;
            }},
        ],
    });
};

/**
 * Opens the incident form.
 *
 * @param {Object} ctx Dashboard context.
 * @param {Object} note Existing note, or defaults for a new one.
 * @param {Function} done Called after saving.
 */
export const openNoteForm = (ctx, note, done) => {
    const {t} = ctx;
    const n = Object.assign({
        id: 0, userid: 0, category: 'technical', severity: 1, status: 0, showstopper: false, escalatedto: '', location: '',
        summary: '', detail: '', resolution: '', occurred: Math.floor(ctx.now()), alertid: 0,
    }, note || {});
    const learners = ctx.sessions().slice().sort((a, b) => a.name.localeCompare(b.name));
    const opts = (items, current, label) => items.map((v) => `<option
        value="${esc(v)}" ${String(v) === String(current) ? 'selected' : ''}>${esc(label(v))}</option>`).join('');
    const body = dom(`<form class="ehb-form" novalidate>
        <div class="row">
            <div class="col-md-6">${row('ehb-n-user', t('js_learner'), `<select id="ehb-n-user" class="form-select">
                <option value="0">${esc(t('js_examwide'))}</option>
                ${learners.map((s) => `<option
                    value="${s.userid}" ${s.userid === n.userid ? 'selected' : ''}>${esc(s.name)}</option>`).join('')}
                </select>`)}</div>
            <div class="col-md-6">${row('ehb-n-cat', t('js_category'), `<select id="ehb-n-cat" class="form-select">
                ${opts(ctx.cfg.categories, n.category, (c) => t('cat_' + c))}</select>`)}</div>
        </div>
        ${row('ehb-n-summary', t('js_summary'), `<input id="ehb-n-summary" class="form-control" maxlength="255"
            value="${esc(n.summary)}" required>`)}
        ${row('ehb-n-detail', t('js_detail'), `<textarea id="ehb-n-detail" class="form-control"
            rows="3">${esc(n.detail)}</textarea>`)}
        <div class="row">
            <div class="col-md-6">${row('ehb-n-loc', t('js_where'), `<input id="ehb-n-loc" class="form-control" maxlength="255"
                value="${esc(n.location)}" placeholder="${esc(t('js_where_ph'))}">`)}</div>
            <div class="col-md-6">${row('ehb-n-when', t('js_when'), `<input id="ehb-n-when" type="datetime-local"
                class="form-control" value="${localInput(n.occurred)}">`)}</div>
        </div>
        <div class="row">
            <div class="col-md-4">${row('ehb-n-sev', t('js_level'), `<select id="ehb-n-sev" class="form-select">
                ${opts([1, 2, 3], n.severity, (s) => t('sev_' + ['', 'info', 'warning', 'critical'][s]))}</select>`)}</div>
            <div class="col-md-4">${row('ehb-n-status', t('js_status'), `<select id="ehb-n-status" class="form-select">
                ${opts([0, 1, 2, 3], n.status, (s) => t('notestatus_' + s))}</select>`)}</div>
            <div class="col-md-4">${row('ehb-n-esc', t('js_escalatedto'), `<input id="ehb-n-esc" class="form-control"
                maxlength="100" value="${esc(n.escalatedto)}" placeholder="${esc(t('js_escalatedto_ph'))}">`)}</div>
        </div>
        ${row('ehb-n-res', t('js_resolution'), `<textarea id="ehb-n-res" class="form-control"
            rows="2">${esc(n.resolution)}</textarea>`)}
        <div class="form-check"><input class="form-check-input" type="checkbox" id="ehb-n-stop" ${n.showstopper ? 'checked' : ''}>
            <label class="form-check-label" for="ehb-n-stop">${esc(t('js_showstopper'))}</label></div>
    </form>`);
    modal(ctx.host, {
        title: n.id ? t('js_editincident') : t('js_newincident'), body, closeLabel: t('js_close'), size: 'lg',
        actions: [
            {label: t('js_cancel')},
            {label: t('js_save'), primary: true, onClick: async(ctrl) => {
                const value = (id) => body.querySelector(id).value;
                const summary = value('#ehb-n-summary').trim();
                if (!summary) {
                    body.querySelector('#ehb-n-summary').focus();
                    return false;
                }
                const status = parseInt(value('#ehb-n-status'), 10);
                if (status === 1 && !value('#ehb-n-esc').trim()) {
                    body.querySelector('#ehb-n-esc').focus();
                    ctx.toast(t('js_needescalatedto'), 'warn');
                    return false;
                }
                ctrl.busy(true);
                try {
                    await Api.saveNote(ctx.cfg.cmid, {
                        id: n.id, userid: parseInt(value('#ehb-n-user'), 10), category: value('#ehb-n-cat'), summary,
                        detail: value('#ehb-n-detail'), location: value('#ehb-n-loc'), severity: parseInt(value('#ehb-n-sev'), 10),
                        status, escalatedto: value('#ehb-n-esc'), resolution: value('#ehb-n-res'),
                        showstopper: body.querySelector('#ehb-n-stop').checked, alertid: n.alertid,
                        occurred: Math.floor(new Date(value('#ehb-n-when')).getTime() / 1000) || n.occurred,
                    });
                    ctx.toast(t('js_saved'), 'ok');
                    ctx.refresh();
                    if (done) {
                        done();
                    }
                } catch (e) {
                    ctrl.busy(false);
                    ctx.error(e);
                    return false;
                }
                return true;
            }},
        ],
    });
};

/**
 * Opens the incident log.
 *
 * @param {Object} ctx Dashboard context.
 */
export const openIncidents = (ctx) => {
    const {t} = ctx;
    const body = dom(`<div>
        <div class="ehb-inc-tools">
            <select class="form-select form-select-sm" data-f="status"><option value="">${esc(t('js_allstatus'))}</option>
                ${[0, 1, 2, 3].map((s) => `<option value="${s}">${esc(t('notestatus_' + s))}</option>`).join('')}</select>
            <select class="form-select form-select-sm" data-f="category"><option value="">${esc(t('js_allcats'))}</option>
                ${ctx.cfg.categories.map((c) => `<option value="${c}">${esc(t('cat_' + c))}</option>`).join('')}</select>
            <label class="form-check ehb-check"><input type="checkbox" class="form-check-input"
                data-f="stop"> ${esc(t('js_showstopper'))}</label>
            <span class="ehb-grow"></span>
            <a class="btn btn-sm btn-outline-secondary" href="${esc(ctx.cfg.urls.export)}&type=incidents"><i
                class="fa-solid fa-download" aria-hidden="true"></i> CSV</a>
        </div>
        <div data-region="list" class="ehb-inc-list"></div></div>`);
    let notes = [];
    const draw = () => {
        const f = (name) => body.querySelector(`[data-f="${name}"]`);
        const list = notes.filter((n) => (f('status').value === '' || String(n.status) === f('status').value) &&
            (f('category').value === '' || n.category === f('category').value) && (!f('stop').checked || n.showstopper));
        body.querySelector('[data-region="list"]').innerHTML = list.length ? list.map((n) => `<article
            class="ehb-inc ehb-sev-${n.severity}" data-id="${n.id}">
            <header><span class="ehb-pill ehb-st-${n.status}">${esc(t('notestatus_' + n.status))}</span>
                <span class="ehb-pill">${esc(t('cat_' + n.category))}</span>
                ${n.showstopper ? `<span class="ehb-pill ehb-pill-stop"><i class="fa-solid fa-ban" aria-hidden="true">
                    </i> ${esc(t('js_showstopper'))}</span>` : ''}
                ${n.escalatedto ? `<span class="ehb-pill ehb-pill-esc"><i class="fa-solid fa-arrow-up-right-from-square"
                    aria-hidden="true"></i> ${esc(n.escalatedto)}</span>` : ''}
                <span class="ehb-grow"></span><time>${esc(stamp(n.occurred))}</time></header>
            <h4>${esc(n.summary)}</h4>
            <p class="ehb-dim">${n.name ? `<i class="fa-solid fa-user" aria-hidden="true">
                </i> ${esc(n.name)} · ` : ''}${n.location ?
        `<i class="fa-solid fa-location-dot" aria-hidden="true"></i> ${esc(n.location)} · ` : ''}${esc(n.author)}</p>
            ${n.detail ? `<p>${esc(n.detail)}</p>` : ''}
            ${n.resolution ? `<p class="ehb-res"><i class="fa-solid fa-circle-check" aria-hidden="true">
                </i> ${esc(n.resolution)}</p>` : ''}
            <footer><button type="button" class="btn btn-sm btn-outline-secondary" data-act="edit">${esc(t('js_edit'))}</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-act="history">${esc(t('js_history'))}</button>
                    </footer>
            <div class="ehb-trail" hidden></div></article>`).join('') : `<p class="ehb-empty-sm">${esc(t('js_noincidents'))}</p>`;
    };
    const load = () => Api.listNotes(ctx.cfg.cmid).then((list) => {
        notes = list;
        draw();
    }).catch((e) => ctx.error(e));
    body.addEventListener('change', draw);
    body.addEventListener('click', async(e) => {
        const button = e.target.closest('[data-act]');
        if (!button) {
            return;
        }
        const card = button.closest('.ehb-inc');
        const note = notes.find((n) => n.id === parseInt(card.dataset.id, 10));
        if (button.dataset.act === 'edit') {
            openNoteForm(ctx, note, load);
        } else {
            const trail = card.querySelector('.ehb-trail');
            if (!trail.hidden) {
                trail.hidden = true;
                return;
            }
            const history = await Api.noteHistory(ctx.cfg.cmid, note.id);
            trail.innerHTML = history.map((h) => `<div><time>${esc(stamp(h.time))}</time> <strong>${esc(h.actor)}</strong> ` +
                `${esc(t('js_audit_' + h.action))} <span class="ehb-dim">${esc(h.detail)}</span></div>`).join('');
            trail.hidden = false;
        }
    });
    load();
    modal(ctx.host, {
        title: t('js_incidents'), body, size: 'xl', closeLabel: t('js_close'),
        actions: [
            {label: t('js_close')},
            {label: t('js_newincident'), primary: true, close: false, onClick: () => {
                openNoteForm(ctx, {}, load);
                return false;
            }},
        ],
    });
};

/**
 * Opens the quiz settings.
 *
 * @param {Object} ctx Dashboard context.
 */
export const openSettings = (ctx) => {
    const {t} = ctx;
    const cfg = ctx.state.cfg;
    const choices = {
        ipmode: ['off', 'anychange', 'subnetchange'],
        screenmode: ['off', 'optional', 'required', 'enforced'],
        cameramode: ['off', 'optional', 'required'],
        liveview: ['off', 'on'],
        screenshots: ['off', 'on'],
        enabled: ['off', 'on'],
        notifyteachers: ['off', 'on'],
        sebcheck: ['off', 'on'],
    };
    const groups = [
        ['js_grp_general', ['enabled', 'interval', 'notifyteachers']],
        ['js_grp_presence', ['idlesecs', 'lostsecs', 'stucksecs', 'timelowsecs', 'fastpercent']],
        ['js_grp_integrity', ['tabswitchlimit', 'focuslimit', 'pastelimit', 'ipmode']],
        ['js_grp_screen', ['screenmode', 'screenshots', 'shotinterval', 'liveview', 'cameramode']],
        ['js_grp_device', ['sebcheck', 'batterylow', 'latencyms', 'lagms']],
    ];
    // Teachers choose what is monitored; how often and the thresholds are the site administrator's.
    const teacher = ['enabled', 'screenmode', 'screenshots', 'liveview', 'cameramode', 'ipmode', 'sebcheck', 'notifyteachers'];
    const shown = groups.map(([title, keys]) => [title, ctx.cfg.caps.siteconfig ? keys : keys.filter((k) => teacher.includes(k))])
        .filter(([, keys]) => keys.length);
    const control = (key) => {
        const id = `ehb-c-${key}`;
        if (choices[key]) {
            return `<select id="${id}" data-key="${key}" class="form-select form-select-sm">${choices[key].map((label, value) =>
                `<option value="${value}" ${Number(cfg[key]) === value ? 'selected' : ''}>${esc(t('opt_' + label))}</option>`)
                .join('')}</select>`;
        }
        return `<input id="${id}" data-key="${key}" type="number" class="form-control form-control-sm"
            value="${Number(cfg[key])}">`;
    };
    const body = dom(`<form class="ehb-form">${shown.map(([title, keys]) => `<fieldset class="ehb-fs">
        <legend>${esc(t(title))}</legend>${keys.map((key) =>
        `<div class="ehb-setting"><div><label for="ehb-c-${key}">${esc(t('cfg_' + key))}</label><div
            class="form-text">${esc(t('cfg_' + key + '_desc'))}</div>
                </div>${control(key)}</div>`).join('')}</fieldset>`).join('')}
        ${ctx.cfg.caps.siteconfig ? '' : `<p class="form-text">${esc(t('js_adminonly'))}</p>`}</form>`);
    modal(ctx.host, {
        title: t('js_settings'), body, size: 'lg', closeLabel: t('js_close'),
        actions: [
            {label: t('js_cancel')},
            {label: t('js_save'), primary: true, onClick: async(ctrl) => {
                const values = {};
                body.querySelectorAll('[data-key]').forEach((el) => {
                    values[el.dataset.key] = parseInt(el.value, 10) || 0;
                });
                ctrl.busy(true);
                try {
                    ctx.state.cfg = await Api.saveConfig(ctx.cfg.cmid, values);
                    ctx.toast(t('js_saved'), 'ok');
                } catch (e) {
                    ctrl.busy(false);
                    ctx.error(e);
                    return false;
                }
                return true;
            }},
        ],
    });
};

/**
 * Email form for the report.
 *
 * @param {Object} ctx Dashboard context.
 * @param {boolean} anonymise Default for hiding names.
 */
const openEmail = (ctx, anonymise) => {
    const {t} = ctx;
    const body = dom(`<form class="ehb-form">
        ${row(
            'ehb-e-to',
            t('js_emailto'),
            '<textarea id="ehb-e-to" class="form-control" rows="2" '
                + 'placeholder="support@example.org, management@example.org"></textarea>',
            t('js_emailto_help')
        )}
        ${row('ehb-e-msg', t('js_emailmsg'), '<textarea id="ehb-e-msg" class="form-control" rows="3"></textarea>')}
        <div class="form-check"><input class="form-check-input" type="checkbox" id="ehb-e-anon" ${anonymise ? 'checked' : ''}>
        <label class="form-check-label" for="ehb-e-anon">${esc(t('js_anonymise'))}</label></div></form>`);
    modal(ctx.host, {
        title: t('js_email'), body, closeLabel: t('js_close'),
        actions: [
            {label: t('js_cancel')},
            {label: t('js_send'), primary: true, onClick: async(ctrl) => {
                const to = body.querySelector('#ehb-e-to').value;
                if (!to.trim()) {
                    body.querySelector('#ehb-e-to').focus();
                    return false;
                }
                ctrl.busy(true);
                try {
                    const result = await Api.shareReport(ctx.cfg.cmid, 'email', {
                        to, message: body.querySelector('#ehb-e-msg').value, anonymise: body.querySelector('#ehb-e-anon').checked,
                    });
                    ctx.toast(t('js_emailsent', result.sent.length) + (result.failed.length ? ' · ' + t(
                        'js_emailfailed',
                        result.failed.join(', ')
                    ) : ''),
                        result.failed.length ? 'warn' : 'ok');
                } catch (e) {
                    ctrl.busy(false);
                    ctx.error(e);
                    return false;
                }
                return true;
            }},
        ],
    });
};

/**
 * Manager of read only share links.
 *
 * @param {Object} ctx Dashboard context.
 * @param {boolean} anonymise Default for hiding names.
 */
const openLinks = (ctx, anonymise) => {
    const {t} = ctx;
    const body = dom(`<div><p class="ehb-dim">${esc(t('js_links_help'))}</p>
        <div class="ehb-inc-tools"><select class="form-select form-select-sm" data-f="days">
            ${[1, 7, 14, 30, 90].map((d) => `<option
                value="${d}" ${d === 14 ? 'selected' : ''}>${esc(t('js_days', d))}</option>`).join('')}</select>
            <label class="form-check ehb-check"><input type="checkbox" class="form-check-input"
                data-f="anon" ${anonymise ? 'checked' : ''}> ${esc(t('js_anonymise'))}</label>
            <span class="ehb-grow"></span><button type="button" class="btn btn-sm btn-primary"
                data-act="create">${esc(t('js_createlink'))}</button></div>
        <div data-region="new"></div>
        <div data-region="list" class="ehb-links"></div></div>`);
    const load = () => Api.shareReport(ctx.cfg.cmid, 'list').then((list) => {
        body.querySelector('[data-region="list"]').innerHTML = list.length ? list.map((l) => `<div
            class="ehb-link ${l.active ? '' : 'is-off'}">
            <span class="ehb-dim ehb-grow">${esc(stamp(l.created))} · ${esc(l.by)} · ${esc(t(
                'js_views',
                l.views
            ))}${l.anonymise ? ' · ' + esc(t('js_anonymous')) : ''}${l.expires ? ' · ' + esc(t(
                'js_expires',
                stamp(l.expires)
            )) : ''}</span>
            ${l.active ? `<button type="button" class="btn btn-sm btn-outline-danger" data-act="revoke"
                data-id="${l.id}">${esc(t('js_revoke'))}</button>` :
        `<span class="ehb-pill">${esc(t('js_inactive'))}</span>`}</div>`).join('') : `<p
            class="ehb-empty-sm">${esc(t('js_nolinks'))}</p>`;
    }).catch((e) => ctx.error(e));
    body.addEventListener('click', async(e) => {
        const button = e.target.closest('[data-act]');
        if (!button) {
            return;
        }
        try {
            if (button.dataset.act === 'create') {
                const link = await Api.shareReport(ctx.cfg.cmid, 'create_link', {
                    anonymise: body.querySelector('[data-f="anon"]').checked, days: parseInt(
                        body.querySelector('[data-f="days"]').value,
                        10
                    ),
                });
                // Only a hash is stored, so this is the one time the address can be shown.
                body.querySelector('[data-region="new"]').innerHTML = `<p class="mb-1">${esc(t('js_links_once'))}</p>
                    <div class="ehb-link"><input class="form-control form-control-sm" readonly value="${esc(link.url)}"
                        aria-label="${esc(t('js_links'))}">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-act="copy"
                        data-url="${esc(link.url)}">${esc(t('js_copy'))}</button></div>`;
            } else if (button.dataset.act === 'revoke') {
                await Api.shareReport(ctx.cfg.cmid, 'revoke', {id: parseInt(button.dataset.id, 10)});
            } else if (button.dataset.act === 'copy') {
                ctx.toast(await copyText(button.dataset.url) ? t('js_copied') : t('js_copyfail'), 'ok');
                return;
            }
            load();
        } catch (err) {
            ctx.error(err);
        }
    });
    load();
    modal(ctx.host, {title: t('js_links'), body, size: 'lg', closeLabel: t('js_close'), actions: [{label: t('js_close')}]});
};

/**
 * Opens the exam report, with sharing.
 *
 * @param {Object} ctx Dashboard context.
 */
export const openReport = (ctx) => {
    const {t} = ctx;
    const body = dom(`<div class="ehb-report-wrap">
        <div class="ehb-report-tools">
            <label class="form-check ehb-check"><input type="checkbox" class="form-check-input"
                data-f="anon"> ${esc(t('js_anonymise'))}</label>
            <span class="ehb-grow"></span>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-act="copy"><i class="fa-regular fa-copy"
                aria-hidden="true"></i> ${esc(t('js_copymd'))}</button>
            <a class="btn btn-sm btn-outline-secondary" data-act="md" href="#"><i class="fa-solid fa-download" aria-hidden="true">
                </i> .md</a>
            <a class="btn btn-sm btn-outline-secondary" data-act="html" href="#"><i class="fa-solid fa-download" aria-hidden="true">
                </i> .html</a>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-act="print"><i class="fa-solid fa-print"
                aria-hidden="true"></i> ${esc(t('js_print'))}</button>
            ${ctx.cfg.caps.share ? `<button type="button" class="btn btn-sm btn-outline-secondary" data-act="email"><i
                class="fa-regular fa-envelope" aria-hidden="true"></i> ${esc(t('js_email'))}</button>
            <button type="button" class="btn btn-sm btn-primary" data-act="links"><i class="fa-solid fa-link" aria-hidden="true">
                </i> ${esc(t('js_links'))}</button>` : ''}
        </div>
        <div class="ehb-report" data-region="report"><p class="ehb-dim">…</p></div></div>`);
    let current = null;
    const anon = () => body.querySelector('[data-f="anon"]').checked;
    const exportUrl = (format) => `${ctx.cfg.urls.export}&type=report&format=${format}${anon() ? '&anon=1' : ''}`;
    const load = async() => {
        try {
            current = await Api.getReport(ctx.cfg.cmid, anon());
            body.querySelector('[data-region="report"]').innerHTML = current.html;
            body.querySelector('[data-act="md"]').href = exportUrl('md');
            body.querySelector('[data-act="html"]').href = exportUrl('html');
        } catch (e) {
            ctx.error(e);
        }
    };
    body.querySelector('[data-f="anon"]').addEventListener('change', load);
    body.addEventListener('click', async(e) => {
        const button = e.target.closest('[data-act]');
        if (!button || !current) {
            return;
        }
        const act = button.dataset.act;
        if (act === 'copy') {
            ctx.toast(await copyText(current.markdown) ? t('js_copied') : t('js_copyfail'), 'ok');
        } else if (act === 'print') {
            const w = window.open('', '_blank');
            if (w) {
                w.document.write(`<!DOCTYPE html><title>${esc(ctx.cfg.name)}</title>
                    <style>body{font:14px system-ui;margin:24px}</style>${current.html}`);
                w.document.close();
                w.focus();
                w.print();
            }
        } else if (act === 'email') {
            openEmail(ctx, anon());
        } else if (act === 'links') {
            openLinks(ctx, anon());
        }
    });
    load();
    modal(ctx.host, {title: t('js_report'), body, size: 'xl', closeLabel: t('js_close'), actions: [{label: t('js_close')}]});
};

/**
 * Keyboard shortcut help.
 *
 * @param {Object} ctx Dashboard context.
 */
export const openHelp = (ctx) => {
    const {t} = ctx;
    const keys = [[
        'Ctrl/⌘ K',
        'js_palette'
    ], ['/', 'js_search'], ['1 2 3 4', 'js_views'], ['B', 'js_broadcast'], ['N', 'js_newincident'],
        ['R', 'js_report'], ['P', 'js_privacy'], ['M', 'js_sound'], ['F', 'js_fullscreen'], ['T', 'js_theme'], ['Esc', 'js_close']];
    modal(ctx.host, {
        title: t('js_shortcuts'), closeLabel: t('js_close'),
        body: `<dl class="ehb-keys">${keys.map(([k, label]) => `<dt><kbd>${esc(k)}</kbd></dt>
            <dd>${esc(t(label))}</dd>`).join('')}</dl>`,
        actions: [{label: t('js_close')}],
    });
};

/**
 * Shows a screenshot full size.
 *
 * @param {Object} ctx Dashboard context.
 * @param {Object} shot Screenshot.
 */
const openShot = (ctx, shot) => modal(ctx.host, {
    title: `${clock(shot.time)} · ${ctx.t('js_shot_' + shot.reason)}`, size: 'xl', closeLabel: ctx.t('js_close'),
    body: `<img class="ehb-shot-full" src="${esc(shot.url)}"
        alt="${esc(ctx.t('js_screens'))}">`, actions: [{label: ctx.t('js_close')}],
});

/**
 * The learner drawer.
 */
export class Drawer {
    /**
     * Creates the drawer.
     *
     * @param {Object} ctx Dashboard context.
     * @param {HTMLElement} el Drawer element.
     */
    constructor(ctx, el) {
        this.ctx = ctx;
        this.el = el;
        this.userid = 0;
        this.tab = 'overview';
        this.detail = null;
        this.routine = false;
        this.timer = null;
        el.addEventListener('click', (e) => this.onClick(e));
        el.addEventListener('input', (e) => {
            if (e.target.matches('[data-act="shotslide"]')) {
                this.showShot(parseInt(e.target.value, 10));
            }
        });
    }

    /**
     * Opens the drawer for a learner.
     *
     * @param {number} userid Learner.
     * @param {string} tab Tab to show.
     */
    open(userid, tab = 'overview') {
        if (this.userid !== userid) {
            this.stopLive();
            clearInterval(this.shotPlay);
            this.shotPlay = null;
            this.shotIndex = undefined;
        }
        this.userid = userid;
        this.tab = tab;
        this.detail = null;
        this.el.hidden = false;
        this.el.classList.add('is-open');
        this.draw();
        this.reload();
        clearInterval(this.timer);
        this.timer = setInterval(() => this.reload(), 15000);
    }

    /**
     * Closes the drawer.
     */
    close() {
        this.stopLive();
        clearInterval(this.timer);
        this.userid = 0;
        this.el.classList.remove('is-open');
        this.el.hidden = true;
        this.el.innerHTML = '';
    }

    /**
     * Starts watching the learner's shared screen live: a video straight from their browser, with a picture every
     * two seconds until the video runs, or instead of it when a network blocks video.
     */
    async startLive() {
        this.stopLive();
        const userid = this.userid;
        const cmid = this.ctx.cfg.cmid;
        const live = {userid, src: '', time: 0, state: 'waiting', video: false, pc: null, timers: []};
        this.live = live;
        this.draw();
        const current = () => this.live === live;

        // Pictures: until the video runs, and as a fallback.
        const frames = async() => {
            if (!current() || live.video) {
                return;
            }
            try {
                const r = await Api.getLiveFrame(cmid, userid);
                if (!current()) {
                    return;
                }
                live.state = r.state;
                if (r.image) {
                    live.src = 'data:image/jpeg;base64,' + r.image;
                    live.time = r.time;
                }
                this.paintLive();
                if (r.state === 'off' || r.state === 'finished') {
                    this.stopLive();
                    this.draw();
                }
            } catch (e) {
                this.stopLive();
                this.draw();
                this.ctx.error(e);
            }
        };
        frames();
        live.timers.push(setInterval(frames, 2000));

        // Video.
        if (!window.RTCPeerConnection) {
            return;
        }
        let start;
        try {
            start = await Api.rtcViewer(cmid, userid, 'start');
        } catch (e) {
            return;
        }
        if (!current() || start.state !== 'started') {
            return;
        }
        const ice = JSON.parse(start.ice || '[]');
        const gen = start.gen;
        let answered = false;
        const signal = async() => {
            if (!current()) {
                return;
            }
            try {
                const r = await Api.rtcViewer(cmid, userid, 'poll');
                if (!current() || answered || r.state !== 'offered' || r.gen !== gen) {
                    return;
                }
                answered = true;
                const pc = new RTCPeerConnection({iceServers: ice});
                live.pc = pc;
                pc.addEventListener('track', (ev) => {
                    live.stream = ev.streams && ev.streams[0] ? ev.streams[0] : new MediaStream([ev.track]);
                    this.paintLive();
                });
                pc.addEventListener('connectionstatechange', () => {
                    live.video = pc.connectionState === 'connected';
                    if (['failed', 'disconnected', 'closed'].includes(pc.connectionState)) {
                        live.video = false;
                    }
                    this.paintLive();
                });
                await pc.setRemoteDescription(JSON.parse(r.offer));
                await pc.setLocalDescription(await pc.createAnswer());
                await new Promise((resolve) => {
                    if (pc.iceGatheringState === 'complete') {
                        resolve();
                        return;
                    }
                    pc.addEventListener('icegatheringstatechange', () => pc.iceGatheringState === 'complete' && resolve());
                    setTimeout(resolve, 4000);
                });
                if (current()) {
                    await Api.rtcViewer(cmid, userid, 'answer', JSON.stringify(pc.localDescription));
                }
            } catch (e) {
                answered = false;
            }
        };
        live.timers.push(setInterval(signal, 1500));
        // Keeps the learner's browser sending while the video runs.
        live.timers.push(setInterval(() => current() && live.video && Api.rtcViewer(cmid, userid, 'poll').catch(() => null), 5000));
    }

    /**
     * Stops the live view.
     */
    stopLive() {
        const live = this.live;
        this.live = null;
        if (!live) {
            return;
        }
        live.timers.forEach((id) => clearInterval(id));
        if (live.pc) {
            try {
                live.pc.close();
            } catch (e) {
                // Already closed.
            }
        }
        Api.rtcViewer(this.ctx.cfg.cmid, live.userid, 'stop').catch(() => null);
    }

    /**
     * Puts the live video, or the newest picture, on screen without redrawing the drawer.
     */
    paintLive() {
        const box = this.el.querySelector('[data-region="livebox"]');
        if (!box || !this.live) {
            return;
        }
        const {t} = this.ctx;
        const live = this.live;
        const frame = box.querySelector('.ehb-live-frame');
        if (live.video && live.stream) {
            let video = frame.querySelector('video');
            if (!video) {
                frame.innerHTML = '<video autoplay muted playsinline></video>';
                video = frame.querySelector('video');
            }
            if (video.srcObject !== live.stream) {
                video.srcObject = live.stream;
                video.play().catch(() => null);
            }
        } else if (live.src) {
            let img = frame.querySelector('img');
            if (!img) {
                frame.innerHTML = `<img data-region="liveimg" alt="${esc(t('js_live_title'))}">`;
                img = frame.querySelector('img');
            }
            img.src = live.src;
        } else {
            frame.innerHTML = `<div class="ehb-live-wait">${esc(t('js_live_' + live.state))}</div>`;
        }
        box.querySelector('[data-region="livemeta"]').textContent = live.video ? t('js_live_video')
            : (live.time && live.state === 'live' ? `${t('js_live_pictures')} · ${clock(live.time)}` : t('js_live_' + live.state));
    }

    /**
     * Loads the detail of the learner.
     *
     * @returns {Promise}
     */
    async reload() {
        if (!this.userid) {
            return;
        }
        const id = this.userid;
        try {
            const detail = await Api.getSession(this.ctx.cfg.cmid, id);
            if (id === this.userid) {
                this.detail = detail;
                this.draw();
            }
        } catch (e) {
            this.ctx.error(e);
        }
    }

    /**
     * Called after every poll so the header stays live.
     */
    refresh() {
        if (this.userid) {
            this.draw();
        }
    }

    /**
     * Draws the drawer.
     */
    draw() {
        const {ctx} = this;
        const {t} = ctx;
        const s = ctx.sessionByUser(this.userid);
        if (!s) {
            this.el.innerHTML = `<div class="ehb-drawer-head"><button class="ehb-iconbtn" data-act="close"
                aria-label="${esc(t('js_close'))}"><i class="fa-solid fa-xmark"></i></button></div><p
                    class="ehb-empty-sm">${esc(t('js_gone'))}</p>`;
            return;
        }
        if (this.tab !== 'screens' && this.live) {
            this.stopLive();
        }
        const scroll = this.el.querySelector('.ehb-drawer-body');
        const top = scroll ? scroll.scrollTop : 0;
        const caps = ctx.cfg.caps;
        const tabs = [['overview', 'fa-gauge-high'], ['timeline', 'fa-timeline']];
        if (caps.viewscreens) {
            tabs.push(['screens', 'fa-camera']);
        }
        tabs.push(['controls', 'fa-sliders']);
        if (caps.annotate) {
            tabs.push(['notes', 'fa-clipboard-list']);
        }
        // The live picture or video survives a redraw, so it does not flicker.
        const keep = this.el.querySelector('.ehb-live-frame > *');
        this.el.innerHTML = `<div class="ehb-drawer-head ehb-st-${esc(s.status)}">
            ${avatar(s, 48)}<div class="ehb-drawer-title"><h2>${esc(s.name)}</h2>
            <span class="ehb-chip-status ehb-st-${esc(s.status)}"><i class="fa-solid ${STATUS_ICON[s.status] || 'fa-circle'}"
                aria-hidden="true"></i> ${esc(t('status_' + s.status))}</span>
            ${s.blocked ? `<span class="ehb-pill ehb-pill-stop"><i class="fa-solid fa-hand" aria-hidden="true">
                </i> ${esc(t('js_blocked'))}</span>` :
        (s.locked ? `<span class="ehb-pill ehb-pill-stop"><i class="fa-solid fa-lock" aria-hidden="true">
            </i> ${esc(t('js_locked'))}</span>` : '')}</div>
            <button type="button" class="ehb-iconbtn" data-act="close" aria-label="${esc(t('js_close'))}"><i
                class="fa-solid fa-xmark" aria-hidden="true"></i></button></div>
            <div class="ehb-drawer-tabs" role="tablist">${tabs.map(([name, icon]) => `<button type="button" role="tab"
                class="ehb-tab ${name === this.tab ? 'is-active' : ''}"
                data-tab="${name}" aria-selected="${name === this.tab}"><i class="fa-solid ${icon}" aria-hidden="true">
                    </i> ${esc(t('js_tab_' + name))}</button>`).join('')}</div>
            <div class="ehb-drawer-body">${this['tab_' + this.tab](s)}</div>`;
        const frame = this.el.querySelector('.ehb-live-frame');
        if (frame && keep) {
            frame.appendChild(keep);
        }
        if (this.live) {
            this.paintLive();
        }
        this.el.querySelector('.ehb-drawer-body').scrollTop = top;
    }

    /**
     * The overview tab.
     *
     * @param {Object} s Session.
     * @returns {string}
     */
    tab_overview(s) {
        const {t} = this.ctx;
        const d = this.detail || {};
        const left = s.deadline ? s.deadline - this.ctx.now() : null;
        const fact = (label, value, cls = '') => `<div class="ehb-fact ${cls}"><dt>${esc(label)}</dt><dd>${value}</dd></div>`;
        const dev = [s.platform, s.form].filter(Boolean).join(' · ');
        const alerts = (d.alerts || []).map((a) => this.alertRow(a)).join('');
        const battery = s.battery >= 0 ? `${s.battery}%${s.charging === 1 ? ' ⚡' : ''}` : '–';
        const net = [s.nettype, s.latency ? `${s.latency} ms` : ''].filter(Boolean).join(' · ') || '–';
        const camLabels = ['', 'js_cam_live', 'js_cam_denied', 'js_cam_none', 'js_cam_ended'];
        const sebMissing = !s.seb && this.ctx.sebRequired();
        return `<div class="ehb-ov-top">
            <div class="ehb-ov-ring"
                style="color:var(--ehb-${s.progress >= 66 ? 'ok' : 'accent'})">${ring(s.progress, 64)}<b>${s.progress}%</b>
                <small>${s.answered}/${s.total || '?'}</small></div>
            <div class="ehb-ov-ring"
                style="color:var(--ehb-${s.risk >= 30 ? 'crit' : (s.risk >= 12 ? 'warn' : 'ok')})">${ring(
                    Math.min(100, s.risk * 2),
                    64
                )}<b>${s.risk}</b><small>${esc(t('js_risk'))}</small></div>
            <div class="ehb-ov-time"><b data-left="${s.deadline || ''}">${esc(fmtDur(left))}</b>
                <small>${esc(t('js_timeleft'))}</small></div></div>
            ${alerts ? `<h3 class="ehb-h3">${esc(t('js_alerts'))}</h3><div class="ehb-alert-list">${alerts}</div>` : ''}
            <h3 class="ehb-h3">${esc(t('js_connection'))}</h3>
            <dl class="ehb-facts">
            ${fact(t('js_lastbeat'), esc(ago(this.ctx.now() - s.lastbeat)) + ' ' + esc(t('js_ago')))}
            ${fact(t('js_ip'), esc(s.ip) + (s.ipchanges ? ` <span
                class="ehb-pill ehb-pill-warn">${s.ipchanges}×</span>` : '') + (d.firstip && d.firstip !== s.ip ? `<div
                    class="ehb-dim">${esc(t('js_firstip'))}: ${esc(d.firstip)}</div>` : ''))}
            ${fact(t('js_net'), esc(net), s.latency > 2000 ? 'is-warn' : '')}
            ${fact(t('js_pagenum'), s.page >= 9000 ? esc(t('js_summarypage')) : String(s.page + 1))}</dl>
            <h3 class="ehb-h3">${esc(t('js_device'))}</h3>
            <dl class="ehb-facts">
            ${fact('SEB', s.seb ? `<i class="fa-solid fa-shield-halved" aria-hidden="true">
                </i> ${esc(s.sebver || '✓')}` : (sebMissing ? `<b
                    class="ehb-text-crit">${esc(t('js_seb_missing'))}</b>` : esc(t('js_seb_no'))), sebMissing ? 'is-crit' : '')}
            ${fact(t('js_env'), s.byod === -1 ? '–' : esc(t(s.byod === 1 ? 'js_byod' : 'js_lab')))}
            ${fact(t('js_platform'), esc(dev || '–'))}
            ${fact(t('js_browser'), esc(s.ua || '–'))}
            ${fact(
                t('js_battery'),
                esc(battery),
                s.battery >= 0 && s.charging !== 1 && s.battery <= (this.ctx.state.cfg.batterylow || 20) ? 'is-warn' : ''
            )}
            ${fact(t('js_camera'), camLabels[s.cam] ? esc(t(camLabels[s.cam])) : '–', s.cam >= 2 ? 'is-warn' : '')}
            ${fact(t('js_screenshare'), esc(t('js_screen_' + s.screen)), s.screen === 3 ? 'is-warn' : '')}</dl>
            <h3 class="ehb-h3">${esc(t('js_behaviour'))}</h3>
            <dl class="ehb-facts">
            ${fact(t('js_tabswitches'), String(s.tabswitches))}${fact(t('js_focuslosses'), String(s.focuslosses))}
            ${fact(t('js_copypaste'), `${s.copies} / ${s.pastes}`)}${fact(t('js_reloads'), String(s.reloads))}
            ${fact(t('js_restarts'), String(s.restarts))}${fact(t('js_started'), esc(stamp(s.started)))}</dl>`;
    }

    /**
     * One alert with its buttons.
     *
     * @param {Object} a Alert.
     * @returns {string}
     */
    alertRow(a) {
        const {t} = this.ctx;
        return `<div class="ehb-alert ehb-sev-${a.severity}" data-alert="${a.id}"><i
            class="fa-solid ${ALERT_ICONS[a.type] || 'fa-bell'}" aria-hidden="true"></i>
            <div><strong>${esc(t('alert_' + a.type))}</strong>${a.count > 1 ? ` <span class="ehb-pill">×${a.count}</span>` : ''}
            <div class="ehb-dim">${esc(t('alerthelp_' + a.type))}</div></div>
            <div class="ehb-alert-btns">${a.status === 0 ? `<button class="btn btn-sm btn-outline-secondary" data-act="ack"
                data-id="${a.id}">${esc(t('js_ack'))}</button>` : ''}
            <button class="btn btn-sm btn-outline-secondary" data-act="resolve" data-id="${a.id}">${esc(t('js_resolve'))}</button>
                </div></div>`;
    }

    /**
     * The timeline tab.
     *
     * @returns {string}
     */
    tab_timeline() {
        const {t} = this.ctx;
        const all = ((this.detail || {}).events || []).slice().reverse();
        const events = all.filter((e) => this.routine || !ROUTINE.includes(e.type));
        return `<label class="form-check ehb-check"><input type="checkbox" class="form-check-input"
            data-act="routine" ${this.routine ? 'checked' : ''}> ${esc(t('js_routine'))}</label>
            <ol class="ehb-timeline">${events.map((e) => `<li class="ehb-sev-${e.severity}"><i
                class="fa-solid ${EVENT_ICONS[e.type] || 'fa-circle'}" aria-hidden="true"></i>
            <div><strong>${esc(t('event_' + e.type))}</strong>${e.detail ? ` <span class="ehb-dim">${esc(e.detail)}</span>` : ''}
            ${e.actor ? `<span class="ehb-pill">${esc(e.actor)}</span>` : ''}</div><time>${esc(clock(e.time))}</time>
                </li>`).join('') || `<li class="ehb-empty-sm">${esc(t('js_noevents'))}</li>`}</ol>`;
    }

    /**
     * The screens tab: screen sharing state, asking to share, live view and the screenshot timeline.
     *
     * @param {Object} s Session.
     * @returns {string}
     */
    tab_screens(s) {
        const {t} = this.ctx;
        const cfg = this.ctx.state.cfg || {};
        const shots = (this.detail || {}).screens || [];
        const sharing = s && s.screen === 2;
        const live = this.live && this.live.userid === this.userid ? this.live : null;
        const canlive = Number(cfg.liveview) > 0;
        const status = `<div class="ehb-screen-status ${sharing ? 'is-on' : ''}"><i class="fa-solid fa-display" aria-hidden="true">
            </i>
            <strong>${esc(t('js_screenshare'))}:</strong> ${esc(t('js_screen_' + Math.max(0, Math.min(4, s ? s.screen : 0))))}
            ${Number(cfg.screenmode) > 0 ? '' : `<span class="ehb-dim">· ${esc(t('js_screen_offquiz'))}</span>`}</div>`;
        const tools = `<div class="ehb-inc-tools">
            ${sharing ? '' : `<button type="button" class="btn btn-sm btn-primary" data-act="askscreen"><i
                class="fa-solid fa-display"
                aria-hidden="true"></i> ${esc(t('js_askscreen'))}</button>`}
            ${canlive ? `<button type="button" class="btn btn-sm ${live ? 'btn-danger' : 'btn-outline-primary'}" data-act="live"
                ${!sharing && !live ? 'disabled' : ''}><i class="fa-solid ${live ? 'fa-stop' : 'fa-video'}" aria-hidden="true"></i>
                ${esc(t(live ? 'js_live_stop' : 'js_live_start'))}</button>` : ''}
            ${Number(cfg.screenshots) > 0 ? `<button type="button" class="btn btn-sm btn-outline-secondary" data-act="snapshot"
                ${sharing ? '' : 'disabled'}><i class="fa-solid fa-camera" aria-hidden="true">
                    </i> ${esc(t('js_snapshot'))}</button>` : ''}
            ${this.ctx.cfg.urls.gallery ? `<a class="btn btn-sm btn-link" target="_blank" rel="noopener"
                href="${esc(this.ctx.cfg.urls.gallery)}&user=${this.userid}">${esc(t('js_allshots'))}</a>` : ''}</div>`;
        const livebox = !live ? '' : `<div class="ehb-live" data-region="livebox"><div class="ehb-live-frame"></div>
            <div class="ehb-live-meta"><span class="ehb-dot ehb-dot-live"></span> <span data-region="livemeta"></span></div></div>`;
        const last = shots.length - 1;
        const pick = this.shotIndex === undefined || this.shotIndex > last ? last : this.shotIndex;
        const slider = !shots.length ? `<p class="ehb-empty-sm">${esc(t('js_noshots'))}</p>` : `<div class="ehb-shotview">
            <button type="button" class="ehb-shotview-img" data-act="shot" data-i="${pick}"><img src="${esc(shots[pick].url)}"
                alt="${esc(t('js_screens'))}"></button>
            <div class="ehb-shotview-bar">
                <button type="button" class="ehb-iconbtn ehb-small" data-act="shotstep" data-step="-1"
                    aria-label="${esc(t('js_prev'))}"><i class="fa-solid fa-backward-step" aria-hidden="true"></i></button>
                <button type="button" class="ehb-iconbtn ehb-small" data-act="shotplay" aria-label="${esc(t('js_play'))}"><i
                    class="fa-solid ${this.shotPlay ? 'fa-pause' : 'fa-play'}" aria-hidden="true"></i></button>
                <button type="button" class="ehb-iconbtn ehb-small" data-act="shotstep" data-step="1"
                    aria-label="${esc(t('js_next'))}"><i class="fa-solid fa-forward-step" aria-hidden="true"></i></button>
                <input type="range" class="form-range" min="0" max="${last}" value="${pick}" data-act="shotslide"
                    aria-label="${esc(t('js_shottimeline'))}">
                <span class="ehb-shotview-time" data-region="shottime">${esc(clock(shots[pick].time))} ·
                    ${esc(t('js_shot_' + shots[pick].reason))} · ${pick + 1} / ${shots.length}</span>
            </div></div>`;
        return status + tools + livebox + `<h3 class="ehb-h3">${esc(t('js_shottimeline'))}</h3>` + slider;
    }

    /**
     * Shows one screenshot of the timeline without redrawing the drawer.
     *
     * @param {number} index Position in the timeline.
     */
    showShot(index) {
        const shots = (this.detail || {}).screens || [];
        if (!shots.length) {
            return;
        }
        const {t} = this.ctx;
        const i = Math.max(0, Math.min(shots.length - 1, index));
        this.shotIndex = i;
        const view = this.el.querySelector('.ehb-shotview');
        if (!view) {
            return;
        }
        view.querySelector('img').src = shots[i].url;
        view.querySelector('.ehb-shotview-img').dataset.i = i;
        view.querySelector('input[type="range"]').value = i;
        view.querySelector('[data-region="shottime"]').textContent =
            `${clock(shots[i].time)} · ${t('js_shot_' + shots[i].reason)} · ${i + 1} / ${shots.length}`;
    }

    /**
     * The controls tab.
     *
     * @param {Object} s Session.
     * @returns {string}
     */
    tab_controls(s) {
        const {ctx} = this;
        const {t} = ctx;
        const caps = ctx.cfg.caps;
        const d = this.detail || {};
        const o = d.override;
        const urls = ctx.cfg.urls;
        const base = urls.quiz.replace(/\/mod\/quiz\/view\.php.*$/, '');
        let html = '';
        if (caps.message) {
            html += `<h3 class="ehb-h3">${esc(t('js_comms'))}</h3><div class="ehb-btnrow">
                <button type="button" class="btn btn-sm btn-primary" data-act="message"><i class="fa-solid fa-paper-plane"
                    aria-hidden="true"></i> ${esc(t('js_message'))}</button>
                ${s.blocked ? '' : `<button type="button" class="btn btn-sm ${s.locked ? 'btn-warning' : 'btn-outline-secondary'}"
                    data-act="${s.locked ? 'unlock' : 'lock'}">
                <i class="fa-solid ${s.locked ? 'fa-lock-open' : 'fa-lock'}" aria-hidden="true">
                    </i> ${esc(t(s.locked ? 'js_unlock' : 'js_lock'))}</button>`}</div>`;
        }
        if (caps.override) {
            html += `<h3 class="ehb-h3">${esc(t('js_time'))}</h3>
                ${o ? `<p class="ehb-dim"><i class="fa-solid fa-sliders" aria-hidden="true">
                    </i> ${esc(t('js_hasoverride'))}${o.timelimit ? ' · ' + esc(fmtDur(o.timelimit)) : ''}</p>` : ''}
                <div class="ehb-btnrow">${[5, 10, 15, 30].map((m) => `<button type="button"
                    class="btn btn-sm btn-outline-secondary" data-act="extend"
                    data-min="${m}">+${m} ${esc(t('js_min'))}</button>`).join('')}
                <span class="ehb-inline"><input type="number" min="1" max="600" class="form-control form-control-sm" id="ehb-ext"
                    placeholder="${esc(t('js_min'))}" aria-label="${esc(t('js_min'))}">
                <button type="button" class="btn btn-sm btn-primary" data-act="extend"
                    data-custom="1">${esc(t('js_apply'))}</button></span></div>`;
            if (ctx.cfg.roles.length) {
                html += `<h3 class="ehb-h3">${esc(t('js_roles'))}</h3><div class="ehb-btnrow">${(d.roles || []).map((r) => `<button
                    type="button" class="btn btn-sm ${r.has ? 'btn-success' : 'btn-outline-secondary'}"
                    data-act="role" data-id="${r.id}" data-has="${r.has ? 1 : 0}"><i
                        class="fa-solid ${r.has ? 'fa-user-check' : 'fa-user-plus'}" aria-hidden="true">
                            </i> ${esc(r.name)}</button>`).join('')}</div>`;
            }
        }
        html += `<h3 class="ehb-h3">${esc(t('js_moodlelinks'))}</h3><div class="ehb-links-grid">
            <a href="${esc(base)}/mod/quiz/review.php?attempt=${s.attemptid}" target="_blank" rel="noopener"><i
                class="fa-solid fa-magnifying-glass-chart" aria-hidden="true"></i> ${esc(t('js_review'))}</a>
            <a href="${esc(base)}/user/view.php?id=${s.userid}" target="_blank" rel="noopener"><i class="fa-regular fa-id-card"
                aria-hidden="true"></i> ${esc(t('js_profile'))}</a>
            <a href="${esc(urls.overrides)}" target="_blank" rel="noopener"><i class="fa-solid fa-sliders" aria-hidden="true">
                </i> ${esc(t('js_coreoverrides'))}</a>
            <a href="${esc(urls.results)}" target="_blank" rel="noopener"><i class="fa-solid fa-table" aria-hidden="true">
                </i> ${esc(t('js_results'))}</a></div>`;
        if (caps.override) {
            html += `<h3 class="ehb-h3 ehb-danger-h">${esc(t('js_dangerzone'))}</h3><div class="ehb-btnrow">
                ${s.blocked ? `<button type="button" class="btn btn-sm btn-warning" data-act="unblock"><i
                    class="fa-solid fa-lock-open" aria-hidden="true"></i> ${esc(t('js_unblock'))}</button>` :
        `<button type="button" class="btn btn-sm btn-outline-danger" data-act="block"><i class="fa-solid fa-hand"
            aria-hidden="true"></i> ${esc(t('js_block'))}</button>`}
                <button type="button" class="btn btn-sm btn-outline-danger" data-act="forcesubmit"><i class="fa-solid fa-gavel"
                    aria-hidden="true"></i> ${esc(t('js_forcesubmit'))}</button></div>`;
        }
        return html;
    }

    /**
     * The notes tab.
     *
     * @param {Object} s Session.
     * @returns {string}
     */
    tab_notes(s) {
        const {t} = this.ctx;
        const notes = this.ctx.notesFor(s.userid);
        return `<div class="ehb-inc-tools"><button type="button" class="btn btn-sm btn-primary" data-act="newnote"><i
            class="fa-solid fa-plus" aria-hidden="true"></i> ${esc(t('js_newincident'))}</button></div>
            ${notes.map((n) => `<article class="ehb-inc ehb-sev-${n.severity}"><header><span
                class="ehb-pill ehb-st-${n.status}">${esc(t('notestatus_' + n.status))}</span>
            <span class="ehb-pill">${esc(t('cat_' + n.category))}</span>${n.showstopper ? `<span
                class="ehb-pill ehb-pill-stop">${esc(t('js_showstopper'))}</span>` : ''}
            <span class="ehb-grow"></span><time>${esc(stamp(n.occurred))}</time></header><h4>${esc(n.summary)}</h4>
            ${n.resolution ? `<p class="ehb-res">${esc(n.resolution)}</p>` : ''}
            <footer><button type="button" class="btn btn-sm btn-outline-secondary" data-act="editnote"
                data-id="${n.id}">${esc(t('js_edit'))}</button></footer></article>`).join('') ||
            `<p class="ehb-empty-sm">${esc(t('js_noincidents'))}</p>`}`;
    }

    /**
     * Handles clicks inside the drawer.
     *
     * @param {Event} e Click.
     */
    async onClick(e) {
        const {ctx} = this;
        const {t} = ctx;
        const tab = e.target.closest('[data-tab]');
        if (tab) {
            this.tab = tab.dataset.tab;
            this.draw();
            return;
        }
        const el = e.target.closest('[data-act]');
        if (!el) {
            return;
        }
        const act = el.dataset.act;
        const run = async(name, params = {}) => {
            try {
                const r = await Api.action(ctx.cfg.cmid, name, [this.userid], params);
                ctx.refresh();
                this.reload();
                return r;
            } catch (err) {
                ctx.error(err);
                return null;
            }
        };
        if (act === 'close') {
            this.close();
        } else if (act === 'routine') {
            this.routine = el.checked;
            this.draw();
        } else if (act === 'message') {
            openMessage(ctx, [this.userid]);
        } else if (act === 'lock') {
            if (await ctx.confirm(t('js_lock'), t('js_lock_confirm'), t('js_lock'))) {
                await run('lock', {message: ''});
            }
        } else if (act === 'unlock') {
            await run('unlock');
        } else if (act === 'block') {
            openBlock(ctx, ctx.sessionByUser(this.userid), () => this.reload());
        } else if (act === 'unblock') {
            if (await ctx.confirm(t('js_unblock'), t('js_unblock_confirm'), t('js_unblock'))) {
                await run('unblock');
            }
        } else if (act === 'extend') {
            const minutes = el.dataset.custom
                ? parseInt(this.el.querySelector('#ehb-ext').value, 10)
                : parseInt(el.dataset.min, 10);
            if (minutes > 0 && await run('extend_time', {seconds: minutes * 60})) {
                ctx.toast(t('js_extended', minutes), 'ok');
            }
        } else if (act === 'role') {
            await run(el.dataset.has === '1' ? 'revoke_role' : 'grant_role', {roleid: parseInt(el.dataset.id, 10)});
        } else if (act === 'forcesubmit') {
            if (await ctx.confirm(t('js_forcesubmit'), t('js_forcesubmit_confirm'), t('js_forcesubmit'), true)) {
                await run('force_submit');
            }
        } else if (act === 'snapshot') {
            if (await run('snapshot')) {
                ctx.toast(t('js_snapshot_asked'), 'ok');
            }
        } else if (act === 'live') {
            if (this.live) {
                this.stopLive();
                this.draw();
            } else {
                this.startLive();
            }
        } else if (act === 'askscreen') {
            if (await run('askscreen')) {
                ctx.toast(t('js_askscreen_sent'), 'ok');
            }
        } else if (act === 'shotstep') {
            this.showShot((this.shotIndex ?? ((this.detail || {}).screens || []).length - 1) + parseInt(el.dataset.step, 10));
        } else if (act === 'shotplay') {
            if (this.shotPlay) {
                clearInterval(this.shotPlay);
                this.shotPlay = null;
            } else {
                const shots = (this.detail || {}).screens || [];
                if ((this.shotIndex ?? shots.length - 1) >= shots.length - 1) {
                    this.showShot(0);
                }
                this.shotPlay = setInterval(() => {
                    const all = (this.detail || {}).screens || [];
                    if (!this.el.querySelector('.ehb-shotview') || this.shotIndex >= all.length - 1) {
                        clearInterval(this.shotPlay);
                        this.shotPlay = null;
                    } else {
                        this.showShot(this.shotIndex + 1);
                    }
                    const icon = this.el.querySelector('[data-act="shotplay"] i');
                    if (icon) {
                        icon.className = `fa-solid ${this.shotPlay ? 'fa-pause' : 'fa-play'}`;
                    }
                }, 700);
            }
            el.querySelector('i').className = `fa-solid ${this.shotPlay ? 'fa-pause' : 'fa-play'}`;
        } else if (act === 'shot') {
            openShot(ctx, this.detail.screens[parseInt(el.dataset.i, 10)]);
        } else if (act === 'ack' || act === 'resolve') {
            await run(act === 'ack' ? 'ack_alert' : 'resolve_alert', {alertid: parseInt(el.dataset.id, 10)});
        } else if (act === 'newnote') {
            openNoteForm(ctx, {userid: this.userid}, () => ctx.refresh());
        } else if (act === 'editnote') {
            openNoteForm(ctx, ctx.notesFor(this.userid).find((n) => n.id === parseInt(el.dataset.id, 10)), () => ctx.refresh());
        }
    }
}
