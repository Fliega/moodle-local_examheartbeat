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
 * Runs in the learner's quiz page: sends the heartbeat and shows what proctors push.
 *
 * @module     local_examheartbeat/beacon
 * @copyright  2026 Fliega
 * @author     Fliega (https://github.com/Fliega)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable complexity, no-nested-ternary, promise/always-return */
import * as Api from 'local_examheartbeat/api';
import {esc, makeT, dom, clamp} from 'local_examheartbeat/util';

const LOCK_Z = 2147483000;

/**
 * Starts the heartbeat on a quiz attempt page.
 *
 * @param {Object} options attemptid, interval, screenmode, shotinterval, cameramode and strings.
 */
export const init = (options) => {
    if (window.__ehbBeacon) {
        return;
    }
    window.__ehbBeacon = true;
    // Strings and settings travel in a data attribute, because they are too big for js_call_amd.
    let cfg = options || {};
    try {
        const holder = document.getElementById('ehb-beacon-config');
        cfg = {...cfg, ...JSON.parse((holder && holder.dataset.config) || '{}')};
    } catch (e) {
        // Fall back to what was passed directly.
    }
    const t = makeT(cfg.strings || {});
    // A quiz page, or the separate sharing window that keeps the screen shared while the learner moves between pages.
    const role = cfg.role === 'capture' ? 'capture' : 'page';
    const interval = clamp(cfg.interval || 15, 5, 120) * 1000;
    // The server keeps at most one scheduled screenshot every few seconds, so asking more often only wastes uploads.
    const shotSecs = cfg.shotinterval > 0 ? clamp(cfg.shotinterval, 5, 600) : 0;

    const state = {
        queue: [],
        lastInput: Date.now(),
        maxLag: 0,
        latency: 0,
        battery: -1,
        charging: -1,
        screen: 0,
        camera: 0,
        stream: null,
        cameraStream: null,
        busy: false,
        stopped: false,
        shotTimer: null,
        locked: false,
        shown: new Set(),
    };

    // Timers that keep their pace in a minimised window: a worker ticks, and browsers do not slow workers down.
    const every = (() => {
        const jobs = new Set();
        const tick = () => {
            const now = Date.now();
            jobs.forEach((job) => {
                if (now >= job.next) {
                    job.next = now + job.ms;
                    job.fn();
                }
            });
        };
        try {
            const blob = new Blob(['setInterval(function () { postMessage(1); }, 500);'], {type: 'text/javascript'});
            const worker = new Worker(URL.createObjectURL(blob));
            worker.onmessage = tick;
        } catch (e) {
            setInterval(tick, 500);
        }
        return (ms, fn) => {
            const job = {ms, fn, next: Date.now() + ms};
            jobs.add(job);
            return {stop: () => jobs.delete(job)};
        };
    })();

    const clientId = (() => {
        const fresh = () => Array.from(crypto.getRandomValues(new Uint8Array(8)), (b) => b.toString(16).padStart(2, '0')).join('');
        try {
            let id = window.localStorage.getItem('ehb_client');
            if (!id) {
                id = fresh();
                window.localStorage.setItem('ehb_client', id);
            }
            return id;
        } catch (e) {
            return fresh();
        }
    })();

    const push = (type, detail = '') => {
        if (state.queue.length < 60) {
            state.queue.push({type, detail: String(detail).slice(0, 200), at: Date.now()});
        }
    };

    // Watching the page. Nothing here reads what the learner types or answers.
    document.addEventListener('visibilitychange', () => {
        push(document.hidden ? 'tabhidden' : 'tabvisible');
        if (!document.hidden) {
            beat();
        }
    });
    window.addEventListener('blur', () => push('blur'));
    window.addEventListener('focus', () => push('focus'));
    ['copy', 'cut', 'paste'].forEach((name) => document.addEventListener(name, () => push(name)));
    document.addEventListener('contextmenu', () => push('contextmenu'));
    document.addEventListener('keyup', (e) => {
        if (e.key === 'PrintScreen') {
            push('printscreen');
        }
    });
    document.addEventListener('fullscreenchange', () => push(document.fullscreenElement ? 'fullscreenenter' : 'fullscreenexit'));
    window.addEventListener('offline', () => push('offline'));
    window.addEventListener('online', () => {
        push('online');
        beat();
    });
    ['mousemove', 'keydown', 'pointerdown', 'scroll', 'touchstart'].forEach((name) =>
        window.addEventListener(name, () => {
            state.lastInput = Date.now();
        }, {passive: true, capture: true}));

    try {
        const nav = performance.getEntriesByType('navigation')[0];
        const key = `ehb_seen_${cfg.attemptid}`;
        if (nav && nav.type === 'reload' && window.sessionStorage.getItem(key)) {
            push('reload');
        }
        window.sessionStorage.setItem(key, '1');
    } catch (e) {
        // Reload detection is best effort.
    }

    // A browser that freezes cannot report it, but it notices when its own timer arrives late.
    let expected = Date.now() + 1000;
    setInterval(() => {
        const now = Date.now();
        state.maxLag = Math.max(state.maxLag, now - expected);
        expected = now + 1000;
    }, 1000);

    if (navigator.getBattery) {
        navigator.getBattery().then((battery) => {
            const read = () => {
                state.battery = Math.round(battery.level * 100);
                state.charging = battery.charging ? 1 : 0;
            };
            read();
            battery.addEventListener('levelchange', read);
            battery.addEventListener('chargingchange', read);
        }).catch(() => null);
    }

    const page = () => {
        const params = new URLSearchParams(window.location.search);
        if (document.body.id === 'page-mod-quiz-summary') {
            return 9000;
        }
        return parseInt(params.get('page') || '0', 10) || 0;
    };

    const metrics = () => {
        const buttons = document.querySelectorAll('.qn_buttons .qnbutton');
        const answered = document.querySelectorAll('.qn_buttons .qnbutton.answersaved, .qn_buttons .qnbutton.complete').length;
        const conn = navigator.connection || {};
        const m = {
            page: page(),
            answered: buttons.length ? answered : -1,
            total: buttons.length,
            visible: document.hidden ? 0 : 1,
            focused: document.hasFocus() ? 1 : 0,
            idle: Math.round((Date.now() - state.lastInput) / 1000),
            fullscreen: document.fullscreenElement ? 1 : 0,
            screenstate: role === 'page' && !state.stream && remoteActive() ? remote.screen : state.screen,
            remote: role === 'page' && !state.stream && remoteActive() ? 1 : 0,
            battery: state.battery,
            charging: state.charging,
            net: conn.effectiveType || '',
            latency: state.latency,
            lag: state.maxLag,
            camera: state.camera,
        };
        state.maxLag = 0;
        return m;
    };

    // Dialogs and messages.
    const layer = dom('<div class="ehb-stu" data-region="ehb-student"></div>');
    document.body.appendChild(layer);
    const badge = dom(`<div class="ehb-stu-badge" role="status"><span class="ehb-dot ehb-dot-live"></span> ${esc(t('stu_badge'))}
        <span class="ehb-stu-livelabel" data-region="livelabel" hidden><i class="fa-solid fa-eye" aria-hidden="true">
            </i> ${esc(t('stu_live_on'))}</span>
        <span class="ehb-stu-sharelabel" data-region="sharelabel" hidden><i class="fa-solid fa-display" aria-hidden="true">
            </i> ${esc(t('stu_sharing_on'))}</span>
        <button type="button" class="ehb-stu-help ehb-stu-sharebtn" data-action="share"
            hidden>${esc(t('stu_share'))}</button>
        <button type="button" class="ehb-stu-help ehb-stu-stopbtn" data-action="stopshare"
            hidden>${esc(t('stu_stop_share'))}</button>
        <button type="button" class="ehb-stu-help" data-action="help">${esc(t('stu_help'))}</button></div>`);
    layer.appendChild(badge);
    // The learner can start sharing from the badge whenever sharing is asked for and not running.
    // The sharing window tells every quiz page of this attempt how sharing goes.
    let channel = null;
    try {
        channel = window.BroadcastChannel ? new BroadcastChannel(`ehb-capture-${cfg.attemptid}`) : null;
    } catch (e) {
        channel = null;
    }
    const remote = {screen: 0, at: 0, was: false};
    const remoteActive = () => Date.now() - remote.at < 6000;
    const sharingNow = () => state.screen === 2 || (remoteActive() && remote.screen === 2);
    const updateBadge = () => {
        const sharing = sharingNow();
        const wanted = cfg.screenmode >= 1 || state.requested || sharing;
        const can = navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia;
        badge.querySelector('.ehb-stu-sharebtn').hidden = !(wanted && !sharing && can);
        badge.querySelector('.ehb-stu-stopbtn').hidden = !sharing;
        badge.querySelector('[data-region="sharelabel"]').hidden = !sharing;
    };

    const level = (name) => (['info', 'warning', 'critical'].includes(name) ? name : 'info');

    const showMessage = (command) => {
        let payload = {};
        try {
            payload = JSON.parse(command.payload);
        } catch (e) {
            return;
        }
        const ack = async(node) => {
            node.remove();
            if (payload.requireack || payload.style === 'modal') {
                try {
                    await Api.ackCommand(command.id);
                } catch (e) {
                    // The proctor will see it as unconfirmed, and the learner has read it.
                }
            }
        };
        const style = ['toast', 'drawer', 'modal'].includes(payload.style) ? payload.style : 'drawer';
        const needsButton = payload.requireack || style === 'modal';
        const node = dom(`<div class="ehb-stu-msg ehb-stu-${style} ehb-lvl-${level(payload.level)}"
            role="${style === 'modal' || payload.level === 'critical' ? 'alertdialog' : 'status'}" aria-live="assertive"
            ${style === 'modal' ? 'aria-modal="true"' : ''} tabindex="-1">
            <div class="ehb-stu-msg-head"><i class="fa-solid ${payload.level === 'critical' ? 'fa-triangle-exclamation' :
                (payload.level === 'warning' ? 'fa-circle-exclamation' : 'fa-circle-info')}" aria-hidden="true"></i>
                <strong>${esc(payload.subject || t('stu_message'))}</strong>
                ${needsButton ? '' : `<button type="button" class="ehb-stu-x"
                    aria-label="${esc(t('stu_dismiss'))}">&times;</button>`}</div>
            <div class="ehb-stu-msg-body"></div>
            ${needsButton ? `<div class="ehb-stu-msg-foot"><button type="button"
                class="btn btn-primary">${esc(t('stu_understood'))}</button></div>` : ''}
        </div>`);
        node.querySelector('.ehb-stu-msg-body').textContent = payload.body || '';
        if (style === 'modal') {
            const back = dom('<div class="ehb-stu-back"></div>');
            layer.appendChild(back);
            const done = node.remove.bind(node);
            node.remove = () => {
                back.remove();
                done();
            };
        }
        layer.appendChild(node);
        node.focus();
        const button = node.querySelector('.btn');
        if (button) {
            button.addEventListener('click', () => ack(node));
        }
        const close = node.querySelector('.ehb-stu-x');
        if (close) {
            close.addEventListener('click', () => ack(node));
        }
        if (style === 'toast' && !needsButton) {
            setTimeout(() => node.isConnected && node.remove(), 14000);
        }
    };

    // The lock stops everything behind it with the inert attribute, so keyboard and screen readers are held too.
    // A block uses the same screen with different words, and the learner has no way to dismiss either.
    let lockNode = null;
    let inertTargets = [];
    const setLocked = (locked, message, reason = 'proctor') => {
        const titles = {screen: t('stu_screen_title'), blocked: t('stu_blocked_title'), proctor: t('stu_locked')};
        const texts = {screen: t('stu_screen_text'), blocked: t('stu_blocked_text'), proctor: t('stu_locked_text')};
        const icons = {screen: 'fa-display', blocked: 'fa-hand', proctor: 'fa-lock'};
        if (locked && !lockNode) {
            lockNode = dom(`<div class="ehb-stu-lock" role="alertdialog" aria-modal="true" aria-live="assertive"
                style="z-index:${LOCK_Z}" tabindex="-1"><div class="ehb-stu-lock-box">
                <i class="fa-solid fa-2x" data-region="lock-icon" aria-hidden="true"></i>
                <h2 data-region="lock-title"></h2>
                <p data-region="lock-text"></p><div data-region="lock-actions"></div></div></div>`);
            // Everything on the page except this plugin's own layer, so a message can still be confirmed during a lock.
            const skip = 'script, style, link, [data-region="ehb-student"]';
            inertTargets = Array.from(document.body.children).filter((el) => !el.matches(skip) && !el.hasAttribute('inert'));
            document.body.appendChild(lockNode);
            inertTargets.forEach((el) => el.setAttribute('inert', ''));
            lockNode.focus();
        }
        if (lockNode && locked) {
            lockNode.dataset.reason = reason;
            lockNode.querySelector('[data-region="lock-icon"]').className = `fa-solid fa-2x ${icons[reason] || icons.proctor}`;
            lockNode.querySelector('[data-region="lock-title"]').textContent = titles[reason] || titles.proctor;
            lockNode.querySelector('[data-region="lock-text"]').textContent = message || texts[reason] || texts.proctor;
        }
        if (!locked && lockNode) {
            lockNode.remove();
            lockNode = null;
            inertTargets.forEach((el) => el.removeAttribute('inert'));
            inertTargets = [];
        }
        return lockNode;
    };

    // Screen sharing, with consent every time.
    const video = document.createElement('video');
    video.muted = true;
    video.playsInline = true;
    // A frame of the shared screen on a canvas. ImageCapture keeps working while the window is hidden.
    const grab = async(maxwidth) => {
        let source = video;
        let w = video.videoWidth;
        let h = video.videoHeight;
        const track = state.stream && state.stream.getVideoTracks()[0];
        if (track && window.ImageCapture) {
            try {
                source = await new window.ImageCapture(track).grabFrame();
                w = source.width;
                h = source.height;
            } catch (e) {
                source = video;
            }
        }
        if (!w) {
            return null;
        }
        const scale = Math.min(1, maxwidth / w);
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(w * scale);
        canvas.height = Math.round(h * scale);
        canvas.getContext('2d').drawImage(source, 0, 0, canvas.width, canvas.height);
        return canvas;
    };
    const capture = async(reason) => {
        if (!state.stream || state.screen !== 2) {
            return;
        }
        const canvas = await grab(1280);
        if (!canvas) {
            return;
        }
        const image = canvas.toDataURL('image/jpeg', 0.5).split(',')[1];
        try {
            await Api.uploadScreenshot(cfg.attemptid, image, reason, canvas.width, canvas.height);
        } catch (e) {
            // A rejected screenshot (too soon, too large) is not worth interrupting an exam for.
        }
    };

    const stopShot = () => {
        if (state.shotTimer) {
            state.shotTimer.stop();
        }
        state.shotTimer = null;
    };

    // Live view: while a proctor watches, a small frame every two seconds replaces the last one. Frames are not kept.
    const liveFrame = async() => {
        if (!state.stream || state.screen !== 2 || state.liveBusy) {
            return;
        }
        if (state.rtcUp) {
            // The video carries the screen; a small keep-alive frame every ten seconds is enough.
            state.liveSkip = (state.liveSkip || 0) + 1;
            if (state.liveSkip % 5) {
                return;
            }
        }
        state.liveBusy = true;
        const canvas = await grab(960);
        if (!canvas) {
            state.liveBusy = false;
            return;
        }
        try {
            const r = await Api.uploadLiveFrame(cfg.attemptid, canvas.toDataURL('image/jpeg', 0.45).split(',')[1],
                canvas.width, canvas.height);
            if (!r.live) {
                stopLive();
            }
        } catch (e) {
            // A lost frame does not matter, the next one follows.
        } finally {
            state.liveBusy = false;
        }
    };
    const startLive = () => {
        if (state.liveTimer || state.screen !== 2) {
            return;
        }
        state.liveTimer = every(2000, liveFrame);
        liveFrame();
        badge.classList.add('is-live');
        const label = badge.querySelector('[data-region="livelabel"]');
        if (label) {
            label.hidden = false;
        }
    };
    /**
     * Stops sending live frames and hides the sign.
     */
    function stopLive() {
        if (state.liveTimer) {
            state.liveTimer.stop();
        }
        state.liveTimer = null;
        badge.classList.remove('is-live');
        const label = badge.querySelector('[data-region="livelabel"]');
        if (label) {
            label.hidden = true;
        }
    }

    // Tells the learner why sharing did not start, in the consent card or on the lock screen.
    const showHint = (text) => {
        const box = layer.querySelector('.ehb-stu-consent') || (lockNode && lockNode.querySelector('.ehb-stu-lock-box'));
        if (!box) {
            return;
        }
        let hint = box.querySelector('.ehb-stu-hint');
        if (!hint) {
            hint = dom('<p class="ehb-stu-hint" role="alert"></p>');
            const actions = box.querySelector('[data-region="lock-actions"]') || box.lastElementChild;
            box.insertBefore(hint, actions);
        }
        hint.textContent = text;
    };

    /**
     * Sharing ended: by the browser's own stop button, by the learner, or because the exam is over.
     *
     * @param {string} detail Why, for the timeline.
     */
    function shareEnded(detail) {
        if (!state.stream && state.screen !== 2) {
            return;
        }
        state.stream = null;
        state.screen = 3;
        stopShot();
        stopLive();
        push('screenshare_stopped', detail);
        stopRtc();
        updateBadge();
        if (channel) {
            channel.postMessage({type: 'status', screen: state.screen});
        }
        beat();
        if (cfg.screenmode >= 3 && role === 'page') {
            askScreen();
        }
    }

    // The learner stops sharing on purpose.
    const stopSharing = (detail = 'learner') => {
        if (state.stream) {
            state.stream.getTracks().forEach((track) => track.stop());
        }
        shareEnded(detail);
    };

    // Opens the separate sharing window, which keeps sharing across quiz pages. False when the browser blocked it.
    const openCapture = () => {
        if (!cfg.captureurl || !channel) {
            return false;
        }
        const win = window.open(cfg.captureurl, `ehb-capture-${cfg.attemptid}`, 'popup=yes,width=520,height=520');
        if (!win) {
            return false;
        }
        const card = layer.querySelector('.ehb-stu-consent');
        if (card) {
            const p = card.querySelector('p:last-of-type');
            if (p) {
                p.textContent = t('stu_capture_opened');
            }
        }
        if (lockNode) {
            lockNode.querySelector('[data-region="lock-text"]').textContent = t('stu_capture_opened');
        }
        return true;
    };

    const startSharing = async() => {
        try {
            // Safari and some others refuse constraints they do not know, so ask for the whole screen only where supported.
            const known = (navigator.mediaDevices.getSupportedConstraints && navigator.mediaDevices.getSupportedConstraints())
                || {};
            const want = known.displaySurface ? {displaySurface: 'monitor'} : true;
            const stream = await navigator.mediaDevices.getDisplayMedia({video: want, audio: false});
            const track = stream.getVideoTracks()[0];
            state.stream = stream;
            video.srcObject = stream;
            await video.play();
            state.screen = 2;
            push('screenshare_started');
            const surface = (track.getSettings() || {}).displaySurface;
            if (surface && surface !== 'monitor') {
                state.screen = 4;
                push('screenshare_partial', surface);
            }
            track.addEventListener('ended', () => shareEnded(''));
            if (shotSecs > 0 && cfg.screenshots !== 0) {
                stopShot();
                state.shotTimer = every(shotSecs * 1000, () => capture('periodic'));
                setTimeout(() => capture('periodic'), 2500);
            }
            if (cfg.screenmode >= 3) {
                setLocked(false);
            }
            const card = layer.querySelector('.ehb-stu-consent');
            if (card) {
                card.remove();
            }
            updateBadge();
            beat();
            return true;
        } catch (e) {
            state.screen = 1;
            push('screenshare_declined', e && e.name ? e.name : '');
            showHint(e && e.name === 'NotAllowedError' ? t('stu_share_denied') : t('stu_share_failed'));
            updateBadge();
            beat();
            return false;
        }
    };

    /**
     * Asks the learner to share their screen, or says that this browser cannot.
     *
     * @param {boolean} requested Whether a teacher asked for it.
     */
    function askScreen(requested = false) {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getDisplayMedia) {
            // Phones, tablets and old browsers cannot share a screen. Say so, and let the proctors know.
            if (state.screen !== 1) {
                state.screen = 1;
                push('screenshare_declined', 'unsupported');
                beat();
            }
            if (cfg.screenmode >= 3) {
                setLocked(true, t('stu_share_unsupported'), 'screen');
            } else if (!layer.querySelector('.ehb-stu-consent')) {
                layer.appendChild(dom(`<div class="ehb-stu-consent" role="alert"><strong>${esc(t('stu_screen_title'))}</strong>
                    <p>${esc(t('stu_share_unsupported'))}</p>
                    <div><button type="button" class="btn btn-sm btn-outline-secondary"
                        data-action="closecard">${esc(t('stu_dismiss'))}</button></div>
                    </div>`));
            }
            return;
        }
        const enforced = cfg.screenmode >= 3;
        if (enforced && sharingNow()) {
            return;
        }
        if (enforced) {
            const lock = setLocked(true, t('stu_screen_text'), 'screen');
            if (lock && !lock.querySelector('[data-action="share"]')) {
                lock.querySelector('[data-region="lock-actions"]').innerHTML =
                    `<button type="button" class="btn btn-primary" data-action="share">${esc(t('stu_share'))}</button>`;
            }
            return;
        }
        if (layer.querySelector('.ehb-stu-consent') || sharingNow()) {
            return;
        }
        const skippable = cfg.screenmode <= 1;
        const card = dom(`<div class="ehb-stu-consent ${requested ? 'is-requested' : ''}" role="dialog"
            aria-label="${esc(t('stu_screen_title'))}">
            <strong>${esc(t('stu_screen_title'))}</strong>
            ${requested ? `<p class="ehb-stu-asked">${esc(t('stu_screen_asked'))}</p>` : ''}<p>${esc(t('stu_consent'))}</p>
            <div><button type="button" class="btn btn-sm btn-primary" data-action="share">${esc(t('stu_share'))}</button>
            ${skippable ? `<button type="button" class="btn btn-sm btn-outline-secondary"
                data-action="skip">${esc(t('stu_skip'))}</button>` : ''}</div></div>`);
        layer.appendChild(card);
        updateBadge();
    }

    // Camera liveness: the camera is kept open so it can be seen to work. No picture ever leaves the device.
    const startCamera = async() => {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            state.camera = 3;
            return;
        }
        try {
            const stream = await navigator.mediaDevices.getUserMedia({video: {width: 160, height: 120}, audio: false});
            state.cameraStream = stream;
            state.camera = 1;
            push('camera_ok');
            const preview = dom('<video class="ehb-stu-cam" muted playsinline autoplay></video>');
            preview.srcObject = stream;
            layer.appendChild(preview);
            stream.getVideoTracks()[0].addEventListener('ended', () => {
                state.camera = 4;
                push('camera_lost');
                beat();
            });
        } catch (e) {
            state.camera = e && e.name === 'NotFoundError' ? 3 : 2;
            push('camera_denied', e && e.name ? e.name : '');
        }
        beat();
    };

    // Buttons in the plugin's own layer and on the lock screen, which sits outside the layer.
    document.addEventListener('click', async(e) => {
        const button = e.target.closest('[data-action]');
        if (!button || !button.closest('[data-region="ehb-student"], .ehb-stu-lock')) {
            return;
        }
        if (button.dataset.action === 'share') {
            if (role === 'page' && openCapture()) {
                return;
            }
            await startSharing();
        } else if (button.dataset.action === 'stopshare') {
            if (state.stream) {
                stopSharing('learner');
            } else if (channel) {
                channel.postMessage({type: 'stop'});
            }
        } else if (button.dataset.action === 'closecard') {
            const card = button.closest('.ehb-stu-consent');
            if (card) {
                card.remove();
            }
        } else if (button.dataset.action === 'skip') {
            const card = layer.querySelector('.ehb-stu-consent');
            if (card) {
                card.remove();
            }
            state.screen = 1;
            push('screenshare_declined', 'skipped');
            updateBadge();
        } else if (button.dataset.action === 'help') {
            if (layer.querySelector('.ehb-stu-helpbox')) {
                return;
            }
            const box = dom(`<div class="ehb-stu-helpbox" role="dialog" aria-label="${esc(t('stu_help'))}">
                <label for="ehb-help-text">${esc(t('stu_help_prompt'))}</label>
                <textarea id="ehb-help-text" class="form-control" maxlength="180" rows="3"></textarea>
                <div><button type="button" class="btn btn-sm btn-primary" data-action="sendhelp">${esc(t('stu_help_send'))}</button>
                <button type="button" class="btn btn-sm btn-outline-secondary"
                    data-action="cancelhelp">${esc(t('stu_cancel'))}</button></div></div>`);
            layer.appendChild(box);
            box.querySelector('textarea').focus();
        } else if (button.dataset.action === 'sendhelp') {
            const box = button.closest('.ehb-stu-helpbox');
            push('helprequest', box.querySelector('textarea').value || t('stu_help'));
            box.remove();
            beat();
            const ok = dom(`<div class="ehb-stu-msg ehb-stu-toast ehb-lvl-info" role="status">
                <strong>${esc(t('stu_help_sent'))}</strong></div>`);
            layer.appendChild(ok);
            setTimeout(() => ok.remove(), 6000);
        } else if (button.dataset.action === 'cancelhelp') {
            button.closest('.ehb-stu-helpbox').remove();
        }
    });

    // Live video: the shared screen goes straight to the proctor's browser. Moodle only passes the connection details.
    const iceDone = (pc) => new Promise((resolve) => {
        if (pc.iceGatheringState === 'complete') {
            resolve();
            return;
        }
        const done = () => {
            if (pc.iceGatheringState === 'complete') {
                pc.removeEventListener('icegatheringstatechange', done);
                resolve();
            }
        };
        pc.addEventListener('icegatheringstatechange', done);
        setTimeout(resolve, 4000);
    });
    /**
     * Closes the live video connection, if any.
     */
    function stopRtc() {
        clearInterval(state.rtcPoll);
        state.rtcPoll = null;
        if (state.pc) {
            try {
                state.pc.close();
            } catch (e) {
                // Already closed.
            }
        }
        state.pc = null;
        state.rtcGen = 0;
        state.rtcUp = false;
    }
    const startRtc = async(gen) => {
        if (!window.RTCPeerConnection || !state.stream || state.screen !== 2) {
            return;
        }
        stopRtc();
        state.rtcGen = gen;
        const pc = new RTCPeerConnection({iceServers: cfg.ice || []});
        state.pc = pc;
        pc.addEventListener('connectionstatechange', () => {
            state.rtcUp = pc.connectionState === 'connected';
            if (['failed', 'closed'].includes(pc.connectionState) && state.pc === pc) {
                stopRtc();
            }
        });
        const track = state.stream.getVideoTracks()[0];
        const sender = pc.addTrack(track, state.stream);
        try {
            const params = sender.getParameters();
            params.encodings = [{maxBitrate: 900000, maxFramerate: 10}];
            await sender.setParameters(params);
        } catch (e) {
            // Not every browser lets the rate be set; the default is fine too.
        }
        try {
            await pc.setLocalDescription(await pc.createOffer());
            await iceDone(pc);
            const sent = await Api.rtcLearner(cfg.attemptid, gen, JSON.stringify(pc.localDescription));
            if (sent.state !== 'offered') {
                stopRtc();
                return;
            }
        } catch (e) {
            stopRtc();
            return;
        }
        const started = Date.now();
        state.rtcPoll = setInterval(async() => {
            if (state.pc !== pc || Date.now() - started > 45000) {
                if (state.pc === pc && !state.rtcUp) {
                    stopRtc();
                }
                return;
            }
            try {
                const r = await Api.rtcLearner(cfg.attemptid, gen, '');
                if (r.state === 'answered' && !pc.currentRemoteDescription) {
                    await pc.setRemoteDescription(JSON.parse(r.answer));
                    clearInterval(state.rtcPoll);
                    state.rtcPoll = null;
                } else if (r.state === 'gone') {
                    stopRtc();
                }
            } catch (e) {
                // The next round tries again.
            }
        }, 1500);
    };

    // The heartbeat itself.
    let timer = null;
    const schedule = () => {
        clearTimeout(timer);
        if (!state.stopped) {
            const wait = state.liveTimer ? Math.min(interval, 5000) : interval;
            timer = setTimeout(beat, wait * (0.9 + Math.random() * 0.2));
        }
    };

    /**
     * Sends one heartbeat with the waiting events, and plans the next one.
     */
    async function beat() {
        if (role === 'capture') {
            capBeat();
            return;
        }
        if (state.busy || state.stopped) {
            return;
        }
        state.busy = true;
        clearTimeout(timer);
        const now = Date.now();
        const batch = state.queue.splice(0, 25).map((e) => ({
            type: e.type, detail: e.detail, offset: Math.max(0, Math.round((now - e.at) / 1000)),
        }));
        const started = performance.now();
        try {
            const response = await Api.beat(cfg.attemptid, clientId, metrics(), batch);
            state.latency = Math.round(performance.now() - started);
            if (!response.ok) {
                state.stopped = true;
                badge.remove();
                return;
            }
            if (response.live) {
                startLive();
                if (response.rtcgen && response.rtcgen !== state.rtcGen && state.screen === 2) {
                    startRtc(response.rtcgen);
                }
            } else {
                if (state.liveTimer) {
                    stopLive();
                }
                if (state.pc) {
                    stopRtc();
                }
            }
            if (response.screenrequest && !state.requested) {
                state.requested = true;
                askScreen(true);
            }
            if (response.locked) {
                state.locked = true;
                setLocked(true, response.lockmessage, response.blocked ? 'blocked' : 'proctor');
            } else if (state.locked) {
                state.locked = false;
                setLocked(false);
            }
            JSON.parse(response.commands || '[]').forEach((command) => {
                if (state.shown.has(command.id)) {
                    return;
                }
                state.shown.add(command.id);
                if (command.type === 'message') {
                    showMessage(command);
                } else if (command.type === 'snapshot') {
                    capture('requested');
                } else if (command.type === 'askscreen') {
                    state.requested = true;
                    askScreen(true);
                }
            });
        } catch (e) {
            state.queue.unshift(...batch.map((b) => ({type: b.type, detail: b.detail, at: now - b.offset * 1000})));
            state.queue.length = Math.min(state.queue.length, 60);
        } finally {
            state.busy = false;
            schedule();
        }
    }

    // The separate sharing window: one card, sharing for the whole attempt, reports every few seconds.
    let capCard = null;
    let capNext = 0;
    const capPaint = () => {
        if (!capCard) {
            return;
        }
        const sharing = state.screen === 2;
        capCard.querySelector('[data-region="capstatus"]').textContent =
            t(sharing ? 'stu_capture_sharing' : (state.stopped ? 'stu_capture_done' : 'stu_capture_idle'));
        capCard.querySelector('[data-region="capstatus"]').classList.toggle('is-on', sharing);
        capCard.querySelector('[data-action="share"]').hidden = sharing || state.stopped;
        capCard.querySelector('[data-action="stopshare"]').hidden = !sharing;
    };
    /**
     * Reports the sharing state from the sharing window and picks up live view and screenshot requests.
     */
    async function capBeat() {
        if (state.busy || state.stopped) {
            return;
        }
        state.busy = true;
        capNext = Date.now() + (state.liveTimer ? 3000 : 10000);
        const now = Date.now();
        const batch = state.queue.splice(0, 25).filter((e) => e.type.indexOf('screenshare_') === 0).map((e) => ({
            type: e.type, detail: e.detail, offset: Math.max(0, Math.round((now - e.at) / 1000)),
        }));
        try {
            const r = await Api.screenBeat(cfg.attemptid, state.screen, batch);
            if (!r.ok) {
                // The attempt is over: stop sharing and close the window.
                state.stopped = true;
                if (state.stream) {
                    state.stream.getTracks().forEach((track) => track.stop());
                }
                state.stream = null;
                state.screen = 0;
                stopShot();
                stopLive();
                stopRtc();
                capPaint();
                if (channel) {
                    channel.postMessage({type: 'status', screen: 0});
                }
                setTimeout(() => window.close(), 4000);
                return;
            }
            if (r.live) {
                startLive();
                if (r.rtcgen && r.rtcgen !== state.rtcGen && state.screen === 2) {
                    startRtc(r.rtcgen);
                }
            } else {
                if (state.liveTimer) {
                    stopLive();
                }
                if (state.pc) {
                    stopRtc();
                }
            }
            JSON.parse(r.commands || '[]').forEach((command) => {
                if (!state.shown.has(command.id)) {
                    state.shown.add(command.id);
                    capture('requested');
                }
            });
        } catch (e) {
            // The next round tries again.
        } finally {
            state.busy = false;
            capPaint();
        }
    }

    if (role === 'capture') {
        badge.hidden = true;
        capCard = dom(`<div class="ehb-stu-capture">
            <h1 class="h4">${esc(t('stu_capture_title'))}</h1>
            <p>${esc(cfg.quiz || '')}</p>
            <p class="ehb-stu-capstatus" data-region="capstatus" role="status"></p>
            <p>${esc(t('stu_consent'))}</p>
            <div class="ehb-stu-capactions">
                <button type="button" class="btn btn-primary btn-lg" data-action="share">${esc(t('stu_share'))}</button>
                <button type="button" class="btn btn-outline-danger" data-action="stopshare"
                    hidden>${esc(t('stu_stop_share'))}</button>
            </div>
            <p class="ehb-stu-capkeep">${esc(t('stu_capture_keep'))}</p></div>`);
        layer.appendChild(capCard);
        capPaint();
        // Tell the quiz pages how sharing goes, and take their stop requests.
        every(1500, () => channel && channel.postMessage({type: 'status', screen: state.screen}));
        every(1000, () => {
            if (Date.now() >= capNext) {
                capBeat();
            }
        });
        if (channel) {
            channel.onmessage = (ev) => {
                if (ev.data && ev.data.type === 'stop') {
                    stopSharing('learner');
                    capPaint();
                }
            };
        }
        window.addEventListener('pagehide', () => channel && channel.postMessage({type: 'closed'}));
        return;
    }

    // A quiz page: listen to the sharing window.
    if (channel) {
        channel.onmessage = (ev) => {
            const data = ev.data || {};
            if (data.type === 'status') {
                remote.screen = data.screen;
                remote.at = Date.now();
                if (data.screen === 2) {
                    remote.was = true;
                    const card = layer.querySelector('.ehb-stu-consent');
                    if (card) {
                        card.remove();
                    }
                    if (lockNode && lockNode.dataset.reason === 'screen') {
                        setLocked(false);
                    }
                } else if (remote.was) {
                    // Sharing stopped in the window; the window already told the server.
                    remote.was = false;
                    if (cfg.screenmode >= 1 || state.requested) {
                        askScreen(state.requested);
                    }
                }
                updateBadge();
            } else if (data.type === 'closed') {
                remote.at = 0;
            }
        };
        // The window was closed without stopping first.
        every(3000, () => {
            if (remote.was && !remoteActive()) {
                remote.was = false;
                remote.screen = 3;
                push('screenshare_stopped', 'window closed');
                updateBadge();
                beat();
                if (cfg.screenmode >= 1 || state.requested) {
                    askScreen(state.requested);
                }
            }
        });
    }
    // Give a sharing window that is already open a moment to say so, before asking again.
    setTimeout(() => {
        if (cfg.screenmode >= 1) {
            askScreen();
        }
        updateBadge();
    }, channel ? 1600 : 0);
    updateBadge();
    if (cfg.cameramode >= 1) {
        startCamera();
    }
    beat();
};
