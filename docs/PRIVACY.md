# Privacy notes

Exam monitoring touches personal data. This page describes what Exam Heartbeat stores. It is not legal advice, and your own legal basis, notices and retention policy apply.

## What is stored

| Data | Why | Table |
|---|---|---|
| Attempt presence, last seen, idle time, page, address, user agent | Live status and alerts | `local_examheartbeat_session` |
| Behaviour counters: tab switches, focus loss, copy and paste, reloads | Integrity alerts | session |
| Device details: Safe Exam Browser use, platform, battery, connection quality, camera state | Device alerts and report | session |
| Event log | Timeline and report | `local_examheartbeat_event` |
| Alerts and who handled them | Alerting | `local_examheartbeat_alert` |
| Messages, locks, blocks and receipts | Proof of delivery | `command`, `receipt` |
| Screenshots | Only if the learner shares their screen | `shot` and the Moodle file store |
| Incident notes and audit trail | Record keeping | `note`, `notelog` |
| Share links | Report sharing | `share` |

## What is not stored

- Camera images. The camera check only reads whether a camera is live.
- Keystrokes or typed answers.
- Activity outside the quiz page, except what a shared screen shows. Screenshots and live view contain everything that the learner shares, including other windows.

## Learner transparency

A badge tells learners that monitoring is on. Screen sharing is requested with a plain explanation and can be refused. Refusal is recorded, and whether it matters is your policy: optional, required or enforced. In the mode *enforced*, the quiz stays locked until the screen is shared.

## Controls

- Retention settings delete old data every night: screenshots after 90 days, and attempt records, events, alerts and messages after 365 days. The incident log has its own setting, also 365 days, counted from the last change of an incident. The value 0 keeps the data until the quiz is deleted. Exam reports are calculated from this data, so download a report that has to be kept longer.
- The privacy provider exports and erases a user's data, and deletes everything for a quiz when its context is erased. Erasing a staff member keeps the exam record without their id and ends their share links.
- Deleting a quiz deletes everything recorded about it.
- Report sharing hides learner names by default.
- Names can be blurred on the dashboard.

## Suggested notice

> During this exam your browser reports whether it is active, which page you are on, and device information such as battery and connection quality. Staff can see this live and in a report. Screen sharing, if requested, is your choice and only your screen is captured while the exam is open.

## Telling learners before they start (1.1.0)

When monitoring is on, learners see a notice on the quiz start page before they begin. It says what the heartbeat records (connection, leaving the page, tab and window switches, copy and paste, never answers or keystrokes), the screen sharing mode, how often screenshots are taken, who can see them, how long they are kept, and whether the camera check is on. The consent card during the attempt repeats the interval and the retention period.

The notice informs; it does not ask for a separate agreement. If your institution needs a recorded "I agree" before the attempt starts, that needs a quiz access rule plugin, which is not part of Exam Heartbeat.


## Live view (1.2.0)

Live view lets a proctor watch a shared screen as it is now. While someone watches, the learner's browser sends a small picture every two seconds. Only the newest picture exists, as one file per attempt; it is deleted as soon as nobody watches, and old ones are cleared every minute. Live view is never recorded and never joins the screenshots. The learner is told before the exam and sees a sign on screen while someone watches. The start of each viewing is written to the learner's timeline. Switch it off per quiz with the setting **Live screen sharing (video)**. Since version 1.3.0, these pictures are only used until the live video runs or when a network blocks it.

## Live video (1.3.0)

Live screen sharing sends the shared screen as a video stream straight from the learner's browser to the proctor's browser (WebRTC). The video is not stored anywhere. Moodle keeps only the connection details (which include network addresses) for as long as someone watches, and deletes them within minutes. The browsers may use the STUN or TURN servers set under *Live video connection servers*; the default public STUN server sees both network addresses. Use your own servers, or none inside one campus network, if that matters to you. The privacy registry of Moodle lists these servers as an external location.

Screen sharing, screenshots and live video are separate quiz settings. A proctor can ask one learner to share even when the quiz does not ask everyone; the learner decides, and the request is written to their timeline.

## The screen sharing window (1.4.0)

Screen sharing runs in a small separate window opened by the learner. It shows what is shared and offers **Stop sharing**; the quiz pages show **Screen shared** and **Stop sharing** in the badge. Closing the window stops the sharing, and proctors see "Stopped sharing screen". The window closes by itself when the attempt ends.
