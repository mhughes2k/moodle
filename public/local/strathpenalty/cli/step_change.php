<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * CLI script for the step change from strathlate to the core grade penalty (DESIGN 9.2).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_strathpenalty\local\stepchange\step_change;

[$options, $unrecognised] = cli_get_params([
    'help' => false,
    'due-from' => '',
    'execute' => false,
    'manifest' => '',
    'rollback' => '',
], [
    'h' => 'help',
]);

if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'core_admin', implode("\n  ", $unrecognised)));
}

$help = <<<EOT
Step change from strathlate to the University late submission policy (local_strathpenalty).

For every assignment due on or after --due-from that has a due date and a point grade:
  - opted out of strathlate: Grade penalty is left unchanged;
  - Grade penalty already Yes: nothing to change;
  - otherwise: Grade penalty is set to Yes.
Each of these assignments is marked as decided, so teachers do not see the late-restore notice.
strathlate's exceptional circumstances reasons become categories. Assignments with conflicting duplicate
strathlate opt-out settings are listed for manual review (the lowest-id setting is used).
On --execute the --due-from date is stored as the late-restore cut-off and a manifest CSV is written.
If strathlate is no longer installed, only the cut-off is stored.

Without --execute nothing is changed. The script can be rerun (for example for later rollover batches).

Options:
  --due-from=YYYY-MM-DD   First due date in scope (site timezone). Required unless --rollback is given.
  --execute               Make the changes (default is a dry run).
  --manifest=<path>       Where to write the manifest
                          (default \$CFG->dataroot/local_strathpenalty/stepchange/manifest-<YmdHis>.csv).
  --rollback=<path>       Set Grade penalty back to No for the assignments the manifest switched on.
  -h, --help              Print this help.

Examples:
  \$ sudo -u www-data /usr/bin/php local/strathpenalty/cli/step_change.php --due-from=2027-09-01
  \$ sudo -u www-data /usr/bin/php local/strathpenalty/cli/step_change.php --due-from=2027-09-01 --execute
  \$ sudo -u www-data /usr/bin/php local/strathpenalty/cli/step_change.php --rollback=/path/to/manifest.csv --execute

EOT;

if ($options['help']) {
    echo $help;
    exit(0);
}

$execute = !empty($options['execute']);
$rollback = (string) $options['rollback'];
$duefromvalue = (string) $options['due-from'];

if ($rollback !== '' && $duefromvalue !== '') {
    cli_error('--rollback and --due-from cannot be used together.');
}

\core\session\manager::set_user(get_admin());

if ($rollback !== '') {
    if (!is_readable($rollback)) {
        cli_error("The manifest {$rollback} cannot be read.");
    }
    try {
        $count = step_change::rollback($rollback, $execute);
    } catch (\moodle_exception $exception) {
        cli_error($exception->getMessage());
    }
    if ($execute) {
        cli_writeln("Grade penalty set to No for {$count} assignment(s).");
    } else {
        cli_writeln("Grade penalty would be set to No for {$count} assignment(s).");
        cli_writeln('Dry run: nothing was changed. Rerun with --execute to roll back.');
    }
    exit(0);
}

if ($duefromvalue === '') {
    cli_error('--due-from is required. Use --help for details.');
}
$timezone = \core_date::get_server_timezone_object();
$duefromdate = \DateTimeImmutable::createFromFormat('!Y-m-d', $duefromvalue, $timezone);
if ($duefromdate === false || $duefromdate->format('Y-m-d') !== $duefromvalue) {
    cli_error('--due-from must be a date in the form YYYY-MM-DD.');
}
$manifest = (string) $options['manifest'];

$stepchange = new step_change($duefromdate->getTimestamp(), $execute, $manifest === '' ? null : $manifest);
try {
    $result = $stepchange->run();
} catch (\moodle_exception $exception) {
    cli_error($exception->getMessage());
}

$prefix = $execute ? '' : '[dry run] ';
cli_writeln("{$prefix}Assignments due from {$duefromvalue} ({$timezone->getName()}).");

if (!$result['strathlatepresent']) {
    cli_problem('WARNING: strathlate is not installed: no assignment was switched on or marked and no category was created.');
    if ($execute) {
        cli_writeln("The late-restore cut-off was set to {$duefromvalue}.");
    }
    exit(0);
}

foreach ($result['categories'] as $name) {
    cli_writeln($prefix . ($execute ? 'Created' : 'Would create') . " category: {$name}");
}

cli_writeln(str_pad('Assign id', 11) . str_pad('Cm id', 9) . str_pad('Course id', 11) . str_pad('Course', 22) .
    str_pad('Due date', 18) . 'Action');
foreach ($result['rows'] as $row) {
    cli_writeln(str_pad((string) $row['assignid'], 11) . str_pad((string) $row['cmid'], 9) .
        str_pad((string) $row['courseid'], 11) . str_pad(core_text::substr($row['courseshortname'], 0, 20), 22) .
        str_pad(userdate($row['duedate'], '%Y-%m-%d %H:%M', $timezone->getName()), 18) . $row['action']);
}

cli_writeln('');
cli_writeln("{$prefix}Switched on: {$result['switchedon']}");
cli_writeln("{$prefix}Opted out (unchanged): {$result['optedout']}");
cli_writeln("{$prefix}Already on: {$result['alreadyon']}");
cli_writeln("{$prefix}Marked as decided: {$result['marked']}");
cli_writeln("{$prefix}Categories created: {$result['categoriescreated']}");

if ($result['conflicts']) {
    cli_writeln('');
    cli_writeln('Assignments with conflicting duplicate strathlate opt-out settings (review by hand; the lowest-id setting ' .
        'was used): ' . implode(', ', $result['conflicts']));
}

if ($execute) {
    cli_writeln("The late-restore cut-off was set to {$duefromvalue}.");
    cli_writeln("Manifest: {$result['manifest']}");
} else {
    cli_writeln('Dry run: nothing was changed. Rerun with --execute to apply.');
}
exit(0);
