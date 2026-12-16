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
 * Working-day calendar management page for the site, a course category or a course (DESIGN 8.6, decision I-6).
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use local_strathpenalty\form\calendar_row_form;
use local_strathpenalty\local\calendar\alerts;
use local_strathpenalty\local\calendar\calendar_manager;
use local_strathpenalty\local\calendar\feed_config;
use local_strathpenalty\output\affected_assignments;
use local_strathpenalty\output\calendar_rows;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$contextid = optional_param('contextid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$changedparam = optional_param('changed', '', PARAM_TEXT);

$context = $contextid ? context::instance_by_id($contextid, MUST_EXIST) : context_system::instance();
if (!in_array((int) $context->contextlevel, [CONTEXT_SYSTEM, CONTEXT_COURSECAT, CONTEXT_COURSE], true)) {
    throw new moodle_exception('invalidcontext');
}
$issystem = $context->contextlevel == CONTEXT_SYSTEM;
$pageurl = new moodle_url('/local/strathpenalty/calendar.php', ['contextid' => $context->id]);

if ($issystem) {
    admin_externalpage_setup('local_strathpenalty_calendar', '', ['contextid' => $context->id]);
    $heading = get_string('calendar_heading', 'local_strathpenalty');
} else {
    if ($context->contextlevel == CONTEXT_COURSE) {
        require_login($context->instanceid, false);
        $PAGE->set_pagelayout('incourse');
    } else {
        require_login();
        $PAGE->set_context($context);
        $PAGE->set_pagelayout('admin');
    }
    $PAGE->set_url($pageurl);
    $heading = get_string('calendar_heading_context', 'local_strathpenalty', $context->get_context_name(false));
    $PAGE->set_title($heading);
    $PAGE->set_heading($context->get_context_name(false));
}
require_capability('local/strathpenalty:manageworkingdaycalendar', $context);

// Rows created on this page belong to this context (null = site-wide).
$rowcontext = $issystem ? null : $context;

// Redirect back to the page, carrying the changed dates for the affected assignments panel.
$redirectwithchanges = function (array $dates, string $message) use ($pageurl): void {
    $params = [];
    $dates = array_values(array_unique(array_filter($dates)));
    if ($dates) {
        sort($dates);
        $params['changed'] = implode(',', $dates);
    }
    redirect(new moodle_url($pageurl, $params), $message, null, notification::NOTIFY_SUCCESS);
};

// Load the row an action applies to and check it may be changed here.
$row = null;
if (in_array($action, ['edit', 'delete', 'except'], true)) {
    $row = $DB->get_record('local_strathpenalty_calendar', ['id' => required_param('id', PARAM_INT)], '*', MUST_EXIST);
    $isfeedrow = str_starts_with($row->source, calendar_manager::SOURCE_FEED_PREFIX);
    if ($action === 'except') {
        // Any page may cancel a feed closure, with an exception in its own context.
        if (!$isfeedrow) {
            throw new moodle_exception('calendar_error_notfeed', 'local_strathpenalty');
        }
    } else {
        $ownrow = $issystem ? $row->contextid === null : ((int) $row->contextid === (int) $context->id);
        if (!$ownrow) {
            throw new moodle_exception('calendar_error_wrongcontext', 'local_strathpenalty');
        }
        if ($isfeedrow) {
            throw new moodle_exception('calendar_error_feedreadonly', 'local_strathpenalty');
        }
    }
}

if (($action === 'delete' || $action === 'except') && optional_param('confirm', 0, PARAM_BOOL)) {
    require_sesskey();
    try {
        if ($action === 'delete') {
            calendar_manager::delete_row((int) $row->id);
            $message = get_string('calendar_deleted', 'local_strathpenalty');
        } else {
            calendar_manager::add_row($rowcontext, $row->calendardate, calendar_manager::KIND_EXCEPTION, null);
            $message = get_string('calendar_saved', 'local_strathpenalty');
        }
    } catch (moodle_exception $exception) {
        redirect($pageurl, $exception->getMessage(), null, notification::NOTIFY_ERROR);
    }
    $redirectwithchanges([$row->calendardate], $message);
}

$form = null;
if ($action === 'add' || $action === 'edit') {
    $form = new calendar_row_form(
        new moodle_url($pageurl, ['action' => $action]),
        ['contextid' => $context->id, 'row' => $row],
    );
    if ($form->is_cancelled()) {
        redirect($pageurl);
    }
    if ($data = $form->get_data()) {
        $date = $form->get_calendar_date();
        try {
            if ($row) {
                calendar_manager::update_row((int) $row->id, $date, $data->label);
                $changed = $date === $row->calendardate ? [] : [$row->calendardate, $date];
            } else {
                calendar_manager::add_row($rowcontext, $date, $data->kind, $data->label);
                $changed = [$date];
            }
        } catch (moodle_exception $exception) {
            redirect($pageurl, $exception->getMessage(), null, notification::NOTIFY_ERROR);
        }
        $redirectwithchanges($changed, get_string('calendar_saved', 'local_strathpenalty'));
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading($heading);

if ($action === 'delete' || $action === 'except') {
    $timestamp = calendar_row_form::date_to_timestamp($row->calendardate);
    $datetext = userdate($timestamp, get_string('strftimedaydate', 'langconfig'), core_date::get_server_timezone());
    $confirmurl = new moodle_url($pageurl, ['action' => $action, 'id' => $row->id, 'confirm' => 1]);
    if ($action === 'delete') {
        $message = get_string('calendar_deleteconfirm', 'local_strathpenalty', $datetext);
        $button = new single_button($confirmurl, get_string('delete'), 'post', single_button::BUTTON_DANGER);
    } else {
        $message = get_string('calendar_addexceptionconfirm', 'local_strathpenalty', $datetext);
        $button = new single_button($confirmurl, get_string('calendar_addexception', 'local_strathpenalty'), 'post');
    }
    echo $OUTPUT->confirm($message, $button, $pageurl);
} else if ($form !== null) {
    echo $OUTPUT->heading(get_string($row ? 'calendar_edit' : 'calendar_add', 'local_strathpenalty'), 3);
    $form->display();
} else {
    if ($issystem && alerts::is_stale()) {
        echo $OUTPUT->notification(
            get_string('calendar_stale', 'local_strathpenalty', alerts::STALE_DAYS),
            notification::NOTIFY_WARNING,
        );
    }

    // Affected assignments panel (ticket 12 decision 9).
    $sections = [];
    $dates = array_values(array_unique(array_filter(
        array_map('trim', explode(',', $changedparam)),
        fn(string $value): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && calendar_manager::is_valid_date($value),
    )));
    if ($dates) {
        sort($dates);
        $sections[] = [
            'feedname' => null,
            'dates' => $dates,
            'assignments' => calendar_manager::affected_assignments($dates, $rowcontext),
        ];
    }
    if ($issystem) {
        $feeds = feed_config::get_feeds();
        $states = $feeds ? $DB->get_records('local_strathpenalty_feed', null, 'name ASC') : [];
        foreach ($states as $state) {
            if (!array_key_exists($state->name, $feeds)) {
                continue;
            }
            if ($state->lasterror !== null && $state->lasterror !== '') {
                echo $OUTPUT->notification(get_string('calendar_feedfailing', 'local_strathpenalty', (object) [
                    'feed' => $state->name,
                    'error' => $state->lasterror,
                ]), notification::NOTIFY_ERROR);
            }
            $feeddates = array_filter(explode(',', (string) $state->lastchanged), [calendar_manager::class, 'is_valid_date']);
            if ($feeddates) {
                $feeddates = array_values($feeddates);
                $sections[] = [
                    'feedname' => $state->name,
                    'dates' => $feeddates,
                    'assignments' => calendar_manager::affected_assignments($feeddates, null),
                ];
            }
        }
    }
    if ($sections) {
        echo $OUTPUT->render(new affected_assignments($sections));
    }

    $intro = $issystem ? 'calendar_intro_system' : 'calendar_intro_context';
    echo html_writer::tag('p', get_string($intro, 'local_strathpenalty'));
    if ($issystem && has_capability('moodle/site:config', $context)) {
        $settingsurl = new moodle_url('/admin/settings.php', ['section' => 'local_strathpenalty_settings']);
        echo html_writer::tag('p', html_writer::link($settingsurl, get_string('calendar_settingslink', 'local_strathpenalty')));
    }

    $canmanage = has_capability('local/strathpenalty:manageworkingdaycalendar', $context);
    echo $OUTPUT->render(new calendar_rows(calendar_manager::get_rows($rowcontext), $context, $canmanage));
}

echo $OUTPUT->footer();
