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
 * CLI script to minimise (purge) exceptional circumstances records (DESIGN 9.1).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_strathpenalty\local\purge\purger;

[$options, $unrecognised] = cli_get_params([
    'help' => false,
    'context' => '',
    'course' => '',
    'category' => '',
    'cmid' => '',
    'ended-before' => '',
    'created-before' => '',
    'all' => false,
    'execute' => false,
], [
    'h' => 'help',
]);

if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'core_admin', implode("\n  ", $unrecognised)));
}

$help = <<<EOT
Minimise exceptional circumstances records (local_strathpenalty).

Purged records keep what the late penalty calculation needs (assignment, submission, student or group,
due date, category, source and revoked state). The people who granted or revoked them, the team member
who claimed, and who last changed them are removed, and their dates are rounded down to midnight.
Breakdown snapshots are not changed. Already purged records are skipped, so the script can be rerun.

Without --execute nothing is changed: the script lists, per course, how many records would be purged.

Scope options (at least one is required; they combine with AND):
  --context=<id>              Records in this context and below (system, category, course or activity).
  --course=<id>               Records in this course.
  --category=<id>             Records in this course category, its subcategories and their courses.
  --cmid=<id>                 Records in this assignment (course module id).
  --ended-before=YYYY-MM-DD   Records in courses with an end date before this date (site timezone).
  --created-before=YYYY-MM-DD Records created before this date (site timezone).
  --all                       Every record (use alone to purge the whole site).

Other options:
  --execute                   Purge the records (default is a dry run).
  -h, --help                  Print this help.

Example:
  \$ sudo -u www-data /usr/bin/php local/strathpenalty/cli/purge.php --ended-before=2027-09-01
  \$ sudo -u www-data /usr/bin/php local/strathpenalty/cli/purge.php --ended-before=2027-09-01 --execute

EOT;

if ($options['help']) {
    echo $help;
    exit(0);
}

/**
 * Parse a YYYY-MM-DD option into the local midnight (site timezone) of that date.
 *
 * @param string $value The option value.
 * @param string $name The option name, for the error message.
 * @return int The timestamp.
 */
function local_strathpenalty_purge_parse_date(string $value, string $name): int {
    $timezone = \core_date::get_server_timezone_object();
    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone);
    if ($date === false || $date->format('Y-m-d') !== $value) {
        cli_error("--{$name} must be a date in the form YYYY-MM-DD.");
    }
    return $date->getTimestamp();
}

/**
 * Parse a positive integer id option.
 *
 * @param string $value The option value.
 * @param string $name The option name, for the error message.
 * @return int The id.
 */
function local_strathpenalty_purge_parse_id(string $value, string $name): int {
    if (!preg_match('/^[1-9][0-9]*$/', $value)) {
        cli_error("--{$name} must be a positive integer.");
    }
    return (int) $value;
}

$scope = ['all' => !empty($options['all'])];
$idoptions = ['context' => 'contextid', 'course' => 'courseid', 'category' => 'categoryid', 'cmid' => 'cmid'];
foreach ($idoptions as $name => $key) {
    if ((string) $options[$name] !== '') {
        $scope[$key] = local_strathpenalty_purge_parse_id((string) $options[$name], $name);
    }
}
$dateoptions = ['ended-before' => 'endedbefore', 'created-before' => 'createdbefore'];
foreach ($dateoptions as $name => $key) {
    if ((string) $options[$name] !== '') {
        $scope[$key] = local_strathpenalty_purge_parse_date((string) $options[$name], $name);
    }
}
if (count($scope) === 1 && !$scope['all']) {
    cli_error("At least one scope option is required (--context, --course, --category, --cmid, --ended-before, " .
        "--created-before or --all). Use --help for details.");
}
if (isset($scope['contextid']) && !\context::instance_by_id($scope['contextid'], IGNORE_MISSING)) {
    cli_error("Context {$scope['contextid']} does not exist.");
}

\core\session\manager::set_user(get_admin());

$purger = new purger($scope);
cli_writeln('Scope: ' . $purger->describe_scope());

$counts = $purger->count_by_course();
if (!$counts) {
    cli_writeln('No exceptional circumstances records to purge.');
    exit(0);
}

$shortnames = $DB->get_records_list('course', 'id', array_keys($counts), '', 'id, shortname');
$rows = [];
foreach ($counts as $courseid => $count) {
    $shortname = isset($shortnames[$courseid]) ? $shortnames[$courseid]->shortname : '';
    $rows[] = [$courseid, $shortname, $count];
}
$heading = $options['execute'] ? 'Records purged' : 'Records to purge';
if ($options['execute']) {
    $purged = $purger->execute();
    $rows = [];
    foreach ($purged as $courseid => $count) {
        $shortname = isset($shortnames[$courseid]) ? $shortnames[$courseid]->shortname : '';
        $rows[] = [$courseid, $shortname, $count];
    }
}

$total = 0;
cli_writeln(str_pad('Course id', 12) . str_pad('Short name', 40) . $heading);
foreach ($rows as [$courseid, $shortname, $count]) {
    cli_writeln(str_pad((string) $courseid, 12) . str_pad(core_text::substr($shortname, 0, 38), 40) . $count);
    $total += $count;
}
cli_writeln("Total: {$total}");
if (!$options['execute']) {
    cli_writeln('Dry run: nothing was changed. Rerun with --execute to purge.');
}
exit(0);
