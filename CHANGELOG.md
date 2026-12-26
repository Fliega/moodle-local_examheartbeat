# Changelog

## 1.4.5

- **Backup**: the settings of a quiz are part of course backups, and copies of a quiz keep them. Before, a restored or duplicated quiz fell back to the defaults of the site. They are taken over when the person who restores may change them; settings for administrators need an administrator. What was recorded in attempts is still not part of backups.

## 1.4.4

- **Separate groups**: the live counts, alerts, message receipts, the pulse of the exam and the figures of the report cover only the learners a person may see. Some of them covered the whole quiz before.
- **Shared reports** open again. The page ended with an error for every link.
- **Extra time**: the time left takes group overrides into account, in the monitor, in the report and when more time is given to a learner.
- **Alerts** are no longer raised twice when several dashboards are open.
- **Report**: the pass rate uses the grade to pass from the gradebook, and learners with several alerts of one type are counted once.
- **Layout**: the course navigation of Moodle 5.3 no longer covers the monitor, open alerts keep their space beside the event feed, and the action bar, the screenshots, the timeline and the tables of the report fit small screens.
- Names with characters such as `&` are shown correctly.

## 1.4.3

Privacy release.

- **Retention**: the record of an attempt, with network address and device details, is deleted after the retention period also when the attempt was never submitted. Until now, such records and alerts nobody had closed stayed until the quiz was deleted.
- **Incident log**: incidents and their history now have a retention period too, *Keep the incident log for (days)*, 365 days after their last change by default. Sites that had changed the period for monitoring data start with the same number for the incident log. Check the setting after the upgrade if you keep incidents longer; 0 keeps them until the quiz is deleted.
- **Privacy API**: the servers used to connect live video, by default a public STUN server of Google, are declared as an external location.

## 1.4.2

- **Accessibility**: the help button of learners, the active tab and the exam button have enough contrast, in every accent colour.

## 1.4.1

Security fixes. Please update.

- **Separate groups**: the dashboard failed for teachers limited to their own groups, and incident histories, incidents, alerts, messages, alert counts, screenshot files and alert notifications did not respect the groups everywhere. They do now.
- **Blocks hold**: only *Allow to continue* releases a blocked learner. Locking and unlocking, for one learner or for everyone, no longer touches a block.
- **Share links**: only a hash of the link is stored, so the address is shown once, when it is created. A link lasts 90 days at most, shows the learners its creator may see, and works only while the creator may share the report. Creating a link and switching it off are logged. Links already sent keep working; those without an end now end after 90 days.
- **Screenshots**: one counts as requested only after a proctor asked for it, once per request. There is an upper limit per attempt, and nothing is stored while monitoring is off.
- **Limits**: 20 report emails an hour per person, and an upper limit for timeline entries per attempt, both far above what an exam needs.
- **List of learners** (`learners.php`): needs the permission to see the report or the screenshots, as its links already did.
- **Deleted quizzes**: everything recorded about a quiz is deleted with it. The cleanup task removes what deleted courses leave behind and applies the retention period to messages and ended share links. The upgrade removes old leftovers.
- **Privacy**: the export has the screenshot files, messages and receipts, and what staff did. Staff are found and erased in the incident history, share links and live video details too. Erasing someone in one quiz no longer touches their receipts in other quizzes.
- **Extend time** works again from the dashboard.
- Risks of the capabilities `message`, `override`, `configure` and `annotate` corrected.

## 1.4.0

- **Sharing survives page changes.** A browser ends screen sharing whenever a page closes, and Moodle loads a new page for every quiz page, so learners were asked again on every page. Sharing now runs in a small separate window (`capture.php`) for the whole attempt; quiz pages hear from it (BroadcastChannel) and do not ask again. It takes the screenshots, serves the live view and video, reports through the new service `screen_beat`, and closes when the attempt ends. Its timers run in a worker and frames are grabbed with ImageCapture where available, so it keeps its pace behind the exam window. When pop-ups are blocked, sharing falls back to the quiz page as before.
- **Stop sharing**: the learner's badge shows "Screen shared" and **Stop sharing** while sharing; the window has the same button.
- **Per quiz settings in the quiz form**: an *Exam Heartbeat* section with monitoring (on by default), asking to share the screen, screenshots, live video, camera, address change, Safe Exam Browser and teacher notifications, with help texts.
- **Teachers and administrators**: a quiz keeps only the teacher's choices. How often browsers report, the screenshot interval and the alert thresholds come from the site settings, so a changed site default reaches every quiz. Quizzes that kept a full copy of every setting are cut back to the teacher's choices on upgrade. The dashboard settings show administrators every option and teachers their own.
- **The learner drawer is nearly half the window** (never under 400px, at most 1100px, the full width on a phone). It now lives, with dialogs, toasts and the command palette, in a layer at the end of the page, sized by the dashboard script, so a theme's page layout can no longer squeeze it.
- The lock screen's buttons work (they sit outside the learner layer and were not listened to).
- The links in the drawer's Controls tab have their own heading, and the custom time extension stays on one line.

## 1.3.0

- **Live screen sharing as video**, like a screen share in a video call. **Watch live** in the learner drawer connects the learner's browser straight to the proctor's (WebRTC, about 10 frames a second, at most 0.9 Mbit/s). Moodle only passes the connection details through the new table `local_examheartbeat_rtc` and the services `rtc_learner` and `rtc_viewer`. Until the video runs, or when a network blocks it, the drawer shows a picture every two seconds as before. New site setting *Live video connection servers* (STUN and TURN).
- **Three separate settings**: *Ask learners to share their screen* (off, optional, required, enforced), *Screenshots (screen capture)* (on or off, new) and *Live screen sharing (video)* (on or off).
- **Ask to share screen**: a proctor asks one learner, or a selection from the wall, even when the quiz does not ask everyone. The learner sees the request in the middle of the screen and decides. New session field `screenrequest`, new action `askscreen`, and "Asked to share screen" in the timeline.
- **Share my screen** in the learner's badge, whenever sharing is asked for and not running.
- **Screenshot timeline**: the drawer's Screens tab shows every screenshot of the attempt with a slider, step buttons and play. The same timeline heads the screenshot page and the learner report.
- Screenshots every **10 seconds** by default (was 60).
- The notice before the attempt follows the three settings, and says when a proctor may ask to share even though the quiz does not.
- Screen sharing states read the same everywhere: not sharing, declined, sharing, stopped, sharing part of the screen.
- Privacy: the video connection table is declared and erased with the learner's data.

## 1.2.3

- One tile per learner. A learner with more than one attempt (for example a second attempt after finishing the first) had a monitored session for each, and the wall drew a tile for each of them; every refresh then added another copy, because tiles were matched by learner. The dashboard now shows the learner's newest attempt, counts their earlier attempts, and adds up the alerts of all their attempts. Tiles that were drawn twice are cleaned up on the next refresh.
- The learner drawer lists every open alert of the learner, from any attempt, so it matches the tile.

## 1.2.2

- Messages to learners, the lock and block screens, the screen sharing request and the help form use the light Day colours. Each message has a thick band and a tinted header in its level colour (blue information, amber warning, red critical), a large icon, a button in the same colour and a short glow when it appears. Short notes appear top centre and move aside when a side message is open. The "Exam monitoring is on" badge with "Need help?" stays dark so it is always easy to find.
- Code style for the Moodle plugin directory: lines of PHP and JavaScript are at most 132 characters, multi-line arrays end with a comma, new functions are documented, and an unused parameter is gone.
- A `moodle-plugin-ci` workflow for GitHub Actions in `.github/workflows/ci.yml` (PHP lint, code checker, PHPDoc, validation, savepoints, Mustache, Grunt, PHPUnit, Behat), and `.moodle-plugin-ci.yml` so the build tools in `dev/` are not checked as Moodle code.
- New PHPUnit tests for live view, the screenshot interval, the notice before the attempt and the learner report grade.
- Privacy: erasing a learner's data also deletes any live view frame left behind.
- README mockups remade, with a picture of information and critical messages.

## 1.2.1

- The learner drawer is sized to the window, not to the page element around it, which could squeeze it to about 258px inside Moodle. It is now fixed to the right edge: 500px on a 13 to 14 inch laptop, about a third of the window on bigger screens (690px at 1920px wide), at most 960px, and the full width on phones.
- Alert buttons in the drawer no longer break across lines.

## 1.2.0

- **Live view.** In the learner drawer, Screens tab, **Watch live** shows a shared screen refreshed every two seconds. While someone watches, the learner's browser replaces one small picture (at most 960px wide); nothing is recorded, the picture is deleted when nobody watches, and the learner sees "A proctor is viewing your screen live". New quiz setting **Live view** (on by default when screen sharing is on), new field `livewatch` on the session table, new web services `upload_live_frame` and `get_live_frame`, and a "Live view started" entry in the learner's timeline.
- Learners are told about live view on the quiz start page and in the screen sharing request.
- The dashboard opens in the **Day** theme. The staff button on the quiz page is light too. Dusk, Night, Minimal and match-my-device stay one click away.
- README mockups remade in the Day theme, with new pictures of live view, the start page notice, the learner list, the screenshot gallery and the learner report. The pictures are made by `dev/screenshots/` from the plugin's real template, CSS and JavaScript with invented data.
- AMD modules are built with `node dev/build_amd.js` (esbuild plus the named AMD wrapper), which replaces the earlier generator.

## 1.1.2

- Screen sharing works in Safari: the whole-screen hint is only sent to browsers that support it, since Safari refuses constraints it does not know.
- When sharing fails, the learner is told why: blocked by the browser or by macOS (with the System Settings path), or failed for another reason. Phones, tablets and browsers without screen sharing now show a clear message instead of nothing, and proctors see "Declined screen sharing" with the detail `unsupported`.
- The screenshot interval is at least 5 seconds. Shorter values only produced rejected uploads; existing quizzes and the site default are raised to 5 on upgrade.
- The notice on the quiz start page gets a line of its own, and the start button sits below it.
- The learner drawer is half the page wide (at least 780px, at most 1560px).
- `beacon.min.js` was rebuilt with `dev/build_amd_tsc.js` (TypeScript transpile plus the same named AMD wrapper), because the esbuild generator was not at hand. It is not minified.

## 1.1.1

- Site settings and the operations center are added to the admin tree only once. Moodle warned "Navigation node intersect: Adding a node that already exists local_examheartbeat" when the settings file was read twice, for example while drawing an error page.

## 1.1.0

- **Notice before the attempt.** Learners see on the quiz start page, above the start button, what is monitored: screen sharing mode, the real screenshot interval, who can see screenshots, how long they are kept, and the camera check. The consent card on the attempt page now states the interval and retention too.
- **Learners and screenshots page** (`learners.php?cmid=`): every monitored attempt of a quiz, finished ones included, at any time after the exam. Status, time used, grade, risk, alerts, incidents, screenshot count and device, with a search box. Linked from the dashboard toolbar and the staff pill on the quiz page.
- **Screenshot gallery** (`screenshots.php?cmid=&session=`): all screenshots of one attempt (the dashboard drawer showed only the newest 12), paged, full size on click. ZIP download per learner or for the whole quiz, with one folder per learner and attempt and an `index.csv`. Downloads are logged in the learner's timeline.
- **Learner report** (`learner.php?cmid=&session=`): attempt and grade, integrity counters, device and network, alerts, incidents, proctor actions, screenshots and the full timeline. Downloadable as one self contained HTML file, with or without the screenshots embedded (up to 400).
- **Screenshot retention** default raised from 7 to 90 days. Sites still on 7 are moved to 90 on upgrade; any other value is kept. The new pages show when the oldest screenshots of a quiz will be deleted, as a warning within 14 days.
- Companion `quiz_examheartbeat` 2026121007 requires this version. Its README named the wrong minimum version.

## 1.0.0 (beta)

First release, feature complete.

- Live exam dashboard: wall, table, timeline and devices views, KPI chips, heartbeat trace, event feed, command palette, keyboard shortcuts, five themes with accent colours (Appearance window), privacy blur.
- Operations center across all exams the user may watch.
- 26 alert types with severity, de-duplication, acknowledge, resolve and self clearing.
- Messages to one, many or all as toast, drawer or pop up, with confirmation and receipts.
- Lock screen, block from exam (with optional server side end of attempt), unlock.
- Time extension, quiz overrides, role grants, ending attempts and shortcuts to Moodle pages.
- Optional consent based screen sharing with screenshots, and camera liveness check.
- Safe Exam Browser and bring your own device telemetry: SEB detection, lab versus own device, platform, battery, connection, freezes, restarts.
- Incident log with categories, owner, escalation, show stopper flag, resolution and audit trail.
- Exam report with outage detection, unanswered questions, overshoots, exceptions, psychometrics and a verdict, as Markdown, HTML and text.
- Sharing by email and by expiring, revocable, anonymised links.
- Privacy API provider, retention settings, scheduled evaluation and cleanup tasks.
- Prebuilt AMD modules.
- Easy access: a staff link on the quiz page (live count during the exam, report afterwards), a course menu entry for the operations center, a quiz settings menu entry, an "exam ended, report ready" message to proctors, and the companion `quiz_examheartbeat` plugin for the Results menu.

### Fixed during first install

- Message providers used constants that no longer exist in Moodle 4.4 and later; they now use `MESSAGE_DEFAULT_ENABLED`.
- Required text columns no longer declare an empty string default, which XMLDB reports as a debugging message.

- The dashboard and the learner script read their settings from a data attribute instead of `js_call_amd` arguments, which Moodle limits to 1024 characters.
- The quiz report plugin declares the `examheartbeat` string that the quiz Results menu asks for.

### Packaging

Two plugins: `local_examheartbeat` (required) and `quiz_examheartbeat` (optional Results menu entry, depends on the first).

### Known gaps

- Block is enforced in the browser unless "end the attempt now" is chosen.
