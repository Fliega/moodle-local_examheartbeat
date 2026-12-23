# User guide

This guide is for proctors, teachers and support staff. The images are mockups that were rendered from the templates and
styles of the plugin with invented learners and data. Site settings are described in the
[administration guide](admin-guide.md).

## Where to find it

| Place | Entry | Availability |
| --- | --- | --- |
| Quiz settings menu | *Open the exam dashboard* | Always |
| Quiz page, bottom right | Button for the live dashboard with the number of learners, *Exam report*, *Learners and screenshots* | Staff only |
| Quiz *Results* menu | *Exam Heartbeat* | Only with the companion plugin `quiz_examheartbeat` |
| Course menu, under *More* | *Exam operations center* | Always |
| Dashboard toolbar | *Learners and screenshots* | Staff who may see reports or screenshots |
| Moodle message | Notification that the exam has ended and the report is ready, with a link | Once, after the last learner has finished and the quiz has closed |

![Staff button with the live dashboard and the exam report on the quiz page](images/quiz-page-link.png)

## Supervising an exam

1. Open the dashboard before the exam starts.
2. Watch the status counts at the top. A red count means lost connections; a flashing alert is critical. Select a count to
   filter the view.
3. Select a tile to open the drawer of a learner. Send a message first. Use *Lock* to pause a learner and *Block* only if
   the learner has to stop.
4. Press `N` to record an incident. Describe what happened and where, and set an owner if it is escalated.
5. After the exam, press `R` for the report. It can be sent by email or shared through a link.

### Keyboard shortcuts

| Key | Function | Key | Function |
| --- | --- | --- | --- |
| `1` to `4` | Switch the view | `M` | Sound on or off |
| `/` | Search | `F` | Full screen |
| `B` | Message everyone | `T` | Next theme |
| `N` | New incident | `A` | Appearance |
| `R` | Exam report | `Ctrl+K` | Command palette |
| `P` | Blur names | `?` | Help |

## Dashboard

### Wall

![Live wall with one tile per learner](images/wall.png)

Each tile shows status, progress and time left, and icons for lock, block, Safe Exam Browser, own device, battery,
connection and screen sharing. Tiles with critical alerts are highlighted, and the order follows the urgency.

### Table and timeline

| Table | Timeline |
| --- | --- |
| ![Sortable table of all learners](images/table.png) | ![Timeline with one lane of events per learner](images/lanes.png) |

### Devices

![Devices view with platforms, battery, connection and learners who need attention](images/devices.png)

The view shows how many learners use Safe Exam Browser or their own device, the platforms, low batteries, slow
connections, frozen or restarted browsers, and the learners who need attention.

### Learner drawer

![Drawer with overview, timeline, screens, controls and incidents of one learner](images/drawer.png)

The drawer contains overview, timeline, screens, controls and incidents of one learner. It takes nearly half of the
window, at least 400 pixels, and the full width on a phone.

![Incidents tab in the drawer of a learner](images/incidents-tab.png)

### Themes

The dashboard opens in the light theme *Day*. *Appearance* offers the themes Dusk, Night, Minimal and a theme that follows
the device, and six accent colours. The choice is stored in the browser.

| Day | Dusk |
| --- | --- |
| ![Dashboard in the light theme](images/light.png) | ![Dashboard in the theme Dusk](images/dusk.png) |

## Messages

![Dialog for a message with template, level and style](images/broadcast.png)

Templates cover common cases such as a time check or a technical issue. Choose the level (information, warning,
critical), the style (toast, drawer, pop up) and whether the learner has to confirm the message. It is delivered with the
next report of the learner's browser.

| Message | Request for help | Blocked |
| --- | --- | --- |
| ![Message that the learner has to confirm](images/student-modal.png) | ![Form with which a learner asks for help](images/student-help.png) | ![Full screen notice for a blocked learner](images/student-blocked.png) |

![Messages of the levels information and critical](images/student-messages.png)

Information is blue, warnings are amber and critical messages are red. The badge *Exam monitoring is on* with
*Need help?* stays visible during the attempt.

## Screen sharing

Moodle loads a new page for every quiz page, and a browser ends screen sharing when its page closes. Sharing therefore
runs in a small separate window that stays open during the attempt. The learner shares once and can then move between quiz
pages. The badge shows *Screen shared* and a *Stop sharing* button. The window closes when the attempt ends. If the
browser blocks the window, sharing runs in the quiz page and has to be confirmed again on each page.

| Sharing window | Badge while sharing |
| --- | --- |
| ![Separate screen sharing window](images/student-window.png) | ![Badge with the button to stop sharing](images/student-sharing.png) |

Three settings per quiz control the function:

| Setting | Meaning |
| --- | --- |
| Ask learners to share their screen | *Off*: nobody is asked at the start, but a proctor can ask one learner. *Optional*: learners may decline. *Required*: an alert is raised when a learner declines or stops. *Enforced*: the quiz stays locked until the screen is shared. |
| Screenshots (screen capture) | Saves a screenshot of the shared screen every few seconds, by default every 10 and at most every 5 seconds |
| Live screen sharing (video) | Staff can watch the shared screen as live video, which is not recorded |

![Screens tab with the screenshot timeline](images/drawer-screens.png)

The tab *Screens* shows whether the learner is sharing and contains *Ask to share screen*, *Watch live* and the
screenshot timeline. To ask several learners, select them on the wall.

![Live view of a shared screen in the drawer](images/drawer-live.png)

*Watch live* connects the browsers of learner and proctor directly (WebRTC, up to about 10 frames per second). It starts
at the latest with the next report of the browser, about 15 seconds by default. Until the video runs, or if a network
blocks it, a picture every two seconds is shown. The learner sees a sign while somebody is watching.

| Request to share the screen | Sign during live view |
| --- | --- |
| ![Request to share the screen as the learner sees it](images/student-asked.png) | ![Sign that a proctor is watching](images/student-live.png) |

Learners can also start with *Share my screen* in the badge.

## Notice before the attempt

![Notice about monitoring above the button that starts the attempt](images/start-notice.png)

Above the button that starts the attempt, learners read what is monitored, whether their screen is shared, how often
screenshots are taken, whether staff may watch live, who can see the pictures, and when they are deleted. The notice
contains tips for Safari and macOS.

## Incident log

![Incident log with category, severity and status](images/incidents.png)

Each incident has a category (technical, network, power, Safe Exam Browser, camera, device, identity, behaviour,
accessibility, content, environment), a place, a severity, a status (open, escalated, addressed, closed), an owner, a show
stopper flag and a resolution. Changes are kept in a history. An incident that is raised from an alert acknowledges the
alert.

## After the exam

### Exam report

![Exam report with verdict, availability and exam statistics](images/report.png)

The report ends with a verdict (smooth, minor issues, disrupted, compromised) and its reasons. See
[Reports and metrics](REPORTS.md) and the [sample report](images/sample-report.md).

### Learners and screenshots

![List of monitored attempts with time, grade, risk, alerts and screenshots](images/learners.png)

*Learners and screenshots* lists every monitored attempt with time used, grade, risk, alerts, incidents, screenshots and
device for as long as the data is kept.

| Screenshots of one learner, with ZIP download | Learner report, downloadable as one HTML file |
| --- | --- |
| ![Gallery with all screenshots of one attempt](images/gallery.png) | ![Report about one attempt](images/learner-report.png) |

The pages show when the oldest screenshots will be deleted, with a warning in the last 14 days. Downloads are recorded in
the timeline of the learner.

## Setting up a quiz

Monitoring is on by default for every quiz. The section *Exam Heartbeat* in the quiz settings, and *Settings* in the
dashboard, contain these options:

| Option | Choices |
| --- | --- |
| Monitoring | On or off |
| Ask learners to share their screen | Off, optional, required, enforced |
| Screenshots (screen capture) | On or off |
| Live screen sharing (video) | On or off |
| Camera check | Off, optional, required |
| Address change check | Off, any change, different network |
| Safe Exam Browser check | On or off |
| Notify teachers | On or off |

## Frequent questions

**Why are there no screenshots?** Screen sharing is off for new quizzes. Set *Ask learners to share their screen*, or use
*Ask to share screen* for one learner. Screenshots are taken only while a learner shares, on a computer and over HTTPS.

**Does screen sharing work on every device?** No. Phones and tablets cannot share a screen. The learner sees a message, and
staff see *Declined screen sharing* with the detail `unsupported`. On macOS, the browser has to be allowed under
*System Settings > Privacy & Security > Screen & System Audio Recording*.

**Can a learner bypass a block?** The overlay is enforced in the browser, and a learner with developer tools could remove
it. Use *Block and end* if the attempt has to end on the server.

**Why are battery and network data missing?** Safari and iOS do not offer some of the browser interfaces. The dashboard
then shows the value as unknown.
