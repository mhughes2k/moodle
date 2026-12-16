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
 * Late submission report: cross-course view of one user (system context).
 *
 * @package    report_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core_reportbuilder\system_report_factory;
use report_strathpenalty\event\report_viewed;
use report_strathpenalty\reportbuilder\local\systemreports\user_submissions;

require(__DIR__ . '/../../config.php');

$userid = required_param('userid', PARAM_INT);

require_login();
$context = context_system::instance();
require_capability('local/strathpenalty:viewalllatesubmissionreports', $context);
$user = core_user::get_user($userid, '*', MUST_EXIST);

$title = get_string('heading', 'report_strathpenalty', fullname($user));
$PAGE->set_url(new moodle_url('/report/strathpenalty/user.php', ['userid' => $userid]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$PAGE->set_title($title);
$PAGE->set_heading($title);

report_viewed::create_for_view($context, report_viewed::VIEW_USER, (int) $USER->id, $userid)->trigger();

$report = system_report_factory::create(user_submissions::class, $context, '', '', 0, ['userid' => $userid]);

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo $report->output();
echo $OUTPUT->footer();
