// Builds the HTML pages the screenshots are taken from: the dashboard (real template, CSS and AMD modules with mocked
// web services) and Moodle-like quiz pages for the learner side.
const fs = require('fs');
const path = require('path');
const {execSync} = require('child_process');

const PLUGIN = '/home/claude/work/examheartbeat';
const FA = '/opt/npm-tools/node_modules/@fortawesome/fontawesome-free/css/all.min.css';
const BS = '/usr/local/lib/python3.13/dist-packages/mkdocs/themes/mkdocs/css/bootstrap.min.css';
const strings = JSON.parse(execSync(`php ${__dirname}/strings.php ${PLUGIN}`).toString());
const mock = require('./mock');

const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

// Enough of Mustache for monitor.mustache: comments, {{#str}}, sections and variables.
const render = (tpl, ctx) => {
    tpl = tpl.replace(/\{\{!-?[\s\S]*?\}\}/g, '');
    tpl = tpl.replace(/\{\{#str\}\}\s*([a-z0-9_]+),\s*local_examheartbeat\s*\{\{\/str\}\}/g, (m, k) => esc(strings.all[k] || k));
    tpl = tpl.replace(/\{\{#(\w+)\}\}([\s\S]*?)\{\{\/\1\}\}/g, (m, k, inner) => (ctx[k] ? inner : ''));
    tpl = tpl.replace(/\{\{\{(\w+)\}\}\}/g, (m, k) => ctx[k] ?? '');
    tpl = tpl.replace(/\{\{(\w+)\}\}/g, (m, k) => esc(ctx[k] ?? ''));
    return tpl;
};

const amd = (names) => names.map((n) => `<script>${fs.readFileSync(path.join(PLUGIN, 'amd/build', n + '.min.js'), 'utf8')
    .replace(/\/\/# sourceMappingURL=.*$/m, '')}</script>`).join('\n');

const loader = (extra) => `<script>
window.__mods = {};
window.define = function(n, d, f) { window.__mods[n] = f.apply(null, d.map(function(x) { return window.__mods[x]; })); };
window.__mock = ${JSON.stringify(extra)};
window.define('core/notification', [], function() { return {__esModule: true, default: {exception: function(e) { console.error(e); }}}; });
window.__local = function(n, args) { var r = {args: args}; var m = window.__mock;
  var json = function(v) { return Promise.resolve({data: JSON.stringify(v)}); };
  if (n === 'poll') { return json(m.poll); }
  if (n === 'get_session') { return json(m.detail[r.args.userid] || m.detail.default); }
  if (n === 'list_notes') { return json(m.notes); }
  if (n === 'list_messages') { return json(m.messages); }
  if (n === 'get_report') { return Promise.resolve({verdict: 'minor', html: m.reporthtml, markdown: m.reportmd, data: '{}'}); }
  if (n === 'upload_live_frame') { return Promise.resolve({live: true}); }
  if (n === 'beat') { return Promise.resolve(m.beat || {ok: true, locked: false, commands: '[]'}); }
  if (n === 'share_report') { return json([]); }
  if (n === 'get_live_frame') { return Promise.resolve(m.live || {state: 'waiting', image: '', time: 0, interval: 2}); }
  return Promise.resolve({data: '{}', ok: true, config: JSON.stringify(m.poll.config)});
};
window.define('core/ajax', [], function() { return {__esModule: true, default: {call: function(reqs) { return reqs.map(function(r) {
  var n = r.methodname.replace('local_examheartbeat_', ''); (window.__calls = window.__calls || []).push(n);
  return window.__local(n, r.args);
}); }}}; });
</script>`;

const head = (extra = '') => `<!DOCTYPE html><html><head><meta charset="utf-8">
<link rel="stylesheet" href="file://${BS}"><link rel="stylesheet" href="file://${FA}">
<link rel="stylesheet" href="file://${PLUGIN}/styles.css">
<style>
:root{--bs-font-sans-serif:Inter,"Segoe UI",Roboto,sans-serif;--bs-body-font-size:.9375rem;--bs-primary:#0f6cbf;--bs-link-color:#0f6cbf}
body{font-family:Inter,"Segoe UI",Roboto,sans-serif;background:#fff;color:#1d2125}
.btn-primary{background:#0f6cbf!important;border-color:#0f6cbf!important;color:#fff!important;background-image:none!important}
.btn-secondary{background:#ced4da!important;border-color:#ced4da!important;color:#1d2125!important;background-image:none!important}
h1,h2,h3,h4,h5,h6,.h1,.h2,.h3,.h4,.h5{color:#1d2125;font-weight:700}
.ehb h1,.ehb h2,.ehb h3{color:inherit}
a{color:#0f6cbf}
.alert-info{background:#def2f8!important;border-color:#c9e7f1!important;color:#1d2125!important}
.alert-info h3{color:#1d2125}
.form-check-input:checked{background-color:#0f6cbf;border-color:#0f6cbf}
.table{font-size:.9rem}
.ehb-stu .ehb-stu-msg-foot .btn{background:var(--lvl)!important;border-color:var(--lvl)!important}
.navbar.mdl{background:#fff;border-bottom:1px solid #dee2e6;height:60px;padding:0 1.25rem;display:flex;align-items:center;gap:1.5rem}
.mdl-logo{font-weight:700;font-size:1.25rem;color:#f98012}
.mdl-nav a{color:#1d2125;text-decoration:none;margin-right:1.25rem;font-size:.95rem}
.mdl-nav a.on{border-bottom:3px solid #0f6cbf;padding-bottom:17px}
.mdl-avatar{margin-left:auto;width:34px;height:34px;border-radius:50%;background:#e9ecef;display:grid;place-items:center;font-size:.8rem;font-weight:600}
.mdl-page{max-width:1180px;margin:0 auto;padding:1.5rem 1.25rem}
.mdl-crumb{font-size:.85rem;color:#6a737b;margin-bottom:.5rem}
.mdl-sec{display:flex;gap:1.5rem;border-bottom:1px solid #dee2e6;margin:1rem 0 1.25rem;font-size:.92rem}
.mdl-sec a{color:#1d2125;text-decoration:none;padding:.6rem 0}.mdl-sec a.on{border-bottom:3px solid #0f6cbf;font-weight:600}
.que{display:flex;gap:1rem;margin-bottom:1.5rem}
.que .info{width:130px;flex:none;background:#f8f9fa;border:1px solid #dee2e6;border-radius:.5rem;padding:.75rem;font-size:.85rem}
.que .content{flex:1;background:#e7f3f5;border-radius:.5rem;padding:1.25rem;color:#001a1e}
.qnblock{width:260px;flex:none;border:1px solid #dee2e6;border-radius:.5rem;padding:1rem;font-size:.85rem;align-self:flex-start}
.qn_buttons{display:flex;flex-wrap:wrap;gap:6px;margin:.75rem 0}
.qnbutton{width:30px;height:38px;border:1px solid #8f959e;border-radius:4px;display:grid;place-items:center;font-size:.8rem;position:relative}
.qnbutton.answersaved{background:linear-gradient(#fff 60%,#8f959e 60%)}
.qnbutton.thispage{border-width:2px;border-color:#1d2125}
</style>${extra}</head>`;

const dashboard = (opts = {}) => {
    const tpl = fs.readFileSync(path.join(PLUGIN, 'templates/monitor.mustache'), 'utf8');
    const caps = {view: true, message: true, override: true, viewscreens: true, configure: true, annotate: true, report: true, share: true};
    const cfg = {
        cmid: 77, quizid: 1, name: 'Anatomy final', course: 'ANAT101', interval: 3600, caps,
        roles: [{id: 5, name: 'Extra time candidate'}], config: mock.config,
        categories: ['technical', 'connectivity', 'power', 'seb', 'camera', 'device', 'identity', 'behaviour', 'accessibility',
            'content', 'environment', 'other'],
        alerttypes: {}, urls: {course: '#', quiz: '#', overrides: '#', results: '#', ops: '#', export: '#'},
        open: opts.open || '', userid: 1, strings: strings.monitor,
    };
    const body = render(tpl, {
        name: 'Anatomy final', course: 'Anatomy 101', courseurl: '#', opsurl: '#', canconfigure: true, canreport: true,
        canannotate: true, canmessage: true, learnersurl: '#', configjson: JSON.stringify(cfg),
    });
    return head() + `<body class="ehb-page" style="margin:0">${loader(opts.mock)}${body}
${amd(['util', 'api', 'charts', 'sound', 'panels', 'monitor'])}
<script>try { localStorage.clear(); ${opts.theme ? `localStorage.setItem('ehb_theme', JSON.stringify('${opts.theme}'));` : ''} } catch (e) {}
window.__mods['local_examheartbeat/monitor'].init({cmid: 77});</script></body></html>`;
};

const moodleTop = (active) => `<div class="navbar mdl"><span class="mdl-logo">moodle</span>
<div class="mdl-nav"><a href="#">Home</a><a href="#">Dashboard</a><a href="#" class="on">My courses</a>${active === 'admin'
    ? '<a href="#">Site administration</a>' : ''}</div><div class="mdl-avatar">${active === 'admin' ? 'MP' : 'LW'}</div></div>`;

const quizAttempt = (opts = {}) => head() + `<body id="page-mod-quiz-attempt">${moodleTop()}
<div class="mdl-page"><div class="mdl-crumb">Anatomy 101 / Anatomy final</div><h2 class="h3 mb-3">Anatomy final</h2>
<div style="display:flex;gap:1.5rem"><div style="flex:1">
<div class="que"><div class="info"><div class="fw-bold">Question 12</div><div>Not yet answered</div><div class="text-muted">Marked out of 1.00</div></div>
<div class="content"><p>Which nerve supplies the deltoid muscle?</p>
${['Radial nerve', 'Axillary nerve', 'Musculocutaneous nerve', 'Suprascapular nerve'].map((o, i) =>
    `<div class="form-check mb-1"><input class="form-check-input" type="radio" name="q" ${i === 1 ? 'checked' : ''}><label class="form-check-label">${String.fromCharCode(97 + i)}. ${o}</label></div>`).join('')}
</div></div>
<div class="que"><div class="info"><div class="fw-bold">Question 13</div><div>Not yet answered</div><div class="text-muted">Marked out of 1.00</div></div>
<div class="content"><p>Name the bone that articulates with the head of the humerus.</p><input class="form-control" style="max-width:320px" value=""></div></div>
<div class="d-flex justify-content-between"><button class="btn btn-secondary">Previous page</button><button class="btn btn-primary">Next page</button></div>
</div><div class="qnblock"><div class="fw-bold">Quiz navigation</div><div class="qn_buttons">
${Array.from({length: 30}, (_, i) => `<span class="qnbutton ${i < 11 ? 'answersaved' : ''} ${i === 11 ? 'thispage' : ''}">${i + 1}</span>`).join('')}
</div><a href="#">Finish attempt ...</a><div class="mt-2 text-muted">Time left 0:24:51</div></div></div></div>
<div id="ehb-beacon-config" hidden data-config='${JSON.stringify({interval: 15, screenmode: opts.screenmode || 0, shotinterval: 30, cameramode: 0,
    strings: strings.student}).replace(/'/g, '&#39;')}'></div>
${loader({beat: opts.beat || {ok: true, locked: false, commands: '[]'}, poll: {config: {}}})}
${opts.beacon === false ? '' : amd(['util', 'api', 'beacon']) + `<script>window.__mods['local_examheartbeat/beacon'].init({attemptid: 5});</script>`}
</body></html>`;

// The separate screen sharing window, as capture.php draws it in Moodle's pop-up layout.
const capturePage = () => head() + `<body style="background:#f4f6fa">
<div id="ehb-beacon-config" hidden data-config='${JSON.stringify({role: 'capture', interval: 15, screenmode: 2, shotinterval: 10,
    screenshots: 1, liveview: 1, cameramode: 0, ice: [], quiz: 'Anatomy final', strings: strings.student}).replace(/'/g, '&#39;')}'></div>
${loader({beat: {ok: true}, poll: {config: {}}})}
${amd(['util', 'api', 'beacon'])}<script>window.__mods['local_examheartbeat/beacon'].init({attemptid: 5});</script>
</body></html>`;

module.exports = {dashboard, quizAttempt, capturePage, head, moodleTop, strings, mock, esc, PLUGIN};
