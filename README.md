<div align="center">

# Moodle Exam Heartbeat

### Mission control for Moodle exams.

**Watch every learner live. Catch problems before they become complaints. Hand management a finished report before the room has emptied.**

![Moodle](https://img.shields.io/badge/Moodle-5.0%20%7C%205.1-f98012?logo=moodle&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777bb4?logo=php&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5-7952b3?logo=bootstrap&logoColor=white)
![License](https://img.shields.io/badge/license-GPL%20v3%2B-blue)
![Maturity](https://img.shields.io/badge/maturity-beta-orange)
![Version](https://img.shields.io/badge/version-1.4.1-informational)
![AMD](https://img.shields.io/badge/AMD-prebuilt-success)
![Author](https://img.shields.io/badge/by-Fliega-ff5a5f)

`local_examheartbeat` · Author: [Fliega](https://github.com/Fliega) · © 2026 Fliega

![The live wall](docs/images/wall.png)

</div>

---

## Why this exists

An exam goes wrong in quiet ways. A wifi access point restarts and a whole row of learners freezes. Safe Exam Browser hangs on question 12. A tablet dies at 4% battery. Somebody's connection moves to a different network halfway through. By the time a learner raises a hand, minutes are gone and the complaint is already written.

**Exam Heartbeat gives proctors, teachers, support and management one live screen for all of it**, and one finished report afterwards. No page hopping, no spreadsheets, no cross writing between teams.

| Before | With Exam Heartbeat |
|---|---|
| "Did anyone else lose connection?" | A mass loss alert appears in seconds |
| Five Moodle pages to extend one learner's time | One button in the learner drawer |
| Notes on paper, emailed to support afterwards | An incident log with owner, status and a share link |
| Report written the next morning from memory | A report with a verdict, generated on demand |
| "SEB crashed" with no evidence | Restart counts, stalls, battery and latency per learner |

---

## Highlights

- 💓 **A live heartbeat from every learner** with delta polling, a heart-monitor trace and a wall of tiles that reorders itself by who needs you most.
- 🚨 **26 alert types with three severities**: lost, stuck, inactive, IP changed, second device, tab switching, copy and paste, battery, slow network, browser freeze, camera, missing Safe Exam Browser and more.
- 📣 **Push a message to one learner, a selection, or everyone** as a toast, a side drawer or a pop up, with optional "I understand" confirmation and a delivery receipt.
- 🔒 **Lock a screen** or **block a learner from continuing**, with an on screen explanation, and optionally end the attempt on the server.
- 🎛️ **A one stop shop**: extend time, create overrides, grant roles, end attempts, jump to results, all from the learner drawer.
- 🛡️ **Safe Exam Browser and bring your own device aware**: SEB use, platform, form factor, battery, connection quality, freezes and restarts.
- 🖥️ **Optional, consent based screen sharing** with screenshots at a set interval, a **live view** of a shared screen that is never recorded, and a **camera liveness check** that never sends a picture.
- 🧾 **After the exam**: a learner list, every screenshot with ZIP download, and a full report per learner, for as long as you keep the data.
- 📢 **Learners know before they start**: a notice above the start button says exactly what is monitored, how often screenshots are taken, who sees them and how long they are kept.
- 📋 **An incident log** that records what, when and where, who owns it, whether it was escalated, addressed or a show stopper, with a full audit trail.
- 📊 **An exam report with a verdict**: outages, unanswered questions, overshoots, exceptions, plus real psychometrics (mean, median, SD, skewness, kurtosis, confidence interval, Cronbach alpha, standard error of measurement, item facility and discrimination).
- 🔗 **Share it with people outside Moodle** by email or by an expiring, revocable, anonymised read only link.
- ⌨️ **Built for speed**: command palette (Ctrl+K), keyboard shortcuts, five themes (Day by default, Dusk, Night, Minimal, match-my-device) with six accent colours, privacy blur, full screen wall mode.
- 📦 **Ready to install**: AMD modules are prebuilt, so there is no grunt step.

---

## A tour

The pictures below are mockups made from the plugin's own code with invented learners and data.

### The live wall

![Wall](docs/images/wall.png)

Every tile is a learner: status, progress, time left, and icons for lock, block, Safe Exam Browser, own device, battery, connection and screen sharing. Critical tiles glow. Click a KPI chip to filter. Four views: **Wall**, **Table**, **Timeline** (swimlanes of events) and **Devices**.

| Table | Timeline |
|---|---|
| ![Table](docs/images/table.png) | ![Timeline](docs/images/lanes.png) |

### Devices view: where exams really break

![Devices](docs/images/devices.png)

How many learners are in Safe Exam Browser, how many are on their own device, which platforms, who is low on battery, whose connection is slow, whose browser froze or restarted, and a list of exactly who needs attention.

### The learner drawer

![Drawer](docs/images/drawer.png)

Overview, timeline, screens, controls and incidents in one place for one learner. Everything a proctor needs without leaving the page. The drawer takes nearly half the window (about 660px on a 14 inch laptop, 860px on a full HD screen, never under 400px, the full width on a phone), so every button and option stays in view.

### Screen sharing, live video and the screenshot timeline

Moodle loads a new page for every quiz page, and a browser ends screen sharing when its page closes. So sharing runs in a small **separate screen sharing window** that stays open for the whole attempt: the learner shares once, then moves freely between quiz pages. The quiz pages see that the window is sharing and do not ask again. The badge shows **Screen shared** with a **Stop sharing** button; the window closes by itself when the attempt ends.

| The screen sharing window | The badge while sharing |
|---|---|
| ![Sharing window](docs/images/student-window.png) | ![Sharing badge](docs/images/student-sharing.png) |

Three separate settings per quiz (quiz settings, *Exam Heartbeat*, or dashboard, **Settings**):

| Setting | What it does |
|---|---|
| **Ask learners to share their screen** | Off, optional, required or enforced. Off means nobody is asked at the start, but you can still ask one learner. |
| **Screenshots (screen capture)** | Saves a screenshot of the shared screen every few seconds (10 by default, 5 at the shortest) into the learner's record. |
| **Live screen sharing (video)** | Lets you watch the shared screen as live video, like a screen share in a video call. Never recorded. |

![Screenshot timeline](docs/images/drawer-screens.png)

In the learner drawer, **Screens** shows whether the learner is sharing, an **Ask to share screen** button, **Watch live**, and the **screenshot timeline**: slide through every screenshot of the attempt, step, or press play. Select several learners on the wall to ask them all at once.

![Live view](docs/images/drawer-live.png)

**Watch live** connects the learner's browser straight to yours (WebRTC), so the video does not pass through Moodle. Until the video runs, or when a network blocks it, you see a picture every two seconds instead. Nothing of the live view is recorded, and the learner sees a sign while you watch. Across strict firewalls, add a TURN server under *Live video connection servers* in the site settings.

| A proctor asks to share the screen | What the learner sees during live view |
|---|---|
| ![Share request](docs/images/student-asked.png) | ![Live sign](docs/images/student-live.png) |

The learner can also start sharing at any time with **Share my screen** in the small badge, and stop with **Stop sharing**. If the browser blocks the window, sharing runs in the quiz page instead (and then has to be confirmed again on each page).

### Before the exam: the learner is told

![Notice on the quiz page](docs/images/start-notice.png)

Above the **Attempt quiz** button learners read what is monitored, whether their screen is shared, how often screenshots are taken, that proctors may watch live, who sees the pictures and when they are deleted, plus tips for Safari and Mac. The screen sharing request during the attempt repeats the interval and the retention.

### Push messages

![Broadcast](docs/images/broadcast.png)

Templates for the common cases ("Time check", "Stay on the exam", "Technical issue"). Pick the level (information, warning, critical), the style (toast, drawer, pop up) and whether the learner must confirm.

### What the learner sees

| A pushed message | Asking for help | Blocked |
|---|---|---|
| ![Message](docs/images/student-modal.png) | ![Help](docs/images/student-help.png) | ![Blocked](docs/images/student-blocked.png) |

![Information and critical messages](docs/images/student-messages.png)

Messages use light colours with a strong band in the level colour: blue for information, amber for a warning, red for critical. The small "Exam monitoring is on" badge with **Need help?** stays dark so learners always find it.

### The incident log

![Incidents](docs/images/incidents.png)

Each incident has a category (technical, network, power, Safe Exam Browser, camera, device, identity, behaviour, accessibility, content, environment), a place, a severity, a status (open, escalated, addressed, closed), who it was escalated to, a show stopper flag and a resolution. Every change is kept in an audit trail. Raise one straight from an alert, and the alert is acknowledged for you.

### The exam report

![Report](docs/images/report.png)

A real sample is in [`docs/images/sample-report.md`](docs/images/sample-report.md). It ends with a plain language verdict (smooth, minor issues, disrupted, compromised) and the reasons behind it.

### After the exam: learners, screenshots and a report per learner

![Learners and screenshots](docs/images/learners.png)

**Learners and screenshots** lists every monitored attempt, finished ones included, with time used, grade, risk, alerts, incidents, screenshots and device. It is linked from the dashboard toolbar and the staff button on the quiz page, and works for as long as the data is kept.

| All screenshots of one learner, with ZIP download | The learner report, downloadable as one HTML file |
|---|---|
| ![Gallery](docs/images/gallery.png) | ![Learner report](docs/images/learner-report.png) |

Screenshots are kept for 90 days by default (*Keep screenshots for* in the site settings, 0 keeps them). The pages show the date the oldest screenshots will be deleted, as a warning in the last 14 days. Every download is written to the learner's timeline.

### Themes and accent colours

The dashboard opens in the bright **Day** theme. Pick **Appearance** (palette icon, or press `A`) for the soft Dusk, the darkest Night, a flat Minimal theme, or to match your device. Press `T` to cycle. Choices are remembered per browser.

![Dusk theme](docs/images/dusk.png)

---

## Everything it can do

### Watch
- Live status per learner: **active, inactive, away, lost, finished**.
- Progress, page, answered count, time left (with the server clock offset corrected) and a deadline that respects overrides.
- Heartbeat trace and heartbeats per minute for the whole exam.
- Live event feed with a pause button, and a swimlane timeline.
- Risk score per learner built from weighted behaviour.
- Search, filter chips (live, needs attention, lost, inactive, away, device trouble, locked, with override, finished), sortable table, bulk selection.
- Exam wide **operations center** listing everything running now, starting within 24 hours and recently finished, with critical counts.

### Alert
Alerts are de-duplicated per learner and type, have a severity, and can be acknowledged, resolved or turned into an incident. Self clearing types resolve when the problem goes away. Critical alerts flash, can chime, can raise desktop notifications, and can be sent to teachers as Moodle messages when nobody has the dashboard open.

| Group | Alert types |
|---|---|
| Presence | lost, inactive, stuck, behind schedule, time running out, finished very fast |
| Identity | IP changed, browser changed, open on two devices |
| Behaviour | left the quiz tab, window lost focus, copy and paste, left full screen, Print Screen, repeated reloads |
| Network | went offline, slow connection, browser stalled |
| Device | battery low, browser restarted repeatedly, camera problem, Safe Exam Browser missing |
| Screen | stopped sharing, declined, shared only part of the screen |
| Human | asked for help |

### Act
- **Message** one, many or all, with confirmation and receipts.
- **Lock screen** (a pause) and **Block from exam** (a stop), each with a message the learner sees.
- **Block and end** also submits the attempt on the server so it cannot be bypassed. Lock and block alone act in the learner's browser, so choose this one when the stop has to hold.
- **Extend time** for one learner using Moodle's own override system.
- **Overrides**, **roles**, **end attempt**, **results** and the **Moodle overrides page** from the same drawer.
- **Ask for a screenshot** from learners who share their screen.
- **Bulk actions** on a selection: message, lock, unlock, snapshot.

### Record
- A per learner and exam wide **incident log** with audit trail and CSV export.
- CSV export of sessions, events, alerts and incidents.

### Report
- One report, rendered as **Markdown, HTML, plain text**, printable, and ready to email.
- **Sharing**: email up to 10 recipients, or create a link that expires after 90 days at most, can be switched off, counts its views and hides learner names by default. Copy the link when you create it: it is shown only once.

### Protect privacy
- Screen sharing is always the learner's choice, every time.
- Camera check sends **no frames**, only "on" or "off".
- Names can be blurred on screen with one key, for projectors and corridors.
- Full Moodle privacy API provider: metadata, export and erasure.
- Retention settings for screenshots and monitoring data.

---

## Safe Exam Browser and bring your own device

Most real exam problems come from the device and the browser. Exam Heartbeat treats them as first class. See [docs/SEB-BYOD.md](docs/SEB-BYOD.md).

| Signal | How it is measured | Alert |
|---|---|---|
| Safe Exam Browser in use | User agent, plus whether the quiz requires it | Critical if required and missing |
| Lab or own device | Your list of exam room networks | Shown, not an alert |
| Platform and form factor | User agent | Shown |
| Battery and charging | Battery Status API where supported | Warning, critical at half the limit |
| Connection quality | Heartbeat round trip, smoothed, plus network type | Warning, critical at twice the limit |
| Browser freeze | Event loop lag | Warning |
| Browser or SEB restarts | New client id after a gap | Warning |
| Camera | Whether a camera is on and stays on | Warning |

Honest note: Exam Heartbeat **detects and reports**. Enforcement of Safe Exam Browser remains Moodle's own `quizaccess_seb` access rule.

---

## Two plugins, one product

| Plugin | Folder | Needed? | What it does |
|---|---|---|---|
| `local_examheartbeat` | `local/examheartbeat` | **Yes, always** | Everything: dashboard, alerts, messages, incident log, reports, sharing, learner side |
| `quiz_examheartbeat` | `mod/quiz/report/examheartbeat` | Optional | A thin entry in the quiz **Results** menu that opens the dashboard or the report |

The report plugin stores no data and does nothing without the local plugin, so Moodle will not install it until `local_examheartbeat` is there. **Install the local plugin first.**

### If you do not use the report plugin, or it is missing

Nothing is lost. All data lives in `local_examheartbeat`, and these routes work without the companion:

- **Quiz settings menu:** "Open the exam dashboard" (it may sit under **More**). From the dashboard, press **R** or click **Exam report** for the report, and **N** for the incident log.
- **Quiz page, bottom right:** the staff button opens the live dashboard, and "Exam report" opens the report.
- **Direct links:** `/local/examheartbeat/monitor.php?cmid=<course module id>` for the dashboard, add `&open=report` for the report or `&open=incidents` for the incident log. `/local/examheartbeat/index.php` is the operations center for all exams.
- **Course menu, under More:** "Exam operations center".
- **The end of exam message:** its link opens the report.
- **Exports and shared links:** CSV exports are at `/local/examheartbeat/export.php`, and shared report links work for people without a Moodle login.

If you uninstall the report plugin later, no exam data is affected. If you remove `local_examheartbeat`, the report plugin shows a clear error and should be uninstalled too.

## Install

1. Copy this plugin to `local/examheartbeat` in your Moodle.
2. Optional but recommended: copy the companion **`quiz_examheartbeat`** report (a separate zip) to `mod/quiz/report/examheartbeat`. It puts **Exam Heartbeat** in the quiz **Results** menu.
3. Visit **Site administration > Notifications** to install.
4. Set your exam room networks under **Site administration > Plugins > Local plugins > Exam Heartbeat** if you separate lab from own device.

### Where proctors find it

| Where | What they see | When |
|---|---|---|
| Quiz **Results** menu (with `quiz_examheartbeat`) | Exam Heartbeat | Opens the live dashboard while learners sit, the report once everyone has finished |
| Quiz page, bottom right | A red "Live dashboard (23 sitting)" button, plus "Exam report" and "Learners and screenshots" | During and after the exam, for staff only |
| Dashboard toolbar | Learners and screenshots | Always, for staff who may see reports or screenshots |
| Quiz settings menu | Open the exam dashboard | Always |
| Course menu, under More | Exam operations center | Always |
| A Moodle message | "Exam ended: Anatomy final. The report is ready." with a link | Sent once to proctors when the last learner has finished and the quiz has closed |
| `/local/examheartbeat/index.php` | The operations center | Always |

![The link on the quiz page](docs/images/quiz-page-link.png)

No build step is needed. The JavaScript in `amd/build` is ready to use.

### Requirements
Moodle 5.0 or newer, PHP 8.2 or newer. Bootstrap 5 only, no legacy classes.

### Permissions
| Capability | Default roles | Purpose |
|---|---|---|
| `local/examheartbeat:view` | Teacher, Editing teacher, Manager | Watch exams |
| `local/examheartbeat:message` | Teacher, Editing teacher, Manager | Messages, locks |
| `local/examheartbeat:override` | Editing teacher, Manager | Extra time, *Block from exam*, *Block and end*, ending attempts, roles |
| `local/examheartbeat:viewscreens` | Editing teacher, Manager | See shared screenshots |
| `local/examheartbeat:configure` | Editing teacher, Manager | Per quiz settings |
| `local/examheartbeat:annotate` | Teacher, Editing teacher, Manager | Incident log |
| `local/examheartbeat:report` | Teacher, Editing teacher, Manager | Exam report |
| `local/examheartbeat:share` | Editing teacher, Manager | Email and links (needs `report` too) |

The list of learners needs `report` or `viewscreens`. In a quiz with separate groups, people without `moodle/site:accessallgroups` see and handle only the learners of their own groups.

Check `db/access.php` for the exact archetypes on your version.

---

## For proctors: a five minute guide

1. Open the dashboard before the exam starts. Leave it on a second screen.
2. Watch the **KPI chips**. Red means lost, flashing means critical.
3. Click a tile to open the drawer. Use **Message** first. Use **Lock** to pause someone. Use **Block** only when you need them to stop.
4. Press **N** to log an incident. Say what and where. Set the owner if you escalate.
5. After the exam press **R** for the report. Email it or send a link to management.

Keyboard: `1-4` views, `/` search, `B` message, `N` incident, `R` report, `P` hide names, `M` sound, `F` full screen, `T` theme, `Ctrl+K` command palette, `?` help.

## For teachers: setting up a quiz

Monitoring is **on by default** for every quiz. Each quiz has an **Exam Heartbeat** section in its settings (and the same choices under **Settings** in the dashboard):

| Option | Choices |
|---|---|
| Monitoring | on or off for this quiz |
| Ask learners to share their screen | off, optional, required, enforced |
| Screenshots (screen capture) | on or off |
| Live screen sharing (video) | on or off |
| Camera check | off, optional, required |
| Address change check | off, any change, different network |
| Safe Exam Browser check | on or off |
| Notify teachers | on or off |

How often browsers report, the screenshot interval and the alert thresholds (inactive, lost, stuck, tab switches, copy and paste, low time, battery, connection, freezes) are set by the **site administrator** under *Site administration, Plugins, Local plugins, Exam Heartbeat*, because they cost server time. A quiz keeps only the teacher's choices, so a new site default reaches every quiz.

---

## Settings reference

Teacher settings are marked (T); everything else is set by the site administrator.

| Setting | Default | Meaning |
|---|---|---|
| Monitoring (T) | on | Switch the heartbeat on or off for the quiz |
| Heartbeat interval | 15 s | How often a browser reports |
| Inactive after | 120 s | No input for this long |
| Lost after | 60 s | No heartbeat for this long |
| Stuck after | 300 s | Same page, no answer, still active |
| Tab switches | 3 | Alert limit, double is critical |
| Focus losses | 6 | Alert limit |
| Copy and paste | 3 | Alert limit |
| Address change (T) | any change | Off, any change, or different network |
| Ask learners to share their screen (T) | off | Off, optional, required, enforced; proctors can always ask one learner |
| Screenshots (screen capture) (T) | on | Saved while a screen is shared |
| Screenshot interval | 10 s | 5 s at the shortest; zero means only on request |
| Live screen sharing (video) (T) | on | Proctors may watch a shared screen as live video; never recorded |
| Camera check (T) | off | Off, optional, required |
| Low time | 300 s | Flag learners with this little left |
| Fast finish | 15 % | Info alert below this share of the time |
| Notify teachers (T) | off | Message about critical alerts when nobody watches |
| Low battery | 20 % | Half of it is critical |
| Slow connection | 2000 ms | Twice is critical |
| Browser freeze | 8000 ms | Event loop lag |
| Safe Exam Browser check (T) | on | Critical when required and missing |

---

## How it works

```
Learner browser            Moodle                         Proctor browser
  beacon.js  ──beat──▶  local_examheartbeat_beat ─▶ DB      monitor.js
  (15 s)     ◀─cmds──   rules, alerts, commands            ◀──poll── (5 s, delta)
                                                             panels.js, charts.js
  hook injects the beacon on quiz attempt pages         scheduled task: lost / stuck rules
```

- **Hooks API** injects the learner script on attempt and summary pages.
- **External services** carry heartbeat, polling, actions, notes and reports.
- **Delta polling** sends only new events after the last id.
- **Per minute task** evaluates time based rules, so a learner who vanishes is still flagged.
- **Report pipeline**: one data array, one block list, rendered to Markdown, HTML or text.
- **Share links** are random 48 character tokens served by a public, read only page. Only a hash is stored, and a link works only while its creator may share the report.

More in [docs/FEATURES.md](docs/FEATURES.md), [docs/REPORTS.md](docs/REPORTS.md) and [docs/PRIVACY.md](docs/PRIVACY.md).

---

## FAQ and honest limits

**Can a learner bypass a block?** The overlay is enforced in the browser. A determined learner with developer tools could remove it. Use **End the attempt now** when you need server side finality.

**Does it replace Safe Exam Browser or a proctoring service?** No. It tells you what is happening. Enforcement stays with Moodle's SEB access rule, and camera proctoring with whatever you use. The camera check here only confirms a camera is on.

**Does screen sharing work on every device?** No. Phones and tablets cannot share a screen, and the page must be on HTTPS. The learner sees a clear message and you see "Declined screen sharing (unsupported)". On a Mac, the browser must be allowed under System Settings, Privacy & Security, Screen & System Audio Recording.

**Is live view a real video?** Yes. The learner's browser sends the shared screen as a video stream straight to the proctor's browser (WebRTC, up to about 10 frames a second); Moodle only passes the connection details. It usually starts within a few seconds, at most one heartbeat (about 15 seconds). When a firewall blocks the direct connection and no TURN server is set, you see a picture every two seconds instead. Each proctor watches one learner at a time.

**Why do I see no screenshots?** Screen sharing is off for new quizzes. Turn on *Ask learners to share their screen* in the dashboard settings, or press **Ask to share screen** for one learner. Screenshots are only taken while the learner shares, and only on a computer, over HTTPS.

**Battery and network data on iPhones and Safari?** Those browsers do not offer some of the browser APIs. The dashboard shows unknown instead of guessing.

**Is it GDPR friendly?** It declares its data, exports and erases it, has retention settings, makes screen sharing a choice and blurs names on request. Your legal basis and notices are still your responsibility.

**How is the JavaScript built?** The plugin works as shipped. For development, `node dev/build_amd.js` rebuilds `amd/build` quickly with esbuild. Before a release, run `grunt amd` from your Moodle folder so the build matches Moodle's own (the `moodle-plugin-ci grunt` check compares them).

---

## Status

Exam Heartbeat is a work in progress: features and tuning are still being added. Use it at **your own risk**, and try it with a practice quiz before your first live exam. Changes are listed in [CHANGES.md](CHANGES.md).

The code follows the Moodle coding style and ships with PHPUnit and Behat tests and a `moodle-plugin-ci` workflow (`.github/workflows/ci.yml`).

---

## Contributing

Issues and pull requests welcome.

## License

GPL v3 or later. © 2026 [Fliega](https://github.com/Fliega).
