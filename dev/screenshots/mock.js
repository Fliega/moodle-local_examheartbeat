// Mock exam data for the README screenshots. Everything here is invented: names, times and numbers.
const NOW = Math.floor(new Date('2026-12-07T10:21:30+01:00').getTime() / 1000);

const people = [
    ['Daniel Kim', 'lost'], ['Omar Said', 'active'], ['Noor Ali', 'active'], ['Amira Haddad', 'active'], ['Hugo Silva', 'idle'],
    ['Liam Walsh', 'away'], ['Rosa Gomez', 'active'], ['Farid Nasser', 'active'], ['Will Turner', 'active'], ['Quinn Davis', 'active'],
    ['Kavya Rao', 'active'], ['Elena Petrova', 'active'], ['Vera Ionescu', 'active'], ['Priya Nair', 'active'], ['Jonas Weber', 'active'],
    ['Imani Brown', 'active'], ['Chloe Martin', 'active'], ['Tara Novak', 'active'], ['Ben Okafor', 'active'], ['Sami Khan', 'active'],
    ['Mina Sato', 'active'], ['Grace Liu', 'active'], ['Yara Aziz', 'active'], ['Leo Fischer', 'finished'],
];

const rnd = (() => {
    let s = 7;
    return () => {
        s = (s * 16807) % 2147483647;
        return s / 2147483647;
    };
})();

const platforms = [['Windows', 'desktop', 'Chrome 141'], ['macOS', 'desktop', 'Safari 19'], ['Windows', 'desktop', 'Edge 141'],
    ['macOS', 'desktop', 'Chrome 141'], ['iPadOS', 'tablet', 'Safari 19'], ['Windows', 'desktop', 'Safe Exam Browser 3.9']];

const sessions = people.map(([name, status], i) => {
    const p = platforms[i % platforms.length];
    const total = 30;
    const answered = status === 'finished' ? 30 : Math.round(4 + rnd() * 20);
    const seb = p[2].startsWith('Safe') ? 1 : 0;
    return {
        id: 100 + i, userid: 200 + i, name, initials: name.split(' ').map((w) => w[0]).join(''),
        attemptid: 500 + i, attemptno: 1, status, lastbeat: status === 'lost' ? NOW - 140 : NOW - Math.round(rnd() * 12),
        started: NOW - 2400 - Math.round(rnd() * 300), idle: status === 'idle' ? 190 : Math.round(rnd() * 30),
        page: Math.min(9, Math.floor(answered / 3)), answered, total, progress: Math.round(answered * 100 / total),
        timeleft: null, deadline: status === 'finished' ? null : NOW + 900 + Math.round(rnd() * 900),
        visible: status !== 'away', focused: status !== 'away', fullscreen: seb === 1, ip: `10.20.4.${30 + i}`,
        risk: [38, 22, 14, 6, 9, 18][i] || Math.round(rnd() * 6), alerts: 0, maxsev: 0,
        screen: i % 4 === 3 ? 0 : 2, locked: false, blocked: false, override: i === 7,
        tabswitches: i === 2 ? 4 : (i === 5 ? 2 : 0), focuslosses: i === 5 ? 5 : Math.round(rnd() * 2), copies: i === 1 ? 1 : 0,
        pastes: 0, ipchanges: 0, reloads: i === 0 ? 2 : 0, ua: p[2], seb: seb === 1, sebver: seb ? '3.9.0' : '', platform: p[0],
        form: p[1], byod: i % 3 === 0 ? 1 : 0, battery: p[1] === 'tablet' ? 14 : (i % 5 === 1 ? 62 : -1), charging: i % 5 === 1 ? 0 : -1,
        nettype: '4g', latency: i === 1 ? 2900 : 120 + Math.round(rnd() * 200), lag: i === 4 ? 9000 : Math.round(rnd() * 400),
        cam: 0, restarts: i === 10 ? 2 : 0,
    };
});
sessions[3].battery = 12;
sessions[3].charging = 0;

const alertDefs = [
    [1, 'slownet', 3, 'Omar Said'], [0, 'lost', 3, 'Daniel Kim'], [3, 'batterylow', 2, 'Amira Haddad'],
    [4, 'inactive', 2, 'Hugo Silva'], [2, 'tabswitch', 2, 'Noor Ali'],
];
const alerts = alertDefs.map(([i, type, severity], k) => ({
    id: 900 + k, session: sessions[i].id, userid: sessions[i].userid, name: sessions[i].name, type, severity, status: 0,
    count: type === 'slownet' ? 2 : 1, data: {}, note: '', created: NOW - 200 + k * 30, modified: NOW - 60 + k * 10,
}));
for (const a of alerts) {
    const s = sessions.find((x) => x.id === a.session);
    s.alerts++;
    s.maxsev = Math.max(s.maxsev, a.severity);
}

const evTypes = [['tabhidden', 2], ['tabvisible', 1], ['page', 1], ['blur', 1], ['focus', 1], ['snapshot_taken', 1], ['idle', 2],
    ['copy', 2], ['screenshare_started', 1], ['started', 1]];
let eid = 4000;
const events = [];
for (let k = 0; k < 70; k++) {
    const s = sessions[Math.floor(rnd() * sessions.length)];
    const [type, severity] = evTypes[Math.floor(rnd() * evTypes.length)];
    events.push({id: eid++, session: s.id, userid: s.userid, name: s.name, type, severity, detail: type === 'page' ? 'Page 4' : '',
        actor: '', time: NOW - 2000 + k * 28});
}
events.push({id: eid++, session: sessions[0].id, userid: sessions[0].userid, name: 'Daniel Kim', type: 'lost', severity: 3, detail: '',
    actor: '', time: NOW - 50});
events.push({id: eid++, session: sessions[5].id, userid: sessions[5].userid, name: 'Liam Walsh', type: 'message_sent', severity: 1,
    detail: 'Stay on the exam', actor: 'Ms Proctor', time: NOW - 30});

const kpis = {total: sessions.length, active: 0, idle: 0, away: 0, lost: 0, finished: 0, answered: 0, questions: 0};
for (const s of sessions) {
    kpis[s.status]++;
    if (s.status !== 'finished') {
        kpis.answered += s.answered;
        kpis.questions += s.total;
    }
}
kpis.live = kpis.active + kpis.idle + kpis.away + kpis.lost;
kpis.avgprogress = Math.round(kpis.answered * 100 / kpis.questions);
kpis.alertcounts = {1: 0, 2: 3, 3: 2};

const series = [];
for (let m = 29; m >= 0; m--) {
    series.push({t: NOW - NOW % 60 - m * 60, beats: 80 + Math.round(rnd() * 20) - (m < 3 ? 6 : 0), active: 20 + Math.round(rnd() * 2)});
}

const config = {enabled: 1, interval: 15, idlesecs: 120, lostsecs: 60, stucksecs: 300, tabswitchlimit: 3, focuslimit: 6, pastelimit: 3,
    ipmode: 1, screenmode: 2, screenshots: 1, shotinterval: 10, liveview: 1, timelowsecs: 300, fastpercent: 15, notifyteachers: 0, batterylow: 20, latencyms: 2000,
    lagms: 8000, cameramode: 0, sebcheck: 1};

const poll = {
    now: NOW, quiz: {id: 1, cmid: 77, name: 'Anatomy final', timelimit: 3600, timeopen: NOW - 3000, timeclose: NOW + 3600},
    config, sebrequired: false, sessions, alerts, events, kpis, series, lastevent: eid,
};

const notes = [
    {id: 1, userid: 200, name: 'Daniel Kim', author: 'Ms Proctor', alertid: 901, category: 'connectivity', severity: 2, status: 2,
        showstopper: false, escalatedto: '', location: 'Room B2, seat 14', summary: 'Laptop dropped off the exam wifi',
        detail: 'Wifi icon showed no connection. Rejoined the network.', resolution: 'Moved to a spare lab PC, attempt continued.',
        occurred: NOW - 160, resolved: NOW - 40, created: NOW - 150, modified: NOW - 40},
    {id: 2, userid: 203, name: 'Amira Haddad', author: 'Mr Lee', alertid: 902, category: 'power', severity: 1, status: 3,
        showstopper: false, escalatedto: '', location: 'Room B2, seat 3', summary: 'Battery at 12%',
        detail: '', resolution: 'Charger brought from the desk.', occurred: NOW - 400, resolved: NOW - 330, created: NOW - 390, modified: NOW - 330},
    {id: 3, userid: 0, name: '', author: 'Ms Proctor', alertid: 0, category: 'environment', severity: 1, status: 1, showstopper: false,
        escalatedto: 'Facilities', location: 'Room B2', summary: 'Fire alarm test announced for 11:00', detail: 'Facilities will postpone it.',
        resolution: '', occurred: NOW - 900, resolved: 0, created: NOW - 900, modified: NOW - 600},
    {id: 4, userid: 201, name: 'Omar Said', author: 'Mr Lee', alertid: 0, category: 'seb', severity: 3, status: 0, showstopper: false,
        escalatedto: '', location: 'Remote', summary: 'Safe Exam Browser froze on question 12', detail: 'Restarted twice.',
        resolution: '', occurred: NOW - 700, resolved: 0, created: NOW - 690, modified: NOW - 690},
];

const messages = [
    {id: 11, time: NOW - 900, subject: 'Time check', body: 'Thirty minutes left. Check you have answered every question.', level: 'info',
        style: 'toast', requireack: false, userid: 0, target: '', by: 'Ms Proctor', delivered: 22, acked: 0, expected: 23},
    {id: 12, time: NOW - 30, subject: 'Stay on the exam', body: 'Please stay on the exam page. Leaving it is recorded.', level: 'warning',
        style: 'modal', requireack: true, userid: 205, target: 'Liam Walsh', by: 'Ms Proctor', delivered: 1, acked: 1, expected: 1},
];

const detail = (userid, screens) => {
    const s = sessions.find((x) => x.userid === userid);
    return {
        now: NOW, userid, name: s.name, session: s.id,
        events: events.filter((e) => e.userid === userid).concat([
            {id: 1, session: s.id, userid, name: s.name, type: 'started', severity: 1, detail: '', actor: '', time: s.started},
            {id: 2, session: s.id, userid, name: s.name, type: 'screenshare_started', severity: 1, detail: '', actor: '', time: s.started + 20},
            {id: 3, session: s.id, userid, name: s.name, type: 'tabhidden', severity: 2, detail: '', actor: '', time: NOW - 400},
            {id: 4, session: s.id, userid, name: s.name, type: 'tabvisible', severity: 1, detail: '', actor: '', time: NOW - 390},
            {id: 5, session: s.id, userid, name: s.name, type: 'reload', severity: 1, detail: '', actor: '', time: NOW - 300},
        ]).sort((a, b) => a.time - b.time),
        alerts: alerts.filter((a) => a.userid === userid), screens, canscreens: true,
        override: null, roles: [{id: 5, name: 'Extra time candidate', has: false}],
        lock: {locked: false, blocked: false}, risk: s.risk, firstip: s.ip, lastip: s.ip, useragent: `Mozilla/5.0 (${s.platform}) ${s.ua}`,
        hiddensecs: 34, beats: 162,
    };
};

module.exports = {NOW, poll, notes, messages, detail, sessions, config};
