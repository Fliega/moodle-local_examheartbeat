# Feature guide

Reference of all functions of Exam Heartbeat. The [README](../README.md) contains a summary, the [user guide](user-guide.md) shows the pages.

## 1. The dashboard

**Header.** Quiz name, a live indicator that turns red when the dashboard loses the server, a heart monitor trace that speeds up and turns red as problems grow, heartbeats per minute, and KPI chips: live, active, inactive, away, lost, alerts, average progress, finished. Clicking a chip filters the view.

**Views.**
- *Wall*: one tile per learner. Colour shows status, a glow shows critical alerts, icons show lock, block, Safe Exam Browser, own device, device type, battery, connection, freeze, camera, screen sharing and overrides.
- *Table*: sortable by name, status, progress, time left, last heartbeat, alerts, risk and address.
- *Timeline*: a swimlane per learner for the last two hours, with a tick per event coloured by severity.
- *Devices*: environment summary and a list of learners with device trouble.

**Right rail.** Open alerts (acknowledge, resolve, open learner, log incident) and a live event feed that can be paused.

**Tools.** Command palette, privacy blur, sound, density, theme, full screen, shortcuts help.

## 2. The learner drawer

Opened by clicking a tile, a table row, a lane or an alert.
- *Overview*: progress, risk, time left, open alerts, connection, device, behaviour counters.
- *Timeline*: every event with time, icon and detail.
- *Screens*: whether the learner is sharing, **Ask to share screen**, **Watch live** (live video of the shared screen, with a picture every two seconds as a fallback), **Ask for a screenshot**, and the screenshot timeline with a slider, step and play, if you may view screens.
- *Controls*: message, lock, block, extend time, overrides, roles, end attempt, ask for a screenshot, links to results and Moodle overrides.
- *Incidents*: everything logged about this learner.

## 3. Alerts

Each alert has a type, a severity (information, warning, critical), a count and a status (open, acknowledged, resolved). One open alert exists per learner and type, and repeats raise its count. Alerts that describe a current condition resolve themselves when it ends: lost, inactive, stuck, offline, battery low, slow connection, stalled, camera.

Rules run on every heartbeat and again every minute in a scheduled task, so a learner who has vanished is still caught.

## 4. Messages

Subject, text, level, style (toast, side drawer or pop up) and optional confirmation. Sent to a selection or everyone. Delivered on the learner's next heartbeat, with a delivery receipt and a confirmation receipt. History is shown in the broadcast window.

## 5. Lock and block

- **Lock** pauses a learner behind a full screen notice. Use it for "wait here".
- **Block** is a stronger stop with its own wording and creates an incident automatically.
- **Block and end** also submits the attempt on the server.
- **Unlock** ends a lock, **Allow to continue** ends a block. Unlocking a selection or everyone never releases a blocked learner.

The learner always sees why. Answers stay saved.

## 6. Overrides and exceptions

Extend time for one learner, create or change a quiz override, grant or remove an allowed role for one learner in one quiz, end an attempt, and jump to results or Moodle's own overrides page. All of it is recorded as events and shown in the report.

## 7. Screen sharing and camera

Sharing runs in a small separate window that stays open for the whole attempt, because a browser ends screen sharing whenever a page closes and Moodle loads a new page for every quiz page. The learner shares once; quiz pages see the window sharing and do not ask again; **Stop sharing** in the badge or the window ends it; the window closes when the attempt ends. Screenshots in that window keep their pace even when it sits behind the exam.

Three separate settings control the function:

- **Ask learners to share their screen**: off, optional, required, enforced. The learner is asked, every time. With off, a proctor can still ask one learner or a selection from the dashboard. Learners can start sharing themselves with **Share my screen** in their badge.
- **Screenshots (screen capture)**: while a screen is shared, a screenshot is saved every 10 seconds by default (5 at the shortest), scaled to 1280px and compressed, into Moodle's file store and the learner's record. Proctors browse them as a timeline in the drawer, on the screenshot page and in the learner report, and can download them as a ZIP.
- **Live screen sharing (video)**: a proctor watches the shared screen as live video, sent from the learner's browser straight to the proctor's (WebRTC). Not recorded; the learner sees a sign while someone watches. A picture every two seconds stands in until the video runs or where a network blocks it. Set STUN or TURN servers under *Live video connection servers*.

Camera check confirms a camera is on and stays on, and sends no images.

## 8. Incident log

Fields: learner or whole exam, category, severity, place, what happened, details, status, who it was escalated to, show stopper, resolution, and the time it occurred. History of changes is kept. Export to CSV. Raise one from an alert to acknowledge it at the same time.

## 9. Report and sharing

See [REPORTS.md](REPORTS.md).

## 10. Administration

Site settings for defaults, lab networks, retention and which roles proctors can hand out. Scheduled tasks for rule evaluation and cleanup. Privacy provider. Capabilities per feature.

## 11. Finding it

See the table in the [user guide](user-guide.md#where-to-find-it). The companion `quiz_examheartbeat` plugin adds the Results menu entry. The end of exam message is sent by the same per minute task that evaluates rules, once per quiz, when every attempt is finished and the quiz has closed (or, for quizzes without a closing time, nobody has been heard from for 15 minutes).

**Without the companion plugin:** everything above still works except the Results menu entry. Use the quiz page button, the quiz settings menu, the course menu or the direct links listed in the [administration guide](admin-guide.md#companion-plugin).

## Who sets what

Teachers choose per quiz, in the quiz settings (*Exam Heartbeat* section) or the dashboard: monitoring on or off (on by default), asking to share the screen, screenshots, live video, camera check, address change check, Safe Exam Browser check and teacher notifications. Site administrators set how often browsers report, the screenshot interval and every alert threshold, and may also change those per quiz from the dashboard.
