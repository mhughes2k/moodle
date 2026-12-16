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
 * Late submission report: activity view (module context) or course view (course context).
 *
 * @package    report_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core_reportbuilder\system_report_factory;
use report_strathpenalty\event\report_viewed;
use report_strathpenalty\local\action_controller;
use report_strathpenalty\reportbuilder\local\systemreports\activity_submissions;
use report_strathpenalty\reportbuilder\local\systemreports\course_summary;

require(__DIR__ . '/../../config.php');

$contextid = required_param('contextid', PARAM_INT);
$context = context::instance_by_id($contextid, IGNORE_MISSING);

if ($context instanceof context_module) {
    [$context, $course, $cm] = action_controller::resolve_context($contextid);
    require_login($course, false, $cm);
    $reportclass = activity_submissions::class;
    $view = report_viewed::VIEW_ACTIVITY;
} else if ($context instanceof context_course) {
    $course = get_course($context->instanceid);
    require_login($course, false);
    $reportclass = course_summary::class;
    $view = report_viewed::VIEW_COURSE;
} else {
    throw new moodle_exception('invalidcontext');
}
require_capability('local/strathpenalty:viewlatesubmissionreport', $context);

$title = get_string('heading', 'report_strathpenalty', $context->get_context_name(false));
$PAGE->set_url(new moodle_url('/report/strathpenalty/index.php', ['contextid' => $context->id]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => context_course::instance($course->id)]));

report_viewed::create_for_view($context, $view, (int) $USER->id)->trigger();

$report = system_report_factory::create($reportclass, $context);

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo $report->output();
echo $OUTPUT->footer();
