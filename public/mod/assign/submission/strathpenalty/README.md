# Late submission (assignsubmission_strathpenalty)

Shows students the late penalty status of their submission (band strip, details page with the timeline) and the exceptional circumstances claim form, and gives staff a summary in the grading table. It stores no data of its own. It carries `local_strathpenalty`'s exceptional circumstances and breakdown snapshots through backup and restore, and shows the late-restore notice.

This plugin is one of five that together implement the University late submission policy for Moodle 5.3 assignments on
core grade penalties. Install all five together:

| Plugin | Purpose |
|---|---|
| `local_strathpenalty` | Shared logic and data: penalty scheme, working-day calendar, exceptional circumstances, CLI scripts, privacy. Its README holds the site policy and the go-live runbook. |
| `gradepenalty_strathpenalty` | The core grade penalty calculator. |
| `assignsubmission_strathpenalty` | What students see on the assignment page, and exceptional circumstances claims. |
| `assignfeedback_strathpenalty` | The late penalty breakdown in feedback. |
| `report_strathpenalty` | The late submissions reports and staff grant/revoke actions. |

Requires Moodle 5.3 (2026100500) and `local_strathpenalty`.

The specification (what the plugins do, differences from strathlate, known issues and the string table) is
[SPEC.md](https://bitbucket.org/strathuniversity/gradepenaltyport/src/main/SPEC.md) in the gradepenaltyport repository.
