# Late submission penalty (assignfeedback_strathpenalty)

Shows the late penalty applied to a grade in the feedback ("- N marks") and the "See the calculation" breakdown, following core's release and hidden-grade rules. It also shows markers the offline-submission notice. It stores no data of its own.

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
