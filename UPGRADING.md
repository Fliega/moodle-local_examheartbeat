# Upgrading

Notes for administrators and developers who move between versions of Exam Heartbeat.

## General procedure

1. Read the entries in [CHANGELOG.md](CHANGELOG.md) between the installed and the new version.
2. Back up the database and the Moodle data directory.
3. Replace the plugin folder with the new version. Do not copy it over the old folder, because removed files would stay.
4. Run *Site administration > Notifications*, or `php admin/cli/upgrade.php`.

Changes that need action, and changes to an API or the database, are listed here by version from now on. Earlier ones are
described in the changelog.

## 1.4.3

- The nightly cleanup deletes incidents that have not been changed for 365 days. Set *Keep the incident log for (days)*
  before the next night if your institution keeps them longer. A site that had changed *Keep monitoring data for (days)*
  starts with that number for both.
- It also deletes the records of attempts that were never submitted and alerts that were never closed, after the period in
  *Keep monitoring data for (days)*. Statistics in the exam report are calculated from these records.
