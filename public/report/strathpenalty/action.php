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
 * Grant or revoke exceptional circumstances from the activity view (T14): GET confirms, POST applies.
 *
 * @package    report_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_strathpenalty\local\action_controller;

require(__DIR__ . '/../../config.php');

$action = required_param('action', PARAM_ALPHA);
$contextid = required_param('contextid', PARAM_INT);
action_controller::require_valid_action($action);

[$context, $course, $cm] = action_controller::resolve_context($contextid);
require_login($course, false, $cm);

if ($action === action_controller::ACTION_REVOKE) {
    $id = required_param('excircsid', PARAM_INT);
} else {
    $id = required_param('submissionid', PARAM_INT);
}
$controller = action_controller::create($action, $context, $id);

$title = get_string('action_' . $action, 'report_strathpenalty');
$PAGE->set_url($controller->get_page_url());
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => context_course::instance($course->id)]));

$form = $controller->get_form();
if ($form->is_cancelled()) {
    redirect($controller->get_return_url());
}
if ($data = $form->get_data()) {
    foreach ($controller->process($data, (int) $USER->id) as [$message, $type]) {
        \core\notification::add($message, $type);
    }
    redirect($controller->get_return_url());
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
$form->display();
echo $OUTPUT->footer();
