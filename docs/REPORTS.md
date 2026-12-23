# Reports and metrics

One report per quiz, built on demand from the monitoring data and Moodle's attempts. It is rendered to Markdown, HTML and plain text, and is the same content everywhere. A real sample is in [images/sample-report.md](images/sample-report.md).

## Sections

1. **Participation**: attempts, learners, finished and completion rate, abandoned, overdue, in progress.
2. **Availability and outages**: monitoring uptime, outage minutes, mass loss events, peak concurrency, heartbeats received, and a list of outage windows. A window is one of: a *gap* (missing heartbeat minutes), a *flat line* (no heartbeats while learners were live) or a *mass loss* (many learners lost at once).
3. **Integrity signals**: critical alerts, lost learners, highest risk learners, screenshots, alerts by type.
4. **Devices, Safe Exam Browser and network**: SEB use, own device share, platforms, device types, median and 95th percentile delay, stalls, restarts, low battery, slow network, camera problems, missing SEB, and the share of learners with any device problem.
5. **Timing**: overshoots, worst overshoot, average and median time used, learners who used almost all the time.
6. **Unanswered questions**: learners who submitted with blanks, questions nobody answered, average share unanswered.
7. **Exceptions and interventions**: overrides, extensions, force submits, roles, locks, blocks, messages and confirmations.
8. **Incident log**: totals, show stoppers, escalated, unaddressed, median time to address, and the full table.
9. **Academic measures**: see below.
10. **Overall situation**: a verdict and the reasons.

## Academic measures

| Measure | Meaning |
|---|---|
| Mean, median, quartiles, range | Location and spread of grades |
| Standard deviation | Sample standard deviation |
| 95% confidence interval of the mean | Using a t distribution |
| Skewness | Adjusted Fisher-Pearson (G1) |
| Kurtosis | Excess kurtosis (G2) |
| Pass rate | Against the quiz pass grade, if one is set |
| Cronbach alpha | Reliability from item scores. Equals KR-20 for right or wrong items |
| Standard error of measurement | SD times the square root of one minus alpha |
| Item facility | Share of learners who got an item right |
| Item discrimination | Correlation of the item with the rest of the test (item-rest) |
| Time and grade correlation | Pearson correlation |

Flagged items, in this order: negative discrimination (usually a wrong answer key), too hard (facility below 0.2), too easy (facility above 0.95), and weak discrimination (below 0.1).

Item analysis reads the last step of every question attempt. This is the part that most needs checking on your Moodle version.

## The verdict

| Level | Meaning |
|---|---|
| Smooth | Nothing noteworthy |
| Minor issues | Small numbers of lost learners, device problems or incidents |
| Disrupted | Mass loss, 10 percent or more of learners affected, overshoots of 5 percent or more, three or more escalations, or an unaddressed incident |
| Compromised | A show stopper, 10 or more outage minutes, or three or more unaddressed incidents |

The reasons are listed under the verdict so nobody has to guess.

## Sharing

- **Email**: up to 10 recipients, 20 emails an hour per person, with an optional personal note. The report is in the body.
- **Link**: a 48 character random token, a public read only page, an end after 90 days at most, view counter, switch off at any time, and learner names replaced by pseudonyms by default. Pseudonyms are stable for a learner within the site but cannot be reversed without the site salt. The address is shown once, when the link is created, because only a hash of it is stored. A link stops working when its creator may no longer share the report, and it shows only the learners the creator may see.
- Everything shared is logged as an event.

## Learner report and screenshots (1.1.0)

The exam report covers the whole quiz. For one learner, open **Learners and screenshots** from the dashboard toolbar or the staff link on the quiz page (`/local/examheartbeat/learners.php?cmid=<id>`). It lists every monitored attempt, finished ones included, for as long as the data is kept.

- **Learner report** (needs `local/examheartbeat:report`): attempt, time used, grade, questions answered, integrity counters, device, Safe Exam Browser and network, every alert with its resolution, incidents, proctor actions, screenshots and the full timeline. Download it as a single HTML file, with the screenshots embedded (up to 400) or without.
- **Screenshots** (needs `local/examheartbeat:viewscreens`): all screenshots of one attempt, oldest first, 48 per page. Download them as a ZIP for one learner or for the whole quiz. Each learner and attempt gets a folder, and `index.csv` lists time, reason and size. Every download is written to the learner's timeline.
- Screenshots are deleted after the number of days in *Keep screenshots for* (default 90, 0 keeps them). The pages show the date the oldest screenshots will go.
