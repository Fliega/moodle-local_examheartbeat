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
 * The heartbeat line and small inline charts.
 *
 * @module     local_examheartbeat/charts
 * @copyright  2026 Fliega
 * @author     Fliega (https://github.com/Fliega)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable no-nested-ternary */
const TAU = Math.PI * 2;

/**
 * One cycle of an electrocardiogram.
 *
 * @param {number} p Position in the cycle, 0 to 1.
 * @returns {number} Height between about -0.4 and 1.
 */
const wave = (p) => {
    const g = (centre, width, height) => height * Math.exp(-(((p - centre) / width) ** 2));
    return g(0.16, 0.035, 0.12) - g(0.29, 0.012, 0.14) + g(0.32, 0.012, 1.0) - g(0.355, 0.014, 0.28) + g(0.6, 0.06, 0.2);
};

/**
 * A scrolling heartbeat line drawn on a canvas.
 *
 * It shows how healthy the exam's heartbeat is: a steady rhythm while learners report in, a nervous one when
 * some go quiet, a flat line when nobody does.
 */
export class Ecg {
    /**
     * Creates the line.
     *
     * @param {HTMLCanvasElement} canvas Target.
     */
    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.mode = 'idle';
        this.rate = 0;
        this.phase = 0;
        this.trace = [];
        this.last = 0;
        this.running = false;
        this.reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        this.resize();
        window.addEventListener('resize', () => this.resize());
        document.addEventListener('visibilitychange', () => (document.hidden ? this.stop() : this.start()));
    }

    /**
     * Matches the canvas to its size on screen.
     */
    resize() {
        const ratio = window.devicePixelRatio || 1;
        const width = this.canvas.clientWidth || 640;
        const height = this.canvas.clientHeight || 64;
        this.canvas.width = Math.round(width * ratio);
        this.canvas.height = Math.round(height * ratio);
        this.ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        this.w = width;
        this.h = height;
        this.trace = new Array(Math.ceil(width)).fill(0);
        this.draw();
    }

    /**
     * Sets what the line should show.
     *
     * @param {number} live Learners currently in the exam.
     * @param {number} ratio Heartbeats received divided by heartbeats expected.
     * @param {number} critical Open critical alerts.
     */
    update(live, ratio, critical) {
        if (!live) {
            this.mode = 'idle';
            this.rate = 0;
        } else if (ratio < 0.1) {
            this.mode = 'flat';
            this.rate = 0;
        } else {
            this.mode = critical > 0 ? 'alarm' : (ratio < 0.7 ? 'weak' : 'ok');
            this.rate = Math.round(72 * Math.min(1.5, ratio));
        }
        this.canvas.dataset.mode = this.mode;
        this.start();
    }

    /**
     * Starts the animation.
     */
    start() {
        if (this.running || this.reduced) {
            this.draw();
            return;
        }
        this.running = true;
        this.last = performance.now();
        const frame = (now) => {
            if (!this.running) {
                return;
            }
            const dt = Math.min(0.1, (now - this.last) / 1000);
            this.last = now;
            this.step(dt);
            this.draw();
            requestAnimationFrame(frame);
        };
        requestAnimationFrame(frame);
    }

    /**
     * Stops the animation.
     */
    stop() {
        this.running = false;
    }

    /**
     * Advances the line.
     *
     * @param {number} dt Seconds since the last frame.
     */
    step(dt) {
        const pixels = Math.max(1, Math.round(dt * 90));
        for (let i = 0; i < pixels; i++) {
            let y = 0;
            if (this.mode !== 'flat' && this.mode !== 'idle') {
                this.phase += (this.rate / 60) / 90;
                if (this.phase >= 1) {
                    this.phase -= 1;
                }
                y = wave(this.phase);
                if (this.mode === 'weak') {
                    y *= 0.6 + 0.4 * Math.sin(this.phase * TAU * 3);
                }
            } else if (this.mode === 'idle') {
                y = 0.02 * Math.sin(this.phase * TAU * 8);
                this.phase = (this.phase + 0.004) % 1;
            }
            this.trace.push(y + (Math.random() - 0.5) * 0.015);
            this.trace.shift();
        }
    }

    /**
     * Draws the line.
     */
    draw() {
        const {ctx, w, h} = this;
        const style = getComputedStyle(this.canvas);
        const colours = {
            ok: style.getPropertyValue('--ehb-ok').trim() || '#22c55e',
            weak: style.getPropertyValue('--ehb-warn').trim() || '#f59e0b',
            alarm: style.getPropertyValue('--ehb-crit').trim() || '#ff5a5f',
            flat: style.getPropertyValue('--ehb-crit').trim() || '#ff5a5f',
            idle: style.getPropertyValue('--ehb-dim').trim() || '#64748b',
        };
        ctx.clearRect(0, 0, w, h);
        const base = h * 0.7;
        const amp = h * 0.62;
        ctx.lineWidth = 2;
        ctx.lineJoin = 'round';
        ctx.strokeStyle = colours[this.mode] || colours.ok;
        ctx.shadowColor = ctx.strokeStyle;
        ctx.shadowBlur = this.mode === 'idle' ? 0 : 8;
        ctx.beginPath();
        this.trace.forEach((y, x) => {
            const px = (x / this.trace.length) * w;
            if (x === 0) {
                ctx.moveTo(px, base - y * amp);
            } else {
                ctx.lineTo(px, base - y * amp);
            }
        });
        ctx.stroke();
        ctx.shadowBlur = 0;
        const fade = ctx.createLinearGradient(0, 0, w * 0.25, 0);
        fade.addColorStop(0, 'rgba(0,0,0,1)');
        fade.addColorStop(1, 'rgba(0,0,0,0)');
        ctx.globalCompositeOperation = 'destination-out';
        ctx.fillStyle = fade;
        ctx.fillRect(0, 0, w * 0.25, h);
        ctx.globalCompositeOperation = 'source-over';
    }
}

/**
 * A tiny line chart as inline SVG markup.
 *
 * @param {number[]} values Values.
 * @param {number} width Width in px.
 * @param {number} height Height in px.
 * @returns {string} SVG markup that uses the current text colour.
 */
export const spark = (values, width = 80, height = 22) => {
    if (!values.length) {
        return '';
    }
    const max = Math.max(1, ...values);
    const step = values.length > 1 ? width / (values.length - 1) : width;
    const points = values.map((v, i) => `${(i * step).toFixed(1)},${(height - 2 - (v / max) * (height - 4)).toFixed(1)}`);
    return `<svg class="ehb-spark" viewBox="0 0 ${width} ${height}" width="${width}" height="${height}" aria-hidden="true">` +
        `<polyline fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" points="${points.join(' ')}"/>
            </svg>`;
};

/**
 * A small ring gauge as inline SVG markup.
 *
 * @param {number} percent 0 to 100.
 * @param {number} size Size in px.
 * @returns {string}
 */
export const ring = (percent, size = 36) => {
    const r = size / 2 - 3;
    const c = 2 * Math.PI * r;
    const p = Math.max(0, Math.min(100, percent));
    return `<svg class="ehb-ring" viewBox="0 0 ${size} ${size}" width="${size}" height="${size}" aria-hidden="true">` +
        `<circle cx="${size / 2}" cy="${size / 2}" r="${r}" fill="none" stroke="currentColor" stroke-opacity=".18"
            stroke-width="3"/>` +
        `<circle cx="${size / 2}" cy="${size / 2}" r="${r}" fill="none" stroke="currentColor" stroke-width="3"
            stroke-linecap="round" ` +
        `stroke-dasharray="${((p / 100) * c).toFixed(1)} ${c.toFixed(1)}" transform="rotate(-90 ${size / 2} ${size / 2})"/></svg>`;
};
