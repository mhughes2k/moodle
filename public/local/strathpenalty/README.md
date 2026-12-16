# Late submission policy (local_strathpenalty)

The University late submission policy for Moodle 5.3 assignments, built on core grade penalties. It replaces
strathlate and is made up of five plugins:

| Plugin | Purpose |
|---|---|
| `local_strathpenalty` | Shared logic: the penalty scheme, working-day calendar, exceptional circumstances, categories, breakdown snapshots, CLI scripts, privacy. |
| `gradepenalty_strathpenalty` | The core grade penalty calculator. |
| `assignsubmission_strathpenalty` | What students see on the assignment page, and exceptional circumstances claims. |
| `assignfeedback_strathpenalty` | The late penalty breakdown in feedback. |
| `report_strathpenalty` | The late submissions reports and staff grant/revoke actions. |

Requires Moodle 5.3 (2026100500) or later. Install all five plugins together.

The specification (what the plugins do, differences from strathlate, known issues and the string table) is
[SPEC.md](https://bitbucket.org/strathuniversity/gradepenaltyport/src/main/SPEC.md) in the gradepenaltyport repository.

## CLI scripts

Both scripts run a dry run by default; add `--execute` to make changes. Use `--help` for every option.

### Step change: `cli/step_change.php`

Switches Grade penalty on for assignments due from a date, carrying strathlate opt-outs forward, turns strathlate's
exceptional circumstances reasons into categories, marks the assignments as decided and stores the late-restore cut-off.
On `--execute` a manifest CSV is written (default `$CFG->dataroot/local_strathpenalty/stepchange/manifest-<YmdHis>.csv`).
It logs nothing in Moodle: its output and the manifest are the record. Rerun it for each rollover batch while strathlate
is installed.

    php local/strathpenalty/cli/step_change.php --due-from=2027-09-01
    php local/strathpenalty/cli/step_change.php --due-from=2027-09-01 --execute
    php local/strathpenalty/cli/step_change.php --rollback=<manifest> --execute

### Purge: `cli/purge.php`

Minimises exceptional circumstances records: removes who granted, revoked or last changed them (and, on group
submissions, which member claimed) and rounds their dates down to midnight. What the late penalty needs is kept, so
grades do not change. Breakdown snapshots are not changed. Already purged records are skipped. At least one scope option
is required: `--context`, `--course`, `--category`, `--cmid`, `--ended-before=YYYY-MM-DD`, `--created-before=YYYY-MM-DD`
or `--all` (scopes combine with AND). One event per course is logged.

    php local/strathpenalty/cli/purge.php --ended-before=2027-09-01
    php local/strathpenalty/cli/purge.php --ended-before=2027-09-01 --execute

## Site policy

Enable `gradepenalty_strathpenalty` as the only grade penalty plugin, disable `gradepenalty_duedate` (and delete any
leftover due-date rule), and make sure grade penalties are enabled for assignments. Another penalty plugin running after
this one can break the pass-mark floor (known issue K-3).

## After a backup restore

Core does not back up the late deduction on grades (known issue K-1). A restored grade keeps its penalised final grade
only until the gradebook next regrades, which the restore makes due: then the final grade goes back to the raw mark and
the late penalty is lost. Straight after restoring or importing a course with graded late submissions, run
**Recalculate penalties** for the course or the activity.

## Runbook (go-live)

Runs on the **June clone** of the current-year instance.

1. Any time before: run the strathlate archive export rehearsal (out of this build: it ships in a final strathlate release).
2. Deploy the strathfm release that drops its strathlate ties (ticket 07). **Load the working-day calendar** for at least
   the next six months (feeds, bulk textarea or management page; ticket 12) before the switch.
3. Take a **database snapshot of the clone** (pre-go-live rollback point). Turn maintenance mode on.
4. Run the final archive export on the clone.
5. Deploy and upgrade: the five new plugins install alongside strathlate.
6. After next year's courses are rolled forward and dated: run `php local/strathpenalty/cli/step_change.php
   --due-from=<academic year start>` (dry run), review, then `--execute`. Review its report of the 32 **conflicting
   duplicate opt-out** assignments by hand (ticket 11). Rerun for later rollover batches while strathlate is installed.
7. Site policy (ticket 06 decision 1): enable `gradepenalty_strathpenalty` as the only penalty plugin, **disable
   `gradepenalty_duedate` and delete its leftover rule** (ticket 11: one stray due-date rule), and make sure penalties are
   enabled for assign.
8. Set the policy URL (`local_strathpenalty | policyurl`). Re-apply any role customisations by hand (archetypes only).
9. Review the **6 legacy-frozen courses** (9450, 10747, 17948, 19176, 19180, 19182; tickets 11, 15) by hand.
10. After the **last** rollover batch: uninstall `assignfeedback_strathlate` then `assignsubmission_strathlate`
    (`admin/cli/uninstall_plugins.php`) and remove their code.
11. Turn maintenance mode off. When the old instance retires, run the archive export there too.

Rollback: before go-live — restore the snapshot or re-clone, then rerun. After go-live, before uninstall — `step_change.php
--rollback=<manifest> --execute` to switch the manifest's assignments back to Grade penalty = No, **disable our penalty
plugin** (`gradepenalty_strathpenalty`), and leave strathlate in charge. After uninstall: fix forward (the manifest can
still switch Grade penalty off while fixing).

