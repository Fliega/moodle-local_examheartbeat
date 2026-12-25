# Administration guide

This guide covers settings, access paths, web services, operation and development. Data protection is described in the
[privacy notes](PRIVACY.md).

## Settings

*Site administration > Plugins > Local plugins > Exam Heartbeat*

### General

| Setting | Default | Meaning |
| --- | --- | --- |
| Lab networks | Empty | Networks of the exam rooms, for example `10.20.0.0/16`. Learners outside them count as using their own device |
| Keep screenshots for (days) | 90 | 0 keeps screenshots until the quiz is deleted |
| Keep monitoring data for (days) | 365 | Applies to the record of each attempt with network address and device details, events, alerts, messages and ended share links, also when an attempt was never submitted. 0 keeps them until the quiz is deleted |
| Keep the incident log for (days) | 365 | Applies to incidents and their history, counted from the last change. 0 keeps them until the quiz is deleted |
| Live video connection servers | `stun:stun.l.google.com:19302` | One per line: `stun:host:port` or `turn:host:port\|username\|password`. A TURN server is needed across strict firewalls |
| Roles proctors may hand out | None | Only roles that the proctor may assign are offered |

### Defaults for every quiz

Settings marked with (T) can be changed by teachers per quiz. All others are set by the site administrator, because they
affect the server load. Site administrators can also change them for one quiz in the dashboard. A quiz stores only the
choices of the teacher, so a changed site default reaches every quiz.

| Setting | Default | Meaning |
| --- | --- | --- |
| Monitoring (T) | On | Heartbeat on or off for the quiz |
| Heartbeat interval | 15 s | How often a browser reports, 5 to 120 s |
| Inactive after | 120 s | No mouse, keyboard or touch input for this time |
| Lost after | 60 s | No heartbeat for this time, never less than two heartbeats |
| Stuck after | 300 s | Same page and no new answer while still active |
| Tab switches before alert | 3 | Twice this number is critical |
| Focus losses before alert | 6 | |
| Copy and paste actions before alert | 3 | Copies, cuts and pastes together |
| Address change check (T) | Any change | Off, any change, or different network (/24 or /64) |
| Ask learners to share their screen (T) | Off | Off, optional, required, enforced. Proctors can always ask one learner |
| Screenshots (screen capture) (T) | On | Saved while a screen is shared |
| Screenshot interval | 10 s | At least 5 s. 0 saves screenshots only on request. One screenshot has about 100 to 200 KB |
| Live screen sharing (video) (T) | On | Live view of a shared screen, not recorded |
| Low time warning | 300 s | Learners with this little time left are flagged |
| Fast finish threshold | 15 % | Information alert below this share of the time limit. 0 switches it off |
| Notify teachers (T) | Off | Message about critical alerts when nobody has had the dashboard open for two minutes |
| Low battery | 20 % | Half of it is critical |
| Slow connection | 2000 ms | Round trip of a heartbeat. Twice this value is critical |
| Browser freeze | 8000 ms | Time without response of the browser |
| Camera check (T) | Off | Off, optional, required |
| Safe Exam Browser check (T) | On | Critical alert if the quiz requires Safe Exam Browser and a learner does not use it |

## Alert types

| Group | Alerts |
| --- | --- |
| Presence | Lost, inactive, stuck, behind schedule, time running out, finished very fast |
| Identity | Address changed, browser changed, open on two devices |
| Behaviour | Left the quiz tab, window lost focus, copy and paste, left full screen, Print Screen, repeated reloads |
| Network | Offline, slow connection, browser stalled |
| Device | Battery low, browser restarted repeatedly, camera problem, Safe Exam Browser missing |
| Screen | Stopped sharing, declined, shared only part of the screen |
| Request | Asked for help |

## Companion plugin

| Plugin | Folder | Required | Function |
| --- | --- | --- | --- |
| `local_examheartbeat` | `local/examheartbeat` | Yes | Dashboard, alerts, messages, incident log, reports, sharing, learner side |
| `quiz_examheartbeat` | `mod/quiz/report/examheartbeat` | Optional | Entry in the quiz *Results* menu that opens the dashboard or the report |

Install the local plugin first. Moodle does not install the report plugin without it. The report plugin stores no data, so
removing it does not affect exam data. If `local_examheartbeat` is removed, uninstall the report plugin as well.

All pages are also available without the companion:

| Page | Address |
| --- | --- |
| Dashboard | `/local/examheartbeat/monitor.php?cmid=<course module id>` |
| Exam report | The dashboard address with `&open=report` |
| Incident log | The dashboard address with `&open=incidents` |
| Learners and screenshots | `/local/examheartbeat/learners.php?cmid=<course module id>` |
| Operations center | `/local/examheartbeat/index.php` |

## How it works

```
Learner browser            Moodle                         Proctor browser
  beacon.js  --beat-->  local_examheartbeat_beat --> DB     monitor.js
  (15 s)     <--cmds--  rules, alerts, commands             <--poll-- (delta)
                                                            panels.js, charts.js
  a hook adds the beacon to quiz attempt pages          scheduled task: lost and stuck rules
```

- A hook adds the learner script to attempt and summary pages. Previews are not monitored.
- Polling transfers only events that are newer than the last known one. A hidden dashboard tab polls every 15 seconds.
- A scheduled task evaluates time based rules every minute, so a learner whose browser no longer reports is still flagged.
  The cleanup task runs daily at 03:17.
- The report is built from one data set and rendered as Markdown, HTML or plain text.
- Share links contain a random token of 48 characters. Only its hash is stored, and a link works only while its creator may
  share the report.

## Web services

All functions are AJAX functions for the pages of the plugin.

| Function | Purpose |
| --- | --- |
| `local_examheartbeat_beat` | Heartbeat of a learner; returns pending messages and commands |
| `local_examheartbeat_ack_command` | Confirmation of a message by the learner |
| `local_examheartbeat_upload_screenshot` | Stores a screenshot of a shared screen |
| `local_examheartbeat_upload_live_frame` | Replaces the current picture of the live view |
| `local_examheartbeat_get_live_frame` | Returns the current picture of the live view |
| `local_examheartbeat_screen_beat` | State of the screen sharing window |
| `local_examheartbeat_rtc_learner` | Connection details of the live video, learner side |
| `local_examheartbeat_rtc_viewer` | Connection details of the live video, proctor side |
| `local_examheartbeat_poll` | Current state of a quiz for the dashboard |
| `local_examheartbeat_get_session` | Details of one monitored attempt |
| `local_examheartbeat_execute_action` | Actions such as message, lock, extra time, role and alert handling |
| `local_examheartbeat_save_config` | Saves the settings of a quiz |
| `local_examheartbeat_list_messages` | Sent messages with delivery and confirmation counts |
| `local_examheartbeat_save_note` | Creates or changes an incident |
| `local_examheartbeat_list_notes` | Lists incidents or the history of one incident |
| `local_examheartbeat_get_report` | Builds the exam report |
| `local_examheartbeat_share_report` | Sends the report by email, creates or revokes a share link |

## Limits

| Limit | Value |
| --- | --- |
| Monitored attempts shown per quiz in the dashboard | 500 |
| Quizzes in the operations center | 300 |
| Screenshots per attempt | 5000 |
| Timeline entries per attempt | 20 000 |
| Recipients per report email | 10 |
| Report emails per person and hour | 20 |
| Lifetime of a share link | 90 days |

## Development

The JavaScript in `amd/build` is ready to use, so an installation needs no build step. `node dev/build_amd.js` rebuilds it
with esbuild during development. Before a release, run `grunt amd` in the Moodle folder, because the continuous integration
compares the files with the build of Moodle. The repository contains PHPUnit and Behat tests and a workflow for
`moodle-plugin-ci`.
