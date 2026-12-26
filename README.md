# Exam Heartbeat for Moodle

A local plugin that monitors running quiz attempts. Staff see the state of every learner on one live page, can react to
problems during the exam, and receive a report afterwards.

[![CI](https://github.com/Fliega/moodle-local_examheartbeat/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-local_examheartbeat/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-local_examheartbeat?include_prereleases&label=release)](https://github.com/Fliega/moodle-local_examheartbeat/releases)
![Moodle 5.0 to 5.3](https://img.shields.io/badge/Moodle-5.0%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) ·
[User guide](docs/user-guide.md) · [Administration guide](docs/admin-guide.md) · [Privacy notes](docs/PRIVACY.md) ·
[Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Live dashboard with one tile per learner, status counts, open alerts and an event feed](docs/images/wall.png)

## Overview

Technical problems in online exams often become known late: a wireless access point restarts, Safe Exam Browser stops
responding, a battery runs out, or a connection moves to another network. Exam Heartbeat shows such problems while the
exam is running. The browser of each learner reports to Moodle at a fixed interval, by default every 15 seconds, and rules
turn missing or unusual reports into alerts.

Proctors, teachers and support work on the same page. They can send messages, extend time, pause a learner or record an
incident without leaving it. After the exam, the plugin builds a report with outages, incidents, exceptions and exam
statistics. The plugin uses Moodle web services, hooks and scheduled tasks and works with the quiz activity of Moodle core.

> **Status:** This is a beta release. Features and thresholds are still being adjusted. Test it with a practice quiz on a
> staging site before using it in an exam.

## Features

### Monitoring

- Status per learner: active, inactive, away, lost or finished, with progress, answered questions and time left
- Four views: wall, table, timeline and devices, with search, filters and bulk selection
- 26 alert types with three severities for connection, identity, behaviour, device and screen sharing
- Device information: Safe Exam Browser, own or exam room device, platform, battery, connection, browser freezes, restarts
- Operations center with all exams that are running, start within 24 hours or finished recently

### Intervention

- Messages to one learner, a selection or everyone, with optional confirmation and a delivery receipt
- Lock (pause) and block (stop) with an explanation for the learner, and optional submission of the attempt on the server
- Time extensions through quiz overrides, role assignment for one quiz, and ending of attempts
- Incident log with category, severity, owner, escalation, resolution and change history

### Screen sharing and camera

- Optional screen sharing with screenshots at an interval, by default every 10 seconds
- Live view of a shared screen through WebRTC, which is not recorded
- Camera check that reports only whether a camera is on and does not transmit images
- Notice on the quiz page before the attempt about monitoring, screenshots, access and retention

### Reporting

- Exam report with outages, incidents, interventions, unanswered questions and an overall verdict with reasons
- Exam statistics, including Cronbach's alpha, standard error of measurement, item facility and item discrimination
- Report per learner and screenshot gallery with ZIP download
- Sharing by email or through a link that expires after 90 days at most and hides learner names by default
- CSV export of sessions, events, alerts and incidents

The [feature guide](docs/FEATURES.md) describes every function, and [Reports and metrics](docs/REPORTS.md) defines the
figures.

## Screenshots

The images are mockups that were rendered from the templates and styles of the plugin with invented data.

**Learner drawer with status, alerts and controls**

![Drawer of one learner beside the live dashboard](docs/images/drawer.png)

| Devices view | Incident log | Exam report |
| --- | --- | --- |
| ![Devices view with Safe Exam Browser, battery and connection figures](docs/images/devices.png) | ![Incident log with severity and status](docs/images/incidents.png) | ![Exam report with verdict and figures](docs/images/report.png) |

| Notice before the attempt | Message to a learner | Screen sharing window |
| --- | --- | --- |
| ![Notice about monitoring above the start button of the quiz](docs/images/start-notice.png) | ![Message that a learner has to confirm](docs/images/student-modal.png) | ![Separate window that keeps screen sharing active](docs/images/student-window.png) |

The [user guide](docs/user-guide.md) contains the remaining images.

## Compatibility

| | |
| --- | --- |
| Component | `local_examheartbeat` |
| Install path | `local/examheartbeat` |
| Moodle | 5.0 to 5.3 LTS |
| PHP | 8.2 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested), MySQL |
| Release | 1.4.4 (beta) |
| Dependencies | None. The companion [`quiz_examheartbeat`](https://github.com/Fliega/moodle-quiz_examheartbeat) is optional. |

Screen sharing needs HTTPS and a desktop browser.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-local_examheartbeat/releases) and
   upload it under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to
   `local/examheartbeat` (`public/local/examheartbeat` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. Optional: install [`quiz_examheartbeat`](https://github.com/Fliega/moodle-quiz_examheartbeat) afterwards. It adds
   *Exam Heartbeat* to the *Results* menu of quizzes. All functions are also available without it.
4. Make sure that cron runs every minute. A scheduled task detects learners whose browser no longer reports.

Monitoring is **on by default for every quiz** after the installation. Switch it off per quiz, or change the site default
before the first exam.

## Configuration

*Site administration > Plugins > Local plugins > Exam Heartbeat*

| Setting | Default | Purpose |
| --- | --- | --- |
| Lab networks | Empty | Networks of the exam rooms, used to tell exam room devices from own devices |
| Keep screenshots for (days) | 90 | 0 keeps them until the quiz is deleted |
| Keep monitoring data for (days) | 365 | Attempt records with network address and device details, events, alerts, messages and ended share links. 0 keeps them until the quiz is deleted |
| Keep the incident log for (days) | 365 | Counted from the last change of an incident. 0 keeps the log until the quiz is deleted |
| Live video connection servers | Public Google STUN server | STUN or TURN servers for live view. The server sees the network addresses of both browsers |
| Roles proctors may hand out | None | Roles that can be assigned to one learner in one quiz |
| Defaults for every quiz | See the guide | Monitoring, screen sharing, checks, reporting interval and alert thresholds |

Teachers choose monitoring, screen sharing, screenshots, live view, camera check, address check, Safe Exam Browser check
and notifications in the quiz settings. Intervals and thresholds are set by the site administrator. The
[administration guide](docs/admin-guide.md) lists all settings with their defaults.

## Usage

1. Open the quiz and choose *Open the exam dashboard*, or use the button at the bottom right of the quiz page.
2. Select a tile to open the drawer of a learner, and act from there.
3. Record problems in the incident log.
4. Open *Exam report* after the exam.

The [user guide](docs/user-guide.md) explains the workflow for proctors and teachers, and
[Safe Exam Browser and own devices](docs/SEB-BYOD.md) describes the device signals and typical reactions.

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `local/examheartbeat:view` | Teacher, editing teacher, manager | Open the dashboard, handle alerts |
| `local/examheartbeat:message` | Teacher, editing teacher, manager | Send messages, lock and unlock |
| `local/examheartbeat:annotate` | Teacher, editing teacher, manager | Write the incident log |
| `local/examheartbeat:report` | Teacher, editing teacher, manager | Exam report and learner reports |
| `local/examheartbeat:override` | Editing teacher, manager | Extra time, block and unblock, end attempts, assign roles |
| `local/examheartbeat:viewscreens` | Editing teacher, manager | Screenshots, live view, requests to share the screen |
| `local/examheartbeat:configure` | Editing teacher, manager | Settings per quiz |
| `local/examheartbeat:share` | Editing teacher, manager | Share the report; also needs `local/examheartbeat:report` |

In a quiz with separate groups, users without `moodle/site:accessallgroups` see and handle only learners of their own
groups. The plugin defines 17 web service functions for its own pages; they are described in the
[administration guide](docs/admin-guide.md#web-services).

## Security and privacy

- The plugin records presence, activity times, network address, user agent, device details and behaviour counters such as
  tab switches. It does not record keystrokes or typed answers.
- Screenshots show whatever the learner shares, including content outside the quiz. Learners decide about sharing. In the
  mode *Enforced*, the quiz stays locked until the screen is shared.
- Live video is sent directly between the two browsers. By default, a public STUN server of Google is contacted.
- Share links are readable without a login. Only a hash of the link is stored, and a link can be revoked.
- The Privacy API is implemented for export and deletion. Screenshots, monitoring data and the incident log each
  have a retention period.
- The legal basis and the information of learners remain the responsibility of the institution. The
  [privacy notes](docs/PRIVACY.md) list all stored data and contain a sample notice.

## Known limitations

- Lock and block act in the browser of the learner, and a learner with developer tools can remove them. *Block and end*
  submits the attempt on the server and is the option for a stop that has to hold.
- The plugin detects and reports. It does not enforce Safe Exam Browser, which is the task of the access rule
  `quizaccess_seb`, and it does not replace a proctoring service. The user agent used to detect Safe Exam Browser can be
  forged.
- Phones and tablets cannot share a screen. Battery and network details are not available in every browser, for example
  not in Safari.
- Live view needs a TURN server in networks that block direct connections. Without one, a picture every two seconds is
  shown. Each proctor can watch one learner at a time.
- The dashboard shows up to 500 monitored attempts per quiz, and the operations center covers up to 300 quizzes.
- Item analysis reads the last step of every question attempt. Check its figures against the quiz statistics of the
  Moodle version in use.
- Course backups contain the settings of a quiz, but not the monitoring data.

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the [GNU General Public License v3 or later](LICENSE).
Provided without warranty; use at your own risk.
