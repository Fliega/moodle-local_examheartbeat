// Takes every README screenshot in the Day theme. Run: node shoot.js
const {chromium} = require('/opt/node22/lib/node_modules/playwright');
const fs = require('fs');
const {execSync} = require('child_process');
const P = require('./pages');
const m = P.mock;
const OUT = P.PLUGIN + '/docs/images/';
const TMP = '/tmp/ehbshots/';
fs.mkdirSync(TMP, {recursive: true});

const clock = (t) => new Date(t * 1000).toLocaleTimeString('en-GB', {timeZone: 'Europe/Zurich'});

(async() => {
    const browser = await chromium.launch();
    const errors = [];
    const page = async(html, w = 1500, h = 900, name = 'page') => {
        const file = TMP + name + '.html';
        fs.writeFileSync(file, html);
        const p = await browser.newPage({viewport: {width: w, height: h}, deviceScaleFactor: 1, timezoneId: 'Europe/Zurich'});
        p.on('pageerror', (e) => errors.push(name + ': ' + e.message));
        p.on('console', (c) => c.type() === 'error' && errors.push(name + ': ' + c.text()));
        await p.goto('file://' + file);
        await p.waitForTimeout(900);
        return p;
    };
    const shot = async(p, name, clip) => {
        await p.screenshot({path: OUT + name + '.png', clip});
        console.log('saved', name);
    };

    // 1. Pictures of a learner's screen, used for screenshots and live view.
    const screens = [];
    for (let q = 0; q < 6; q++) {
        const p = await page(P.quizAttempt({beacon: false}).replace('Question 12', `Question ${10 + q}`), 1280, 800, 'screen' + q);
        const buf = await p.screenshot({type: 'jpeg', quality: 60});
        screens.push('data:image/jpeg;base64,' + buf.toString('base64'));
        await p.close();
    }
    const shotlist = screens.map((src, i) => ({id: i + 1, time: m.NOW - 600 + i * 30, reason: i === 4 ? 'requested' : 'periodic',
        url: src, width: 1280, height: 800}));

    // 2. The dashboard.
    const md = fs.readFileSync(P.PLUGIN + '/docs/images/sample-report.md', 'utf8');
    fs.writeFileSync(TMP + 'r.md', md);
    const reporthtml = execSync(`python3 -c "import markdown,sys;print(markdown.markdown(open('${TMP}r.md').read(), extensions=['tables']))"`).toString();
    const detail = {default: m.detail(200, shotlist.slice(0, 4))};
    m.sessions.forEach((s) => {
        detail[s.userid] = m.detail(s.userid, shotlist);
    });
    const mockdata = {poll: m.poll, notes: m.notes, messages: m.messages, detail, reporthtml, reportmd: md,
        live: {state: 'live', image: screens[2].split(',')[1], time: m.NOW - 1, interval: 2}};
    const dash = (theme) => P.dashboard({mock: mockdata, theme});

    let p = await page(dash(), 1500, 900, 'wall');
    await shot(p, 'wall');
    for (const view of ['table', 'lanes', 'devices']) {
        await p.click(`.ehb-views [data-view="${view}"]`);
        await p.waitForTimeout(500);
        await shot(p, view);
    }
    await p.click('.ehb-views [data-view="wall"]');
    await p.waitForTimeout(300);
    await p.getByText('Daniel Kim', {exact: true}).first().click();
    await p.waitForTimeout(800);
    await shot(p, 'drawer');
    await p.click('.ehb-drawer [data-tab="screens"]');
    await p.waitForTimeout(500);
    await p.click('.ehb-drawer [data-act="shotstep"][data-step="-1"]');
    await p.click('.ehb-drawer [data-act="shotstep"][data-step="-1"]');
    await shot(p, 'drawer-screens');
    await p.click('.ehb-drawer [data-act="live"]');
    await p.waitForTimeout(1200);
    await shot(p, 'drawer-live');
    await p.click('.ehb-drawer [data-act="close"]');
    await p.waitForTimeout(300);
    await p.click('[data-action="broadcast"]');
    await p.waitForTimeout(600);
    await shot(p, 'broadcast');
    await p.keyboard.press('Escape');
    await p.close();

    p = await page(dash(), 1500, 900, 'incidents');
    await p.click('[data-action="incidents"]');
    await p.waitForTimeout(800);
    await shot(p, 'incidents');
    await p.close();

    p = await page(dash(), 1500, 900, 'report');
    await p.click('[data-action="report"]');
    await p.waitForTimeout(900);
    await shot(p, 'report');
    await p.close();

    p = await page(dash('dusk'), 1500, 900, 'dusk');
    await shot(p, 'dusk');
    await p.close();

    // 3. What the learner sees.
    const msg = {ok: true, locked: false, blocked: false, lockmessage: '', live: false, commands: JSON.stringify([{id: 1, type: 'message',
        payload: JSON.stringify({subject: 'Stay on the exam', body: 'Please stay on the exam page. Leaving it is recorded.',
            level: 'warning', style: 'modal', requireack: true})}])};
    p = await page(P.quizAttempt({beat: msg}), 1200, 720, 'student-modal');
    await shot(p, 'student-modal');
    await p.close();
    const two = {ok: true, locked: false, blocked: false, lockmessage: '', live: false, commands: JSON.stringify([
        {id: 2, type: 'message', payload: JSON.stringify({subject: 'Time check', body: 'Thirty minutes left. Check you have answered every question.',
            level: 'info', style: 'toast', requireack: false})},
        {id: 3, type: 'message', payload: JSON.stringify({subject: 'Fire alarm test at 11:00', body: 'Stay seated and keep working. The timer is not affected and your answers are saved.',
            level: 'critical', style: 'drawer', requireack: true})}])};
    p = await page(P.quizAttempt({beat: two}), 1200, 720, 'student-messages');
    await shot(p, 'student-messages');
    await p.close();
    const asked = {ok: true, locked: false, blocked: false, lockmessage: '', live: false, screenrequest: true,
        commands: JSON.stringify([{id: 9, type: 'askscreen', payload: '{}'}])};
    p = await page(P.quizAttempt({beat: asked}), 1200, 720, 'student-asked');
    await shot(p, 'student-asked');
    await p.close();
    p = await page(P.quizAttempt({}), 1200, 720, 'student-help');
    await p.click('[data-action="help"]');
    await p.fill('#ehb-help-text', 'My laptop battery is almost empty.');
    await shot(p, 'student-help');
    await p.close();
    const blocked = {ok: true, locked: true, blocked: true, lockmessage: '', live: false, commands: '[]'};
    p = await page(P.quizAttempt({beat: blocked}), 1200, 720, 'student-blocked');
    await shot(p, 'student-blocked');
    await p.close();
    // The separate sharing window, and the badge while sharing (with Stop sharing).
    p = await page(P.capturePage(), 520, 560, 'student-window');
    await shot(p, 'student-window');
    await p.close();
    p = await page(P.quizAttempt({}), 1200, 720, 'student-sharing');
    await p.evaluate(() => {
        document.querySelector('[data-region="sharelabel"]').hidden = false;
        document.querySelector('.ehb-stu-stopbtn').hidden = false;
    });
    await shot(p, 'student-sharing');
    await p.close();

    // Live view sign: a real browser shows it once the screen is shared and a proctor watches.
    p = await page(P.quizAttempt({}), 1200, 720, 'student-live');
    await p.evaluate(() => {
        const l = document.querySelector('[data-region="livelabel"]');
        l.hidden = false;
        l.closest('.ehb-stu-badge').classList.add('is-live');
    });
    await shot(p, 'student-live');
    await p.close();

    // 4. Quiz start page: the learner notice, and the staff link.
    const noticeHtml = execSync(`php ${__dirname}/notice.php ${P.PLUGIN}`).toString();
    const quizView = (inner, who) => P.head() + `<body id="page-mod-quiz-view">${P.moodleTop(who)}<div class="mdl-page" role="main">
        <div class="mdl-crumb">Anatomy 101</div><h2 class="h3">Anatomy final</h2>
        <div class="mdl-sec"><a class="on" href="#">Quiz</a><a href="#">Settings</a><a href="#">Questions</a><a href="#">Results</a><a href="#">More</a></div>
        <p>Opens: Monday, 7 December 2026, 9:30<br>Closes: Monday, 7 December 2026, 12:00</p>
        <p>Time limit: 1 hour<br>Grading method: Highest grade</p>
        <div class="d-flex gap-2 align-items-center"><div class="quizattempt"><div class="quizstartbuttondiv">
        <button class="btn btn-primary">Attempt quiz</button></div></div><a class="btn btn-secondary" href="#">Back to the course</a></div>
        ${inner}</div></body></html>`;
    p = await page(quizView(noticeHtml, 'student'), 1200, 760, 'prenotice');
    await shot(p, 'start-notice');
    await p.close();
    const pill = `<div class="ehb ehb-qlink" data-theme="light"><a class="ehb-qlink-main is-live" href="#"><span class="ehb-dot ehb-dot-live"></span>
        ${P.esc(P.strings.all.qlink_live.replace('{$a}', '23'))}</a><a class="ehb-qlink-sub" href="#">${P.esc(P.strings.all.openreport)}</a>
        <a class="ehb-qlink-sub" href="#">${P.esc(P.strings.all.lr_listlink)}</a></div>`;
    p = await page(quizView(pill, 'admin'), 1200, 640, 'quiz-page-link');
    await shot(p, 'quiz-page-link');
    await p.close();

    // 5. The pages for after the exam.
    const report = (title, inner) => P.head() + `<body>${P.moodleTop('admin')}<div class="mdl-page"><div class="mdl-crumb">Anatomy 101 / Anatomy final</div>
        <h2 class="h3 mb-3">${P.esc(title)}</h2>${inner}</div></body></html>`;
    const btn = (label, primary) => `<a class="btn ${primary ? 'btn-primary' : 'btn-secondary'} me-2 mb-2" href="#">${P.esc(label)}</a>`;
    const S = P.strings.all;
    const info = (text, kind = 'info') => `<div class="alert alert-${kind}">${P.esc(text)}</div>`;
    const expires = S.lr_expires.replace('{$a->days}', '90').replace('{$a->date}', '7 March 2027');
    const rows = m.sessions.slice().sort((a, b) => a.name.localeCompare(b.name)).map((s, i) => {
        const shots = s.screen === 2 ? 60 + (i * 7) % 40 : 0;
        const al = s.alerts ? `<span class="badge ${s.maxsev >= 3 ? 'bg-danger' : 'bg-warning text-dark'}">${s.alerts}</span>` : '0';
        return `<tr><td>${P.esc(s.name)}</td><td>1</td><td>${s.status === 'finished' ? 'Finished' : 'Finished'}</td>
            <td>${clock(s.started).slice(0, 5)}, 7 Dec</td><td>${40 + (i * 3) % 18} mins</td><td>${(6 + (i * 13) % 40 / 10).toFixed(2)} / 10.00</td>
            <td>${s.risk}</td><td>${al}</td><td>${[0, 3, 1].includes(i) ? 1 : 0}</td><td>${shots ? `<a href="#">${shots}</a>` : '0'}</td>
            <td>${P.esc(s.ua)}${s.seb ? ' · SEB' : ''}</td><td><a href="#">${P.esc(S.lr_open)}</a></td></tr>`;
    }).join('');
    const learners = report(S.lr_listtitle.replace('{$a}', 'Anatomy final'), `<div class="mb-3">${btn(S.openmonitor)}${btn(S.openreport)}
        ${btn(S.sg_zipall.replace('{$a}', '1,412'), true)}</div>${info(expires)}<p class="text-muted">${P.esc(S.lr_listintro)}</p>
        <input class="form-control mb-3" style="max-width:320px" placeholder="Search">
        <table class="table table-sm table-striped"><thead><tr>${['Learner', 'Attempt', 'Status', 'Started', 'Time used', 'Grade', 'Risk',
            'Alerts', 'Incident log', 'Screens', 'Device', ''].map((h) => `<th>${h}</th>`).join('')}</tr></thead><tbody>${rows}</tbody></table>`);
    p = await page(learners, 1400, 900, 'learners');
    await shot(p, 'learners');
    await p.close();

    const figs = Array.from({length: 12}, (_, i) => `<figure class="col-12 col-sm-6 col-lg-4 col-xl-3 mb-3"><a href="#">
        <img src="${screens[i % 6]}" class="img-fluid border rounded"></a><figcaption class="small text-muted mt-1">
        ${clock(m.NOW - 2400 + i * 30)}, 7 Dec 2026 · ${i === 7 ? S.js_shot_requested : S.js_shot_periodic}</figcaption></figure>`).join('');
    const gallery = report(S.sg_title.replace('{$a->name}', 'Daniel Kim').replace('{$a->quiz}', 'Anatomy final'),
        `<div class="mb-3">${btn(S.lr_back)}${btn(S.lr_open)}${btn(S.sg_zip.replace('{$a}', '84'), true)}</div>${info(expires)}
        <p class="text-muted">${P.esc(S.sg_intro.replace('{$a->total}', '84').replace('{$a->attempt}', '1').replace('{$a->from}', '7 December 2026, 09:41:12'))}</p>
        <div class="row">${figs}</div>`);
    p = await page(gallery, 1400, 900, 'gallery');
    await shot(p, 'gallery');
    await p.close();

    const lrbody = execSync(`php ${__dirname}/learnerreport.php ${P.PLUGIN}`).toString()
        .replace(/http:\/\/x\/(\d+)\.jpg/g, (s, n) => screens[(Number(n) - 1) % 6]);
    const lr = report('', `<div class="mb-3">${btn(S.lr_back)}${btn(S.lr_download_images, true)}${btn(S.lr_download)}
        ${btn(S.sg_zip.replace('{$a}', '84'))}${btn(S.lr_review)}</div>${info(expires)}${lrbody}`).replace('<h2 class="h3 mb-3"></h2>', '');
    p = await page(lr, 1400, 1500, 'learner-report');
    await shot(p, 'learner-report');
    await p.close();

    await browser.close();
    console.log('errors:', errors.length ? errors : 'none');
})();
