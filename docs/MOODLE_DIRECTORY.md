# Listing for the Moodle plugins directory

## Name

Exam Heartbeat: live monitoring for online quiz exams

## Short summary

Live exam dashboard for the Moodle quiz: see who is connected, inactive or in trouble, send messages, add time, log incidents and get a report afterwards. Optional screen sharing. Beta for Moodle 5.0 to 5.3.

## Description

In a room with 200 laptops, somebody's connection drops, a battery runs low and a browser freezes, often at the same time. Without monitoring, supervisors hear about it when a hand goes up, or after the exam. Exam Heartbeat lets the browser of each student report to Moodle every 15 seconds and shows on one page who needs help.

### During the exam

- A tile for each student shows whether they are active, inactive, away, lost or finished, with progress and time left
- 26 types of alert cover lost connections, slow networks, low batteries, frozen browsers, tab switches, copy and paste, changed addresses and missing Safe Exam Browser
- Supervisors send a message to one student or to all and see who has confirmed it
- They extend time, pause a student or end an attempt from the same page
- An incident log records what happened, who took care of it and how it was solved

The Exam operations center lists running, upcoming and recent exams for support staff.

### After the exam

The exam report brings together outages, incidents, interventions and unanswered questions. It adds statistics such as Cronbach's alpha, item facility and item discrimination. It can be sent by email or shared through a link that expires and hides student names by default. Data can be downloaded as CSV.

### Screen sharing is a separate choice

It is off by default. Teachers can make it optional, required or enforced for a quiz. While a screen is shared, a screenshot is saved every ten seconds, and supervisors can watch live without recording. An optional camera check only tells whether a camera is on; no picture is transmitted. Before the attempt, students see a notice about what is recorded, who can see it and for how long.

### Roles

Teachers without editing rights can watch, send messages, pause students, write incidents and read reports. Extra time, ending attempts, screenshots, live view, quiz settings and sharing reports are reserved for editing teachers and managers. In quizzes with separate groups, staff without access to all groups only see their own students.

### Data protection comes first

Monitoring an exam means processing personal data, so clarify the legal basis and inform students before you use the plugin.

- Stored are times of activity, network address, browser and device details, battery and connection state, counts of tab switches and copy actions, alerts, messages, incidents and, if used, screenshots.
- Keystrokes, typed answers and camera images are not recorded. Screenshots contain everything visible on the shared screen, also private windows.
- Attempt records with network address and device details, events, alerts, messages and the incident log are deleted after 365 days, and screenshots after 90 days. The periods can be changed. With the value 0, the data stays until the quiz is deleted.
- Live view connects the two browsers directly. By default, a public STUN server of Google is contacted for this and sees both network addresses. You can enter your own server or none.
- The Moodle Privacy API is supported for export and deletion.

### Setting it up

1. Install the plugin on a test site and check that cron runs every minute.
2. Open Site administration > Plugins > Local plugins > Exam Heartbeat. Monitoring is on for every quiz by default, so change Defaults for every quiz if you want to choose single quizzes.
3. Enter the networks of your exam rooms if you want to tell room computers from private devices.
4. Adapt the Exam Heartbeat options in the settings of a quiz.
5. Run a practice quiz, then choose Open the exam dashboard on the quiz page.

### Suite

- local_examheartbeat: this plugin, with the dashboard, alerts, messages, incident log and reports. Mandatory.
- quiz_examheartbeat: adds an Exam Heartbeat entry to the Results menu of each quiz. Optional.

### Please consider

- This is a beta version. Thresholds and functions can still change.
- An alert is a reason to look and does not prove cheating. A tab switch or a lost connection often has a harmless cause.
- Pausing works in the browser and can be bypassed with technical knowledge. Block and end submits the attempt on the server.
- The plugin does not enforce Safe Exam Browser. The Moodle access rule for it does.
- Screen sharing needs HTTPS and a desktop browser. Phones and tablets cannot share their screen.
- The dashboard shows up to 500 attempts per quiz.

## Tags

exam monitoring, online exam, proctoring, quiz, invigilation, Safe Exam Browser, screen sharing, incident log

## Links

- Source code: https://github.com/Fliega/moodle-local_examheartbeat
- Documentation: https://github.com/Fliega/moodle-local_examheartbeat#readme
- Issue tracker: https://github.com/Fliega/moodle-local_examheartbeat/issues
