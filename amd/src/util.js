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
 * Small helpers shared by the dashboard and the learner beacon.
 *
 * @module     local_examheartbeat/util
 * @copyright  2026 Fliega
 * @author     Fliega (https://github.com/Fliega)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable no-nested-ternary */
const ENTITIES = {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'};

/**
 * Escapes text for use inside HTML.
 *
 * @param {*} value Anything.
 * @returns {string}
 */
export const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ENTITIES[c]);

/**
 * Limits a number to a range.
 *
 * @param {number} value Number.
 * @param {number} min Lowest.
 * @param {number} max Highest.
 * @returns {number}
 */
export const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

/**
 * Formats seconds as h:mm:ss or m:ss, with a leading minus when negative.
 *
 * @param {?number} seconds Seconds, null for unknown.
 * @returns {string}
 */
export const fmtDur = (seconds) => {
    if (seconds === null || seconds === undefined) {
        return '–';
    }
    const sign = seconds < 0 ? '-' : '';
    const total = Math.abs(Math.round(seconds));
    const h = Math.floor(total / 3600);
    const m = Math.floor((total % 3600) / 60);
    const s = total % 60;
    const two = (n) => String(n).padStart(2, '0');
    return sign + (h > 0 ? `${h}:${two(m)}:${two(s)}` : `${m}:${two(s)}`);
};

/**
 * Short relative age such as 12s, 3m or 2h.
 *
 * @param {number} seconds Seconds ago.
 * @returns {string}
 */
export const ago = (seconds) => {
    const s = Math.max(0, Math.round(seconds));
    if (s < 60) {
        return `${s}s`;
    }
    if (s < 3600) {
        return `${Math.floor(s / 60)}m`;
    }
    return `${Math.floor(s / 3600)}h`;
};

/**
 * Time of day for a unix timestamp.
 *
 * @param {number} ts Unix time in seconds.
 * @returns {string}
 */
export const clock = (ts) => new Date(ts * 1000).toLocaleTimeString([], {hour: '2-digit', minute: '2-digit', second: '2-digit'});

/**
 * Date and time for a unix timestamp.
 *
 * @param {number} ts Unix time in seconds.
 * @returns {string}
 */
export const stamp = (ts) => (ts ? new Date(ts * 1000).toLocaleString([], {
    day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit',
}) : '–');

/**
 * Value for a <input type="datetime-local"> from a unix time.
 *
 * @param {number} ts Unix time in seconds.
 * @returns {string}
 */
export const localInput = (ts) => {
    const d = new Date(ts * 1000);
    d.setMinutes(d.getMinutes() - d.getTimezoneOffset());
    return d.toISOString().slice(0, 16);
};

/**
 * Hue for an avatar colour that stays the same for a user.
 *
 * @param {number} id User id.
 * @returns {number}
 */
export const hue = (id) => (Number(id) * 47) % 360;

/**
 * Delays a function until calls stop.
 *
 * @param {Function} fn Function.
 * @param {number} wait Milliseconds.
 * @returns {Function}
 */
export const debounce = (fn, wait) => {
    let timer = null;
    return (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => fn(...args), wait);
    };
};

/**
 * Browser storage that never throws.
 */
export const store = {
    /**
     * Reads a value.
     *
     * @param {string} key Key.
     * @param {*} fallback Value when nothing is stored.
     * @returns {*}
     */
    get(key, fallback = null) {
        try {
            const raw = window.localStorage.getItem('ehb_' + key);
            return raw === null ? fallback : JSON.parse(raw);
        } catch (e) {
            return fallback;
        }
    },
    /**
     * Writes a value.
     *
     * @param {string} key Key.
     * @param {*} value Value.
     */
    set(key, value) {
        try {
            window.localStorage.setItem('ehb_' + key, JSON.stringify(value));
        } catch (e) {
            // Storage can be full or blocked, and the dashboard works without it.
        }
    },
};

/**
 * Builds a function that looks up strings handed over by PHP.
 *
 * @param {Object} strings Strings keyed by their Moodle key.
 * @returns {Function} t(key, a) where a fills {$a} or {$a->name}.
 */
export const makeT = (strings) => (key, a) => {
    let text = strings[key];
    if (text === undefined) {
        return key;
    }
    if (a !== undefined && a !== null) {
        if (typeof a === 'object') {
            Object.keys(a).forEach((name) => {
                text = text.split(`{$a->${name}}`).join(String(a[name]));
            });
        } else {
            text = text.split('{$a}').join(String(a));
        }
    }
    return text;
};

/**
 * Turns an HTML string into an element.
 *
 * @param {string} html Markup with one root element.
 * @returns {HTMLElement}
 */
export const dom = (html) => {
    const tpl = document.createElement('template');
    tpl.innerHTML = html.trim();
    return tpl.content.firstElementChild;
};

/**
 * Makes the children of a container match a list, reusing elements so focus and hover survive.
 *
 * @param {HTMLElement} container Parent element.
 * @param {Array} items Items in display order.
 * @param {Function} key Returns a unique key of an item.
 * @param {Function} create Builds the element of a new item.
 * @param {Function} update Brings an element up to date with its item.
 */
export const reconcile = (container, items, key, create, update) => {
    // One node per key: a second node with a key already seen is removed, and a repeated item is drawn once.
    const existing = new Map();
    Array.from(container.children).forEach((child) => {
        if (existing.has(child.dataset.key)) {
            child.remove();
        } else {
            existing.set(child.dataset.key, child);
        }
    });
    const drawn = new Set();
    let previous = null;
    items.forEach((item) => {
        const k = String(key(item));
        if (drawn.has(k)) {
            return;
        }
        drawn.add(k);
        let node = existing.get(k);
        if (node) {
            existing.delete(k);
        } else {
            node = create(item);
            node.dataset.key = k;
        }
        update(node, item);
        const expected = previous ? previous.nextSibling : container.firstChild;
        if (node !== expected) {
            container.insertBefore(node, expected);
        }
        previous = node;
    });
    existing.forEach((node) => node.remove());
};

/**
 * Copies text to the clipboard.
 *
 * @param {string} text Text.
 * @returns {Promise<boolean>} Whether it worked.
 */
export const copyText = async(text) => {
    try {
        await navigator.clipboard.writeText(text);
        return true;
    } catch (e) {
        const area = document.createElement('textarea');
        area.value = text;
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        let ok = false;
        try {
            ok = document.execCommand('copy');
        } catch (err) {
            ok = false;
        }
        area.remove();
        return ok;
    }
};

let modalCount = 0;

/**
 * Opens a dialog.
 *
 * @param {HTMLElement} host Element that holds dialogs.
 * @param {Object} options title, body (html or node), actions, size, closeLabel, onClose.
 * @returns {Object} Controller with el, body, close and busy.
 */
export const modal = (host, options) => {
    const id = `ehb-modal-${++modalCount}`;
    const previous = document.activeElement;
    const wrap = dom(`<div class="ehb-modal ehb-modal-${esc(options.size || 'md')}">
        <div class="ehb-modal-back" data-close></div>
        <div class="ehb-modal-box" role="dialog" aria-modal="true" aria-labelledby="${id}">
            <div class="ehb-modal-head"><h2 id="${id}">${esc(options.title)}</h2>
                <button type="button" class="ehb-iconbtn" data-close aria-label="${esc(options.closeLabel || 'Close')}">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i></button></div>
            <div class="ehb-modal-body"></div>
            <div class="ehb-modal-foot"></div>
        </div></div>`);
    const body = wrap.querySelector('.ehb-modal-body');
    if (typeof options.body === 'string') {
        body.innerHTML = options.body;
    } else if (options.body) {
        body.appendChild(options.body);
    }
    const foot = wrap.querySelector('.ehb-modal-foot');
    const ctrl = {el: wrap, body, foot};
    ctrl.close = () => {
        wrap.removeEventListener('keydown', onKey);
        wrap.remove();
        if (!host.querySelector('.ehb-modal')) {
            host.hidden = true;
        }
        if (previous && previous.focus) {
            previous.focus();
        }
        if (options.onClose) {
            options.onClose();
        }
    };
    ctrl.busy = (state) => {
        wrap.classList.toggle('is-busy', state);
        foot.querySelectorAll('button').forEach((b) => {
            b.disabled = state;
        });
    };
    (options.actions || []).forEach((action) => {
        const button = document.createElement('button');
        button.type = 'button';
        const look = action.primary ? 'btn-primary' : (action.danger ? 'btn-danger' : 'btn-outline-secondary');
        button.className = `btn btn-sm ${look}`;
        button.textContent = action.label;
        button.addEventListener('click', async() => {
            const result = action.onClick ? await action.onClick(ctrl) : undefined;
            if (result !== false && action.close !== false) {
                ctrl.close();
            }
        });
        foot.appendChild(button);
    });
    if (!options.actions || !options.actions.length) {
        foot.hidden = true;
    }
    const onKey = (e) => {
        if (e.key === 'Escape') {
            e.stopPropagation();
            ctrl.close();
        } else if (e.key === 'Tab') {
            const focusable = Array.from(wrap.querySelectorAll(
                'button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled])'
            ));
            if (!focusable.length) {
                return;
            }
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
                e.preventDefault();
                first.focus();
            }
        }
    };
    wrap.addEventListener('keydown', onKey);
    wrap.addEventListener('click', (e) => {
        if (e.target.closest('[data-close]')) {
            ctrl.close();
        }
    });
    host.hidden = false;
    host.appendChild(wrap);
    const target = wrap.querySelector('[autofocus], input, textarea, select')
        || wrap.querySelector('.ehb-modal-foot button, [data-close]');
    if (target) {
        target.focus();
    }
    return ctrl;
};
