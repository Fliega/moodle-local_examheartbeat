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
 * The exam dashboard: live wall, table, swimlanes and device view with alerts, feed and commands.
 *
 * @module     local_examheartbeat/monitor
 * @copyright  2026 Fliega
 * @author     Fliega (https://github.com/Fliega)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable complexity, no-nested-ternary, promise/always-return */
import Notification from 'core/notification';
import * as Api from 'local_examheartbeat/api';
import {esc, fmtDur, ago, clock, makeT, dom, reconcile, modal, store, debounce} from 'local_examheartbeat/util';
import {Ecg} from 'local_examheartbeat/charts';
import {chime, notify, askPermission} from 'local_examheartbeat/sound';
import * as Panels from 'local_examheartbeat/panels';

const THEMES = ['dusk', 'dark', 'light', 'minimal', 'auto'];
const ACCENT_COLOURS = {
    coral: '#ff5a5f',
    blue: '#3b82f6',
    teal: '#14b8a6',
    violet: '#8b5cf6',
    amber: '#f59e0b',
    graphite: '#64748b'
};
const ACCENTS = ['coral', 'blue', 'teal', 'violet', 'amber', 'graphite'];
const STATUS_ORDER = {lost: 0, away: 1, idle: 2, active: 3, finished: 4};
const ROUTINE = ['page', 'focus', 'tabvisible', 'online', 'message_delivered', 'snapshot_taken'];
const CATEGORY_FOR_ALERT = {
    lost: 'connectivity', offline: 'connectivity', slownet: 'connectivity', batterylow: 'power', stalled: 'device',
    restarts: 'seb', sebmissing: 'seb', camera: 'camera', ipchanged: 'identity', uachanged: 'identity',
    concurrent: 'identity', helprequested: 'technical',
};

/**
 * Starts the dashboard.
 *
 * @param {Object} options Configuration from the server.
 */
export const init = (options) => {
    const root = document.querySelector('[data-region="root"]');
    if (!root) {
        return;
    }
    // The page puts the full settings in a data attribute, because they are too big for js_call_amd.
    let cfg = options || {};
    try {
        cfg = {...cfg, ...JSON.parse(root.dataset.config || '{}')};
    } catch (e) {
        Notification.exception(new Error('Exam Heartbeat could not read its settings.'));
        return;
    }
    const q = (name) => root.querySelector(`[data-region="${name}"]`);
    const t = makeT(cfg.strings || {});
    const regions = {
        stage: q('stage'), kpis: q('kpis'), alerts: q('alerts'), feed: q('feed'), modal: q('modal'), toasts: q('toasts'),
        palette: q('palette'), bulk: q('bulk'), filters: q('filters'), search: q('search'), bpm: q('bpm'), pill: q('livepill'),
        alertcount: q('alertcount'),
    };

    const state = {
        cfg: cfg.config, sessions: [], byUser: new Map(), alerts: [], events: [], kpis: {}, series: [], lastevent: 0, offset: 0,
        view: store.get('view', 'wall'), preset: 'live', search: '', sort: {key: 'attention', dir: 1}, selected: new Set(),
        feedPaused: false, seen: new Set(), first: true, sebRequired: false, notes: [], failures: 0, timer: null,
        sound: store.get('sound', false), privacy: store.get(
            'privacy',
            false
        ), theme: store.get('theme', 'light'), accent: store.get(
            'accent',
            'coral'
        ),
        density: store.get('density', 'cozy'),
    };

    const now = () => Date.now() / 1000 + state.offset;

    // Appearance: a theme and an accent colour, remembered per browser.
    if (!THEMES.includes(state.theme)) {
        state.theme = 'light';
    }
    if (!ACCENTS.includes(state.accent)) {
        state.accent = 'coral';
    }
    const media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: light)') : null;
    const applyAppearance = () => {
        const light = media && media.matches;
        root.dataset.theme = state.theme === 'auto' ? (light ? 'light' : 'dusk') : state.theme;
        root.dataset.accent = state.accent;
    };
    if (media && media.addEventListener) {
        media.addEventListener('change', applyAppearance);
    }

    const toast = (message, kind = 'ok') => {
        const node = dom(`<div class="ehb-toast ehb-toast-${esc(kind)}" role="status"><i
            class="fa-solid ${kind === 'err' ? 'fa-circle-xmark' :
            (kind === 'warn' ? 'fa-triangle-exclamation' : 'fa-circle-check')}" aria-hidden="true"></i> <span></span></div>`);
        node.querySelector('span').textContent = message;
        regions.toasts.appendChild(node);
        while (regions.toasts.children.length > 4) {
            regions.toasts.firstElementChild.remove();
        }
        setTimeout(() => node.remove(), kind === 'err' ? 9000 : 5000);
    };

    const confirm = (title, text, label, danger = false) => new Promise((resolve) => {
        let answered = false;
        modal(regions.modal, {
            title, body: `<p>${esc(text)}</p>`, size: 'sm', closeLabel: t('js_close'),
            onClose: () => {
                if (!answered) {
                    resolve(false);
                }
            },
            actions: [
                {label: t('js_cancel'), onClick: () => {
                    answered = true;
                    resolve(false);
                }},
                {label, primary: !danger, danger, onClick: () => {
                    answered = true;
                    resolve(true);
                }},
            ],
        });
    });

    const drawerEl = q('drawer');

    // The drawer, dialogs, toasts and command palette live in a layer at the end of the page, sized to the window,
    // so nothing in the page layout around the dashboard can squeeze or hide them.
    const portal = document.createElement('div');
    portal.className = 'ehb ehb-portal';
    [drawerEl, regions.modal, regions.toasts, regions.palette].forEach((el) => portal.appendChild(el));
    const placePortal = () => {
        const full = document.fullscreenElement;
        const host = full && (full === root || full.contains(root)) ? full : document.body;
        if (portal.parentNode !== host) {
            host.appendChild(portal);
        }
    };
    placePortal();
    document.addEventListener('fullscreenchange', placePortal);
    const mirror = () => {
        ['theme', 'accent', 'density'].forEach((k) => {
            if (root.dataset[k]) {
                portal.dataset[k] = root.dataset[k];
            }
        });
        portal.classList.toggle('is-private', root.classList.contains('is-private'));
    };
    new MutationObserver(mirror).observe(root, {attributes: true, attributeFilter: ['data-theme', 'data-accent', 'data-density',
        'class']});
    mirror();
    // Nearly half the window: about 660px on a 14 inch laptop, 860px on a full HD screen, at most 1100px,
    // never under 400px, and the full width on a phone.
    const sizeDrawer = () => {
        const w = window.innerWidth;
        drawerEl.style.width = `${Math.round(Math.min(w, Math.max(400, Math.min(1100, w * 0.45))))}px`;
    };
    sizeDrawer();
    window.addEventListener('resize', sizeDrawer);
    const ctx = {
        t, cfg, state, host: regions.modal, toast, confirm,
        now, sessions: () => state.sessions, sessionByUser: (id) => state.byUser.get(id),
        liveCount: () => state.sessions.filter((s) => s.status !== 'finished').length,
        sebRequired: () => state.sebRequired,
        notesFor: (userid) => state.notes.filter((n) => n.userid === userid),
        error: (e) => {
            if (e && e.errorcode === 'nosuchsession') {
                toast(t('js_gone'), 'warn');
            } else {
                toast((e && (e.message || e.error)) || String(e), 'err');
            }
        },
        refresh: () => {
            poll(true);
            loadNotes();
        },
    };
    const drawer = new Panels.Drawer(ctx, drawerEl);

    // Helpers about learners.
    const deviceIssue = (s) => {
        const c = state.cfg;
        return (s.battery >= 0 && s.charging !== 1 && s.battery <= c.batterylow) || s.latency >= c.latencyms ||
            s.lag >= c.lagms || (c.cameramode > 0 && s.cam >= 2) || (state.sebRequired && !s.seb && c.sebcheck === 1);
    };
    const matches = (s) => {
        const p = state.preset;
        if (p === 'live' && s.status === 'finished') {
            return false;
        }
        if (p === 'lost' || p === 'idle' || p === 'away' || p === 'finished') {
            if (s.status !== p) {
                return false;
            }
        }
        if (p === 'attention' && !(s.maxsev >= 2 || s.status === 'lost')) {
            return false;
        }
        if (p === 'device' && !deviceIssue(s)) {
            return false;
        }
        if (p === 'locked' && !s.locked) {
            return false;
        }
        if (p === 'override' && !s.override) {
            return false;
        }
        if (state.search) {
            const hay = `${s.name} ${s.ip} ${s.ua} ${s.platform}`.toLowerCase();
            return state.search.toLowerCase().split(/\s+/).every((w) => hay.includes(w));
        }
        return true;
    };
    const sorters = {
        attention: (a, b) => (b.maxsev - a.maxsev)
            || (STATUS_ORDER[a.status] - STATUS_ORDER[b.status])
            || (b.risk - a.risk)
            || a.name.localeCompare(b.name),
        name: (a, b) => a.name.localeCompare(b.name),
        status: (a, b) => STATUS_ORDER[a.status] - STATUS_ORDER[b.status],
        progress: (a, b) => a.progress - b.progress,
        left: (a, b) => (a.deadline || 9e12) - (b.deadline || 9e12),
        beat: (a, b) => a.lastbeat - b.lastbeat,
        alerts: (a, b) => b.alerts - a.alerts,
        risk: (a, b) => b.risk - a.risk,
        ip: (a, b) => a.ip.localeCompare(b.ip),
    };
    const visible = () => state.sessions.filter(matches).sort((a, b) => sorters[state.sort.key](a, b) * state.sort.dir);

    // Icons shown on a tile.
    const icons = (s) => {
        const c = state.cfg;
        const out = [];
        const add = (icon, cls, title) => out.push(`<i class="fa-solid ${icon} ${cls}" title="${esc(title)}"
            aria-label="${esc(title)}"></i>`);
        if (s.blocked) {
            add('fa-hand', 'is-crit', t('js_blocked'));
        } else if (s.locked) {
            add('fa-lock', 'is-warn', t('js_locked'));
        }
        if (s.seb) {
            add('fa-shield-halved', 'is-ok', `SEB ${s.sebver}`);
        } else if (state.sebRequired) {
            add('fa-shield-halved', 'is-crit', t('js_seb_missing'));
        }
        if (s.form && s.form !== 'desktop') {
            add(s.form === 'phone' ? 'fa-mobile-screen' : 'fa-tablet-screen-button', 'is-dim', `${s.platform} ${s.form}`);
        }
        if (s.byod === 1) {
            add('fa-laptop-house', 'is-dim', t('js_byod'));
        }
        if (s.battery >= 0) {
            const low = s.charging !== 1 && s.battery <= c.batterylow;
            const level = s.battery > 85
                ? 'full'
                : (s.battery > 60 ? 'three-quarters' : (s.battery > 35 ? 'half' : (s.battery > 12 ? 'quarter' : 'empty')));
            add(
                s.charging === 1 ? 'fa-bolt' : `fa-battery-${level}`,
                low ? (s.battery <= c.batterylow / 2 ? 'is-crit' : 'is-warn') : 'is-dim',
                `${s.battery}%`
            );
        }
        if (s.latency > 0) {
            add(
                'fa-wifi',
                s.latency >= 2 * c.latencyms ? 'is-crit' : (s.latency >= c.latencyms ? 'is-warn' : 'is-dim'),
                `${s.latency} ms ${s.nettype}`
            );
        }
        if (s.lag >= c.lagms) {
            add('fa-snowflake', 'is-warn', t('alert_stalled'));
        }
        if (c.cameramode > 0 && s.cam >= 2) {
            add('fa-video-slash', 'is-warn', t('alert_camera'));
        }
        if (s.screen === 2) {
            add('fa-display', 'is-ok', t('js_screen_2'));
        } else if (s.screen === 3 || s.screen === 4) {
            add('fa-display', 'is-warn', t('js_screen_' + s.screen));
        }
        if (s.override) {
            add('fa-sliders', 'is-dim', t('js_hasoverride'));
        }
        return out.join('');
    };

    const signature = (s) => JSON.stringify([
        s.status, s.maxsev, s.alerts, s.progress, s.risk, s.locked, s.blocked, s.override, s.seb,
        s.battery, s.charging, s.latency >= state.cfg.latencyms, s.cam, s.byod, s.name, s.screen, s.answered, s.total,
        state.selected.has(s.userid), s.lag >= state.cfg.lagms, s.form,
    ]);

    // The wall of tiles.
    const tileCreate = () => dom(`<article class="ehb-tile" tabindex="0" role="button">
        <label class="ehb-sel"><input type="checkbox" class="form-check-input" aria-label="${esc(t('js_select'))}"></label>
        <div class="ehb-tile-head"><span class="ehb-avatar"><span class="ehb-initials"></span></span>
            <div class="ehb-tile-id"><div class="ehb-name"></div><div class="ehb-tile-sub"></div></div><span class="ehb-alertbadge"
                hidden></span></div>
        <div class="ehb-progress"><span></span></div>
        <div class="ehb-tile-foot"><span class="ehb-left" title="${esc(t('js_timeleft'))}"></span><span class="ehb-icons"></span>
            </div></article>`);
    const tileUpdate = (node, s) => {
        const sig = signature(s);
        node.dataset.user = s.userid;
        node.dataset.beat = s.lastbeat;
        const left = node.querySelector('.ehb-left');
        left.dataset.left = s.deadline || '';
        if (node.dataset.sig === sig) {
            return;
        }
        node.dataset.sig = sig;
        const sev = s.maxsev ? 'ehb-sev-' + s.maxsev : '';
        node.className = `ehb-tile ehb-st-${s.status} ${sev} ${state.selected.has(s.userid) ? 'is-selected' : ''}`;
        node.querySelector('input').checked = state.selected.has(s.userid);
        const avatar = node.querySelector('.ehb-avatar');
        avatar.style.setProperty('--h', (s.userid * 47) % 360);
        node.querySelector('.ehb-initials').textContent = s.initials;
        node.querySelector('.ehb-name').textContent = s.name;
        node.querySelector('.ehb-tile-sub').innerHTML = `<span
            class="ehb-chip-status ehb-st-${esc(s.status)}">${esc(t('status_' + s.status))}</span> ` +
            `<span class="ehb-ago ehb-dim"></span>`;
        const badge = node.querySelector('.ehb-alertbadge');
        badge.hidden = !s.alerts;
        badge.textContent = s.alerts;
        badge.className = `ehb-alertbadge ehb-sev-${s.maxsev}`;
        node.querySelector('.ehb-progress span').style.width = `${s.progress}%`;
        node.querySelector('.ehb-progress').title = `${s.answered}/${s.total || '?'}`;
        node.querySelector('.ehb-icons').innerHTML = icons(s);
    };

    // The table.
    const columns = [
        ['name', 'js_col_name'], ['status', 'js_col_status'], ['progress', 'js_col_progress'], ['left', 'js_timeleft'],
        ['beat', 'js_lastbeat'], ['alerts', 'js_alerts'], ['risk', 'js_risk'], ['ip', 'js_ip'],
    ];
    const rowCreate = () => dom(`<tr tabindex="0"><td><input type="checkbox" class="form-check-input"
        aria-label="${esc(t('js_select'))}"></td>
        <td class="ehb-name"></td><td></td><td class="ehb-prog"></td><td class="ehb-left"></td><td class="ehb-ago"></td><td></td>
            <td></td><td></td><td class="ehb-icons"></td></tr>`);
    const rowUpdate = (node, s) => {
        node.dataset.user = s.userid;
        node.dataset.beat = s.lastbeat;
        node.querySelector('.ehb-left').dataset.left = s.deadline || '';
        const sig = signature(s) + s.ip;
        if (node.dataset.sig === sig) {
            return;
        }
        node.dataset.sig = sig;
        const sev = s.maxsev ? 'ehb-sev-' + s.maxsev : '';
        node.className = `ehb-st-${s.status} ${sev} ${state.selected.has(s.userid) ? 'is-selected' : ''}`;
        const cells = node.children;
        node.querySelector('input').checked = state.selected.has(s.userid);
        cells[1].textContent = s.name;
        cells[2].innerHTML = `<span class="ehb-chip-status ehb-st-${esc(s.status)}">${esc(t('status_' + s.status))}</span>`;
        cells[3].innerHTML = `<div class="ehb-progress"><span style="width:${s.progress}%"></span></div>
            <small>${s.answered}/${s.total || '?'}</small>`;
        cells[6].innerHTML = s.alerts ? `<span class="ehb-alertbadge ehb-sev-${s.maxsev}">${s.alerts}</span>` : '';
        cells[7].textContent = s.risk;
        cells[8].textContent = s.ip;
        cells[9].innerHTML = icons(s);
    };

    // The swimlanes.
    const drawLanes = (list) => {
        const end = now();
        const startMin = Math.min(...list.map((s) => s.started), end - 3600);
        const from = Math.max(startMin, end - 7200);
        const span = Math.max(60, end - from);
        const lanes = list.slice(0, 60).map((s) => {
            const mine = state.events.filter((e) => e.userid === s.userid && e.time >= from && !ROUTINE.includes(e.type));
            const ticks = mine.map((e) =>
                `<i class="ehb-tick ehb-sev-${e.severity}" style="left:${(((e.time - from) / span) * 100).toFixed(2)}%"
                    title="${esc(clock(e.time))} ${esc(t('event_' + e.type))}"></i>`).join('');
            return `<div class="ehb-lane ehb-st-${esc(s.status)}" data-user="${s.userid}" tabindex="0" role="button"><div
                class="ehb-lane-name ehb-name">${esc(s.name)}</div>
                <div class="ehb-lane-track">${ticks}<i class="ehb-now"></i></div></div>`;
        }).join('');
        regions.stage.innerHTML = `<div class="ehb-lanes"><div class="ehb-lane-scale"><span>${esc(clock(from))}</span>
            <span>${esc(clock(from + span / 2))}</span><span>${esc(clock(end))}</span></div>${lanes ||
            `<p class="ehb-empty-sm">${esc(t('js_nolearners'))}</p>`}</div>`;
    };

    // The device view.
    const bar = (label, value, total, cls = '') => `<div class="ehb-dbar ${cls}"><span>${esc(label)}</span><div><i
        style="width:${total ? (value * 100 / total).toFixed(1) : 0}%"></i></div><b>${value}</b></div>`;
    const drawDevices = () => {
        const live = state.sessions.filter((s) => s.status !== 'finished');
        const n = live.length;
        const count = (fn) => live.filter(fn).length;
        const platforms = {};
        live.forEach((s) => {
            const key = [s.platform || '?', s.form && s.form !== 'desktop' ? s.form : ''].filter(Boolean).join(' ');
            platforms[key] = (platforms[key] || 0) + 1;
        });
        const c = state.cfg;
        const card = (title, icon, body) => `<section class="ehb-dcard"><h3><i class="fa-solid ${icon}" aria-hidden="true">
            </i> ${esc(title)}</h3>${body}</section>`;
        const issues = live.filter(deviceIssue).sort((a, b) => sorters.attention(a, b));
        regions.stage.innerHTML = `<div class="ehb-devices">
            ${card(t('js_seb_title'), 'fa-shield-halved', bar(t('js_seb_yes'), count((s) => s.seb), n, 'ok') +
                bar(t('js_seb_no'), count((s) => !s.seb), n, state.sebRequired ? 'crit' : '') +
                `<p class="ehb-dim">${esc(t(state.sebRequired ? 'js_seb_required' : 'js_seb_notrequired'))}</p>`)}
            ${card(t('js_env_title'), 'fa-laptop-house', bar(t('js_lab'), count((s) => s.byod === 0), n) + bar(
                t('js_byod'),
                count((s) => s.byod === 1),
                n,
                'warn'
            ) +
                bar(t('js_unknown'), count((s) => s.byod === -1), n))}
            ${card(
                t('js_platform'),
                'fa-computer',
                Object.keys(platforms).sort((a, b) => platforms[b] - platforms[a]).slice(0, 7).map((k) => bar(
                    k,
                    platforms[k],
                    n
                )).join('')
            )}
            ${card(t('js_battery'), 'fa-battery-half', bar(
                '< ' + Math.round(c.batterylow / 2) + '%',
                count((s) => s.battery >= 0 && s.charging !== 1 && s.battery < c.batterylow / 2),
                n,
                'crit'
            ) +
                bar(
                    '< ' + c.batterylow + '%',
                    count((s) => s.battery >= c.batterylow / 2 && s.charging !== 1 && s.battery <= c.batterylow),
                    n,
                    'warn'
                ) +
                bar(
                    t('js_ok'),
                    count((s) => s.battery > c.batterylow || (s.battery >= 0 && s.charging === 1)),
                    n,
                    'ok'
                ) + bar(t('js_unknown'), count((s) => s.battery < 0), n))}
            ${card(t('js_net'), 'fa-wifi', bar(
                '< ' + c.latencyms + ' ms',
                count((s) => s.latency > 0 && s.latency < c.latencyms),
                n,
                'ok'
            ) +
                bar(
                    '≥ ' + c.latencyms + ' ms',
                    count((s) => s.latency >= c.latencyms && s.latency < 2 * c.latencyms),
                    n,
                    'warn'
                ) +
                bar(
                    '≥ ' + 2 * c.latencyms + ' ms',
                    count((s) => s.latency >= 2 * c.latencyms),
                    n,
                    'crit'
                ) + bar(t('js_unknown'), count((s) => s.latency === 0), n))}
            ${card(t('js_health'), 'fa-stethoscope', bar(
                t('alert_stalled'),
                count((s) => s.lag >= c.lagms),
                n,
                'warn'
            ) + bar(t('js_restarts'), count((s) => s.restarts > 0), n, 'warn') +
                bar(t('alert_camera'), count((s) => c.cameramode > 0 && s.cam >= 2), n, 'warn'))}
        </div>
        <h3 class="ehb-h3 ehb-pad">${esc(t('js_needsattention'))} <span class="badge text-bg-secondary">${issues.length}</span></h3>
        <div class="ehb-wall ehb-wall-compact" data-region="devwall"></div>`;
        const wall = regions.stage.querySelector('[data-region="devwall"]');
        reconcile(wall, issues, (s) => s.userid, tileCreate, tileUpdate);
    };

    // Rendering.
    let ecg = null;
    const renderStage = () => {
        const list = visible();
        const view = state.view;
        root.dataset.view = view;
        if (view === 'lanes') {
            drawLanes(list);
            return;
        }
        if (view === 'devices') {
            drawDevices(list);
            return;
        }
        if (view === 'wall') {
            let wall = regions.stage.querySelector('.ehb-wall:not(.ehb-wall-compact)');
            if (!wall) {
                regions.stage.innerHTML = '<div class="ehb-wall"></div>';
                wall = regions.stage.firstElementChild;
            }
            reconcile(wall, list, (s) => s.userid, tileCreate, tileUpdate);
            wall.classList.toggle('is-empty', !list.length);
            if (!list.length) {
                wall.innerHTML = `<p class="ehb-empty">${esc(t(state.sessions.length ? 'js_nomatch' : 'js_nolearners'))}</p>`;
            }
            return;
        }
        let body = regions.stage.querySelector('.ehb-table tbody');
        if (!body) {
            regions.stage.innerHTML = `<table class="ehb-table"><thead><tr><th></th>${columns.map(([key, label]) => `<th><button
                type="button" data-sort="${key}">${esc(t(label))}` +
                `<i class="fa-solid fa-sort" aria-hidden="true"></i></button></th>`).join('')}<th>${esc(t('js_device'))}</th></tr>
                    </thead><tbody></tbody></table>`;
            body = regions.stage.querySelector('tbody');
        }
        regions.stage.querySelectorAll('[data-sort]').forEach((b) => {
            const active = b.dataset.sort === state.sort.key;
            b.classList.toggle('is-active', active);
            const dir = state.sort.dir > 0 ? 'fa-sort-up' : 'fa-sort-down';
            b.querySelector('i').className = `fa-solid ${active ? dir : 'fa-sort'}`;
        });
        reconcile(body, list, (s) => s.userid, rowCreate, rowUpdate);
    };

    const kpiDefs = () => {
        const k = state.kpis;
        const a = (k.alertcounts || {});
        return [
            ['live', 'fa-users', k.live || 0, 'js_kpi_live', ''], [
                'active',
                'fa-heart-pulse',
                k.active || 0,
                'status_active',
                'ok'
            ],
            ['idle', 'fa-bed', k.idle || 0, 'status_idle', 'warn'], ['away', 'fa-eye-slash', k.away || 0, 'status_away', 'warn'],
            ['lost', 'fa-heart-crack', k.lost || 0, 'status_lost', 'crit'], [
                'attention',
                'fa-bell',
                (a[3] || 0) + (a[2] || 0),
                'js_kpi_alerts',
                (a[3] || 0) ? 'crit' : ((a[2] || 0) ? 'warn' : '')
            ],
            [
                'all',
                'fa-gauge-high',
                `${k.avgprogress || 0}%`,
                'js_kpi_progress',
                ''
            ], ['finished', 'fa-flag-checkered', k.finished || 0, 'status_finished', ''],
        ];
    };
    const renderKpis = () => {
        regions.kpis.innerHTML = kpiDefs().map(([preset, icon, value, label, cls]) => `<button type="button"
            class="ehb-kpi ${cls ? 'is-' + cls : ''} ${state.preset === preset ? 'is-active' : ''}"
            data-preset="${preset}" title="${esc(t(label))}"><i class="fa-solid ${icon}" aria-hidden="true"></i><b>${esc(value)}</b>
                <span>${esc(t(label))}</span></button>`).join('');
    };

    const renderFilters = () => {
        const presets = ['live', 'all', 'attention', 'lost', 'idle', 'away', 'device', 'locked', 'override', 'finished'];
        regions.filters.innerHTML = presets.map((p) => `<button type="button"
            class="ehb-fchip ${state.preset === p ? 'is-active' : ''}"
            data-preset="${p}">${esc(t('js_f_' + p))}</button>`).join('');
    };

    const alertSig = (a) => JSON.stringify([a.severity, a.status, a.count, a.modified]);
    const alertCreate = () => dom('<div class="ehb-alert" tabindex="0"></div>');
    const alertUpdate = (node, a) => {
        node.dataset.user = a.userid;
        const age = node.querySelector('.ehb-ago');
        if (age) {
            age.dataset.since = a.modified;
        }
        const sig = alertSig(a);
        if (node.dataset.sig === sig) {
            return;
        }
        node.dataset.sig = sig;
        node.className = `ehb-alert ehb-sev-${a.severity} ${a.status === 1 ? 'is-ack' : ''}`;
        node.innerHTML = `<i class="fa-solid ${Panels.ALERT_ICONS[a.type] || 'fa-bell'}" aria-hidden="true"></i>
            <div class="ehb-alert-main"><div><strong class="ehb-name">${esc(a.name)}</strong>
                <span>${esc(t('alert_' + a.type))}</span>${a.count > 1 ? ` <span class="ehb-pill">×${a.count}</span>` : ''}</div>
            <div class="ehb-dim ehb-alert-help">${esc(t('alerthelp_' + a.type))}</div>
            <div class="ehb-alert-btns">
                <button type="button" class="ehb-mini" data-act="open" data-user="${a.userid}">${esc(t('js_open'))}</button>
                ${a.status === 0 ? `<button type="button" class="ehb-mini" data-act="ack"
                    data-id="${a.id}">${esc(t('js_ack'))}</button>` : ''}
                <button type="button" class="ehb-mini" data-act="resolve" data-id="${a.id}">${esc(t('js_resolve'))}</button>
                ${cfg.caps.annotate ? `<button type="button" class="ehb-mini" data-act="note"
                    data-id="${a.id}">${esc(t('js_note'))}</button>` : ''}
                <span class="ehb-ago ehb-dim" data-since="${a.modified}"></span></div></div>`;
    };
    const renderAlerts = () => {
        const list = state.alerts.slice().sort((a, b) => (b.severity - a.severity) || (b.modified - a.modified)).slice(0, 80);
        reconcile(regions.alerts, list, (a) => a.id, alertCreate, alertUpdate);
        regions.alertcount.textContent = state.alerts.length;
        const critical = state.alerts.some((a) => a.severity === 3);
        const badge = critical ? 'text-bg-danger' : (state.alerts.length ? 'text-bg-warning' : 'text-bg-secondary');
        regions.alertcount.className = `badge ${badge}`;
        if (!list.length) {
            regions.alerts.innerHTML = `<p class="ehb-empty-sm"><i class="fa-regular fa-circle-check" aria-hidden="true">
                </i> ${esc(t('js_noalerts'))}</p>`;
        } else {
            regions.alerts.querySelectorAll('.ehb-empty-sm').forEach((n) => n.remove());
        }
    };

    const feedNode = (e) => dom(`<li class="ehb-sev-${e.severity}" data-id="${e.id}"><time>${esc(clock(e.time))}</time>
        <i class="fa-solid ${Panels.EVENT_ICONS[e.type] || 'fa-circle'}" aria-hidden="true"></i>
        <span><strong class="ehb-name">${esc(e.name)}</strong> ${esc(t('event_' + e.type))}${e.detail ? ` <span
            class="ehb-dim">${esc(e.detail.slice(0, 60))}</span>` : ''}${e.actor ? ` <span
                class="ehb-pill">${esc(e.actor)}</span>` : ''}</span></li>`);
    const addFeed = (events) => {
        events.filter((e) => e.severity >= 2 || !ROUTINE.includes(e.type)).forEach((e) => {
            regions.feed.prepend(feedNode(e));
        });
        while (regions.feed.children.length > 150) {
            regions.feed.lastElementChild.remove();
        }
    };

    const render = () => {
        renderKpis();
        renderFilters();
        renderStage();
        renderAlerts();
        const k = state.kpis;
        const live = k.live || 0;
        const expected = live * 60 / Math.max(5, state.cfg.interval);
        const series = state.series;
        const last = series.length > 1 ? series[series.length - 2] : (series[series.length - 1] || {beats: 0});
        const ratio = expected ? last.beats / expected : 0;
        const critical = ((k.alertcounts || {})[3]) || 0;
        if (ecg) {
            ecg.update(live, ratio, critical);
        }
        regions.bpm.textContent = last.beats || 0;
        regions.pill.classList.toggle('is-offline', state.failures > 1);
        document.title = `${critical ? `(${critical}) ` : ''}${cfg.name}`;
        drawer.refresh();
        renderBulk();
    };

    const renderBulk = () => {
        const n = state.selected.size;
        regions.bulk.hidden = !n;
        if (!n) {
            return;
        }
        regions.bulk.innerHTML = `<strong>${esc(t('js_selected', n))}</strong>
            ${cfg.caps.message ? `<button type="button" class="btn btn-sm btn-primary" data-bulk="message"><i
                class="fa-solid fa-paper-plane" aria-hidden="true"></i> ${esc(t('js_message'))}</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bulk="lock"><i class="fa-solid fa-lock"
                aria-hidden="true"></i> ${esc(t('js_lock'))}</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bulk="unlock"><i class="fa-solid fa-lock-open"
                aria-hidden="true"></i> ${esc(t('js_unlock'))}</button>` : ''}
            ${cfg.caps.viewscreens ? `<button type="button" class="btn btn-sm btn-outline-secondary" data-bulk="askscreen"><i
                class="fa-solid fa-display" aria-hidden="true"></i> ${esc(t('js_askscreen'))}</button>` : ''}
            ${cfg.caps.viewscreens ? `<button type="button" class="btn btn-sm btn-outline-secondary" data-bulk="snapshot"><i
                class="fa-solid fa-camera" aria-hidden="true"></i> ${esc(t('js_snapshot'))}</button>` : ''}
            <button type="button" class="btn btn-sm btn-link" data-bulk="clear">${esc(t('js_clear'))}</button>`;
    };

    // Data.
    const applyData = (data) => {
        state.offset = data.now - Date.now() / 1000;
        state.sessions = data.sessions;
        state.byUser = new Map(data.sessions.map((s) => [s.userid, s]));
        state.alerts = data.alerts;
        state.kpis = data.kpis;
        state.series = data.series;
        state.cfg = data.config;
        state.sebRequired = data.sebrequired;
        state.selected.forEach((id) => {
            if (!state.byUser.has(id)) {
                state.selected.delete(id);
            }
        });
        if (data.events.length) {
            state.events = state.events.concat(data.events).slice(-600);
            if (!state.feedPaused) {
                addFeed(data.events);
            }
        }
        state.lastevent = Math.max(state.lastevent, data.lastevent);
        let toasts = 0;
        data.alerts.forEach((a) => {
            if (state.seen.has(a.id)) {
                return;
            }
            state.seen.add(a.id);
            if (state.first || a.severity < 2) {
                return;
            }
            if (a.severity === 3) {
                if (toasts++ < 3) {
                    toast(`${a.name}: ${t('alert_' + a.type)}`, 'err');
                }
                if (state.sound) {
                    chime('critical');
                }
                notify(cfg.name, `${a.name}: ${t('alert_' + a.type)}`);
            } else if (state.sound) {
                chime('warning');
            }
        });
        state.first = false;
        render();
    };

    let inflight = false;
    const poll = async(force = false) => {
        if (inflight && !force) {
            return;
        }
        inflight = true;
        try {
            applyData(await Api.poll(cfg.cmid, state.lastevent));
            state.failures = 0;
        } catch (e) {
            state.failures++;
            if (state.failures === 2) {
                toast(t('js_connectionlost'), 'warn');
            }
            regions.pill.classList.add('is-offline');
            if (e && e.errorcode === 'requireloginerror') {
                Notification.exception(e);
            }
        } finally {
            inflight = false;
            clearTimeout(state.timer);
            const base = document.hidden ? 15000 : cfg.interval * 1000;
            state.timer = setTimeout(poll, Math.min(30000, base * (1 + Math.min(state.failures, 4))));
        }
    };
    const loadNotes = () => {
        if (!cfg.caps.view) {
            return Promise.resolve();
        }
        return Api.listNotes(cfg.cmid).then((list) => {
            state.notes = list;
            const open = list.filter((n) => n.status < 2).length;
            const button = root.querySelector('[data-action="incidents"]');
            if (button) {
                button.dataset.open = open;
                button.classList.toggle('has-open', open > 0);
            }
            drawer.refresh();
        }).catch(() => null);
    };

    // Second by second: countdowns and ages.
    setInterval(() => {
        const n = now();
        const low = state.cfg.timelowsecs;
        root.querySelectorAll('[data-left]').forEach((el) => {
            const deadline = parseFloat(el.dataset.left);
            if (!deadline) {
                el.textContent = el.closest('.ehb-st-finished') ? '' : '–';
                return;
            }
            const left = deadline - n;
            el.textContent = fmtDur(left);
            el.classList.toggle('is-low', left > 0 && left <= low);
            el.classList.toggle('is-over', left <= 0);
        });
        root.querySelectorAll('[data-beat]').forEach((el) => {
            const target = el.querySelector('.ehb-ago');
            if (target) {
                target.textContent = ago(n - parseFloat(el.dataset.beat));
            }
        });
        root.querySelectorAll('.ehb-alert .ehb-ago[data-since]').forEach((el) => {
            el.textContent = ago(n - parseFloat(el.dataset.since));
        });
    }, 1000);

    // Actions.
    const bulkRun = async(name, params = {}) => {
        try {
            const r = await Api.action(cfg.cmid, name, Array.from(state.selected), params);
            toast(t('js_done', r.affected), 'ok');
            poll(true);
        } catch (e) {
            ctx.error(e);
        }
    };
    const setView = (view) => {
        state.view = view;
        store.set('view', view);
        regions.stage.innerHTML = '';
        root.querySelectorAll('.ehb-views [data-view]').forEach((b) => {
            b.classList.toggle('is-active', b.dataset.view === view);
            b.setAttribute('aria-selected', b.dataset.view === view);
        });
        renderStage();
    };
    const setPreset = (preset) => {
        state.preset = preset;
        renderKpis();
        renderFilters();
        renderStage();
    };
    const toggles = {
        theme: () => {
            const i = THEMES.indexOf(state.theme);
            state.theme = THEMES[(i + 1) % THEMES.length];
            store.set('theme', state.theme);
            applyAppearance();
            toast(t('js_theme_' + state.theme), 'ok');
        },
        privacy: () => {
            state.privacy = !state.privacy;
            store.set('privacy', state.privacy);
            root.classList.toggle('is-private', state.privacy);
            root.querySelector('[data-action="privacy"]').setAttribute('aria-pressed', state.privacy);
        },
        sound: async() => {
            state.sound = !state.sound;
            store.set('sound', state.sound);
            root.querySelector('[data-action="sound"]').setAttribute('aria-pressed', state.sound);
            const icon = state.sound ? 'fa-volume-high' : 'fa-volume-xmark';
            root.querySelector('[data-action="sound"] i').className = `fa-solid ${icon}`;
            if (state.sound) {
                chime('warning');
                await askPermission();
            }
        },
        density: () => {
            state.density = state.density === 'cozy' ? 'compact' : 'cozy';
            store.set('density', state.density);
            root.dataset.density = state.density;
        },
        fullscreen: () => {
            if (document.fullscreenElement) {
                document.exitFullscreen();
            } else if (root.requestFullscreen) {
                root.requestFullscreen();
            }
            root.classList.toggle('is-immersive');
        },
    };
    const actions = {
        broadcast: () => cfg.caps.message && Panels.openMessage(ctx, []),
        incidents: () => cfg.caps.annotate && Panels.openIncidents(ctx),
        report: () => cfg.caps.report && Panels.openReport(ctx),
        settings: () => cfg.caps.configure && Panels.openSettings(ctx),
        newincident: () => cfg.caps.annotate && Panels.openNoteForm(ctx, {}, loadNotes),
        appearance: () => {
            const body = `<h3 class="ehb-h3">${esc(t('js_theme_title'))}</h3><div class="ehb-themes">${THEMES.map((k) =>
                `<button type="button" class="ehb-theme-opt" data-theme-opt="${k}" aria-pressed="${k === state.theme}"><i
                    data-swatch="${k}"></i>` +
                `${esc(t('js_theme_' + k))}</button>`).join('')}</div><h3 class="ehb-h3">${esc(t('js_accent'))}</h3><div
                    class="ehb-swatches">${ACCENTS.map((k) =>
                `<button type="button" class="ehb-swatch" data-accent-opt="${k}" aria-pressed="${k === state.accent}"
                    title="${esc(t('js_accent_' + k))}" ` +
                `aria-label="${esc(t('js_accent_' + k))}" style="background:${ACCENT_COLOURS[k]}"></button>`).join('')}</div>`;
            const m = modal(regions.modal, {
                title: t('js_appearance'), body, size: 'sm', closeLabel: t('js_close'),
                actions: [{label: t('js_close'), primary: true, onClick: () => null}],
            });
            m.body.addEventListener('click', (e) => {
                const th = e.target.closest('[data-theme-opt]');
                const ac = e.target.closest('[data-accent-opt]');
                if (th) {
                    state.theme = th.dataset.themeOpt;
                    store.set('theme', state.theme);
                } else if (ac) {
                    state.accent = ac.dataset.accentOpt;
                    store.set('accent', state.accent);
                } else {
                    return;
                }
                applyAppearance();
                m.body.querySelectorAll('[data-theme-opt]').forEach((b) => b.setAttribute(
                    'aria-pressed',
                    b.dataset.themeOpt === state.theme
                ));
                m.body.querySelectorAll('[data-accent-opt]').forEach((b) => b.setAttribute(
                    'aria-pressed',
                    b.dataset.accentOpt === state.accent
                ));
            });
        },
        help: () => Panels.openHelp(ctx),
        palette: () => openPalette(),
        pausefeed: () => {
            state.feedPaused = !state.feedPaused;
            root.querySelector('[data-action="pausefeed"]').setAttribute('aria-pressed', state.feedPaused);
            root.querySelector('[data-action="pausefeed"] i').className = `fa-solid ${state.feedPaused ? 'fa-play' : 'fa-pause'}`;
            if (!state.feedPaused) {
                regions.feed.innerHTML = '';
                addFeed(state.events.slice(-150));
            }
        },
        ...toggles,
    };

    // The command palette.
    const openPalette = () => {
        const host = regions.palette;
        host.hidden = false;
        host.innerHTML = `<div class="ehb-palette-box" role="dialog" aria-modal="true" aria-label="${esc(t('js_palette'))}">
            <input type="search" class="form-control" placeholder="${esc(t('js_palette_ph'))}" aria-label="${esc(t('js_palette'))}">
                <ul role="listbox"></ul></div>`;
        const input = host.querySelector('input');
        const list = host.querySelector('ul');
        const commands = [
            ...['wall', 'table', 'lanes', 'devices'].map((v) => [t('js_view_' + v), 'fa-grip', () => setView(v)]),
            ...['live', 'attention', 'lost', 'idle', 'device', 'locked', 'finished', 'all']
                .map((p) => [`${t('js_filter')}: ${t('js_f_' + p)}`, 'fa-filter', () => setPreset(p)]),
            [t('js_broadcast'), 'fa-bullhorn', actions.broadcast, cfg.caps.message],
            [t('js_newincident'), 'fa-clipboard', actions.newincident, cfg.caps.annotate],
            [t('js_incidents'), 'fa-clipboard-list', actions.incidents, cfg.caps.annotate],
            [t('js_report'), 'fa-file-lines', actions.report, cfg.caps.report],
            [t('js_settings'), 'fa-sliders', actions.settings, cfg.caps.configure],
            [t('js_appearance'), 'fa-palette', actions.appearance],
            [t('js_theme'), 'fa-circle-half-stroke', toggles.theme],
            [t('js_privacy'), 'fa-eye-slash', toggles.privacy],
            [t('js_sound'), 'fa-volume-high', toggles.sound],
            [t('js_density'), 'fa-table-cells', toggles.density],
            [t('js_fullscreen'), 'fa-expand', toggles.fullscreen],
            [t('js_shortcuts'), 'fa-keyboard', actions.help],
            ...['sessions', 'events', 'alerts', 'incidents'].map((x) => [
                `${t('js_export')}: ${t('js_export_' + x)}`,
                'fa-download',
                () => {
                    window.location.href = `${cfg.urls.export}&type=${x}`;
                },
            ]),
            [t('js_ops'), 'fa-arrow-left', () => {
                window.location.href = cfg.urls.ops;
            }],
            ...state.sessions.map((s) => [`${t('js_open')}: ${s.name}`, 'fa-user', () => drawer.open(s.userid)]),
        ].filter((c) => c[3] === undefined || c[3]);
        let shown = [];
        let index = 0;
        const draw = () => {
            const words = input.value.toLowerCase().split(/\s+/).filter(Boolean);
            shown = commands.filter((c) => words.every((w) => c[0].toLowerCase().includes(w))).slice(0, 12);
            index = Math.min(index, Math.max(0, shown.length - 1));
            list.innerHTML = shown.map((c, i) => `<li role="option" class="${i === index ? 'is-active' : ''}" data-i="${i}"><i
                class="fa-solid ${c[1]}" aria-hidden="true"></i> ${esc(c[0])}</li>`).join('') ||
                `<li class="ehb-dim">${esc(t('js_nomatch'))}</li>`;
        };
        const close = () => {
            host.hidden = true;
            host.innerHTML = '';
        };
        const run = (i) => {
            const c = shown[i];
            close();
            if (c) {
                c[2]();
            }
        };
        input.addEventListener('input', () => {
            index = 0;
            draw();
        });
        input.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                index = (index + (e.key === 'ArrowDown' ? 1 : -1) + shown.length) % Math.max(1, shown.length);
                draw();
            } else if (e.key === 'Enter') {
                run(index);
            } else if (e.key === 'Escape') {
                close();
            }
        });
        list.addEventListener('click', (e) => {
            const li = e.target.closest('[data-i]');
            if (li) {
                run(parseInt(li.dataset.i, 10));
            }
        });
        host.addEventListener('click', (e) => {
            if (e.target === host) {
                close();
            }
        });
        draw();
        input.focus();
    };

    // Events.
    root.addEventListener('click', async(e) => {
        const target = e.target;
        const actionEl = target.closest('[data-action]');
        if (actionEl && actions[actionEl.dataset.action]) {
            actions[actionEl.dataset.action]();
            return;
        }
        const viewEl = target.closest('.ehb-views [data-view]');
        if (viewEl) {
            setView(viewEl.dataset.view);
            return;
        }
        const presetEl = target.closest('[data-preset]');
        if (presetEl) {
            setPreset(presetEl.dataset.preset);
            return;
        }
        const sortEl = target.closest('[data-sort]');
        if (sortEl) {
            const key = sortEl.dataset.sort;
            state.sort = {key, dir: state.sort.key === key ? -state.sort.dir : 1};
            renderStage();
            return;
        }
        const bulk = target.closest('[data-bulk]');
        if (bulk) {
            const kind = bulk.dataset.bulk;
            if (kind === 'clear') {
                state.selected.clear();
                render();
            } else if (kind === 'message') {
                Panels.openMessage(ctx, Array.from(state.selected));
            } else if (kind === 'lock') {
                if (await confirm(t('js_lock'), t('js_lock_confirm_many', state.selected.size), t('js_lock'))) {
                    bulkRun('lock', {message: ''});
                }
            } else {
                bulkRun(kind);
            }
            return;
        }
        const alertBtn = target.closest('.ehb-alert [data-act]');
        if (alertBtn) {
            const act = alertBtn.dataset.act;
            const alert = state.alerts.find((a) => a.id === parseInt(alertBtn.dataset.id, 10));
            if (act === 'open') {
                drawer.open(parseInt(alertBtn.dataset.user, 10));
            } else if (act === 'note' && alert) {
                Panels.openNoteForm(ctx, {
                    userid: alert.userid, alertid: alert.id, summary: `${t('alert_' + alert.type)} – ${alert.name}`,
                    category: CATEGORY_FOR_ALERT[alert.type] || 'behaviour', severity: alert.severity,
                }, loadNotes);
            } else {
                try {
                    await Api.action(
                        cfg.cmid,
                        act === 'ack' ? 'ack_alert' : 'resolve_alert',
                        [],
                        {alertid: parseInt(alertBtn.dataset.id, 10)}
                    );
                    poll(true);
                } catch (err) {
                    ctx.error(err);
                }
            }
            return;
        }
        const check = target.closest('.ehb-sel input, td input[type="checkbox"]');
        const card = target.closest('[data-user]');
        if (check && card) {
            const id = parseInt(card.dataset.user, 10);
            if (check.checked) {
                state.selected.add(id);
            } else {
                state.selected.delete(id);
            }
            card.classList.toggle('is-selected', check.checked);
            renderBulk();
            return;
        }
        if (target.closest('.ehb-sel')) {
            return;
        }
        if (card && !target.closest('.ehb-alert')) {
            drawer.open(parseInt(card.dataset.user, 10));
        }
    });
    root.addEventListener('keydown', (e) => {
        if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('.ehb-tile, tr[data-user], .ehb-lane')) {
            e.preventDefault();
            drawer.open(parseInt(e.target.dataset.user, 10));
        }
    });
    regions.search.addEventListener('input', debounce(() => {
        state.search = regions.search.value.trim();
        renderStage();
    }, 150));

    document.addEventListener('keydown', (e) => {
        const typing = e.target.matches('input, textarea, select') || e.target.isContentEditable;
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            openPalette();
            return;
        }
        if (e.key === 'Escape') {
            if (!regions.modal.hidden || !regions.palette.hidden) {
                return;
            }
            if (drawerEl.classList.contains('is-open')) {
                drawer.close();
            } else if (document.activeElement === regions.search) {
                regions.search.blur();
            }
            return;
        }
        if (typing || e.ctrlKey || e.metaKey || e.altKey || !regions.modal.hidden || !regions.palette.hidden) {
            return;
        }
        const views = {"1": 'wall', "2": 'table', "3": 'lanes', "4": 'devices'};
        const keys = {
            b: 'broadcast',
            n: 'newincident',
            r: 'report',
            p: 'privacy',
            m: 'sound',
            f: 'fullscreen',
            t: 'theme',
            a: 'appearance',
            '?': 'help'
        };
        if (views[e.key]) {
            setView(views[e.key]);
        } else if (e.key === '/') {
            e.preventDefault();
            regions.search.focus();
        } else if (keys[e.key.toLowerCase()]) {
            actions[keys[e.key.toLowerCase()]]();
        }
    });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            poll(true);
        }
    });

    // Start.
    applyAppearance();
    root.dataset.density = state.density;
    root.classList.toggle('is-private', state.privacy);
    root.querySelector('[data-action="privacy"]').setAttribute('aria-pressed', state.privacy);
    const soundIcon = root.querySelector('[data-action="sound"] i');
    soundIcon.className = `fa-solid ${state.sound ? 'fa-volume-high' : 'fa-volume-xmark'}`;
    ecg = new Ecg(q('ecg-canvas'));
    setView(state.view);
    renderFilters();
    poll(true).then(() => {
        if (cfg.open === 'report' && cfg.caps.report) {
            Panels.openReport(ctx);
        } else if (cfg.open === 'incidents' && cfg.caps.annotate) {
            Panels.openIncidents(ctx);
        }
    }).catch(Notification.exception);
    loadNotes();
    setInterval(loadNotes, 30000);
};
