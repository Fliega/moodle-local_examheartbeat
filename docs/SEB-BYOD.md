# Safe Exam Browser and bring your own device

Most problems in large exams are caused by the device, the browser or the network. This guide explains what Exam Heartbeat sees and what to do about it.

## What is measured

| Signal | Source | Notes |
|---|---|---|
| Safe Exam Browser | User agent contains a SEB marker | A convenience signal, not security. A user agent can be faked. |
| SEB required | Moodle's `quizaccess_seb` settings for the quiz | Raises a critical alert for learners not in SEB |
| Lab or own device | Your list of exam room networks and the learner's address | Unknown if no networks are listed |
| Platform and device type | User agent | Windows, macOS, Linux, iPadOS, iOS, Android, ChromeOS |
| Battery | Battery Status API | Not available in Safari or Firefox |
| Connection quality | Heartbeat round trip time, smoothed, and network type | Works everywhere |
| Browser freeze | Event loop lag measured in the page | Detects a stuck or overloaded browser |
| Restarts | A new client id after a gap in heartbeats | A browser or SEB that keeps restarting |
| Camera | Whether a camera track is live | No images are captured |

## Playbook

**Safe Exam Browser missing.** Check the learner's start link. If SEB is required, Moodle should have refused them already. If not, the quiz settings and the user agent need a look. Log an incident, category *Safe Exam Browser*.

**Browser stalled or restarts.** Ask the learner to wait 30 seconds. If it repeats, move them to a spare device and extend their time. Log the incident.

**Battery low.** Offer a charger. For critical, message them. If the device dies, extend their time and note the cause.

**Slow connection for several learners.** Look at the Devices view. If they share a room, you have a wifi problem. Raise an incident, category *Network and wifi*, and escalate to IT.

**Camera problem.** Ask the learner to check permissions. If you run a separate camera proctoring tool, turn the camera check off, because two tools can compete for one camera.

## What this does not do

It does not enforce Safe Exam Browser, restrict apps or manage exam keys. That belongs to Moodle's SEB access rule and to SEB itself.
