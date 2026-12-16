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
 * English language strings for local_strathpenalty.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['affected_count'] = '{$a} student(s)';
$string['affected_feedheading'] = 'Changes from the calendar feed \'{$a}\' at its last update';
$string['affected_heading'] = 'Assignments that may need their penalties recalculated';
$string['affected_intro'] = 'These assignments have graded late submissions whose penalty could change because of the dates you changed ({$a}). Penalties are not recalculated automatically.';
$string['affected_none'] = 'No graded late submissions are affected by this change.';
$string['affected_recalculate'] = 'Recalculate penalties';
$string['alert_feed_body'] = 'The working-day calendar feed \'{$a->feed}\' could not be updated: {$a->error}

The closure days it provided before are still used. You will not be alerted again until the feed has updated successfully and then fails again. Check the feed on the working-day calendar page: {$a->url}';
$string['alert_feed_subject'] = 'Working-day calendar feed \'{$a->feed}\' failed to update';
$string['alert_stale_body'] = 'The site-wide working-day calendar has no closure days in the next {$a->days} days. Late penalties count working days, so closure days that are missing will make penalties too high. Add the coming closure days on the working-day calendar page: {$a->url}';
$string['alert_stale_subject'] = 'The working-day calendar has no upcoming closure days';
$string['calculationfailed_body'] = 'The grade for {$a->student} in {$a->assignment} was released without its late penalty because the penalty could not be calculated.

Check the Late submissions report for this assignment: {$a->url}

Please contact support. Once the problem is fixed, regrade the submission or use Recalculate penalties so the late penalty is applied.

Failed calculations for this assignment in the current 24-hour period: {$a->count}. You will not be sent another message about this assignment until the period ends.';
$string['calculationfailed_subject'] = 'Late penalty not applied in {$a->assignment}';
$string['calendar_add'] = 'Add a date';
$string['calendar_addexception'] = 'Add working-day exception';
$string['calendar_addexceptionconfirm'] = 'Add a working-day exception for {$a}? The closure on this date will no longer count as a closure day here.';
$string['calendar_context'] = 'Applies to';
$string['calendar_date'] = 'Date';
$string['calendar_deleteconfirm'] = 'Are you sure you want to delete the date {$a}?';
$string['calendar_deleted'] = 'The date was deleted.';
$string['calendar_edit'] = 'Edit date';
$string['calendar_error_duplicate'] = 'This date is already in the calendar here with the same type.';
$string['calendar_error_feedreadonly'] = 'Dates from a calendar feed cannot be changed or deleted. Add a working-day exception instead.';
$string['calendar_error_notfeed'] = 'Working-day exceptions can only be added this way for dates from a calendar feed.';
$string['calendar_error_wrongcontext'] = 'This date belongs to another part of the site and cannot be changed here.';
$string['calendar_feedfailing'] = 'The calendar feed \'{$a->feed}\' failed at its last update: {$a->error}. Its previous dates are still used.';
$string['calendar_heading'] = 'Working-day calendar';
$string['calendar_heading_context'] = 'Working-day calendar: {$a}';
$string['calendar_intro_context'] = 'Closure days added here apply to this category or course and everything in it. A working-day exception cancels a closure day from the site-wide calendar or a parent category for this category or course. Weekends are never working days.';
$string['calendar_intro_system'] = 'Closure days are not counted as working days when late penalties are calculated. Site-wide dates come from this page, the bulk closure days setting and the calendar feeds. A working-day exception cancels a closure day. Weekends are never working days.';
$string['calendar_kind'] = 'Type';
$string['calendar_kind_closure'] = 'Closure day';
$string['calendar_kind_exception'] = 'Working-day exception';
$string['calendar_kind_help'] = 'A closure day is not counted as a working day. A working-day exception cancels any closure day on the same date for the place where it is added (it never makes a weekend a working day).';
$string['calendar_label'] = 'Label';
$string['calendar_lastchanged'] = 'Last changed';
$string['calendar_nav'] = 'Working-day calendar';
$string['calendar_none'] = 'There are no dates in the working-day calendar here.';
$string['calendar_saved'] = 'The working-day calendar was updated.';
$string['calendar_settingslink'] = 'Edit the bulk closure days and calendar feeds';
$string['calendar_sitewide'] = 'Site-wide';
$string['calendar_source'] = 'Source';
$string['calendar_source_bulk'] = 'Bulk closure days';
$string['calendar_source_feed'] = 'Calendar feed: {$a}';
$string['calendar_source_manual'] = 'Added on this page';
$string['calendar_stale'] = 'The site-wide working-day calendar has no closure days in the next {$a} days. Add the coming closure days so that late penalties are not too high.';
$string['categories_add'] = 'Add category';
$string['categories_deleteconfirm'] = 'Are you sure you want to delete the category \'{$a}\'?';
$string['categories_deleted'] = 'The category was deleted.';
$string['categories_edit'] = 'Edit category';
$string['categories_error_duplicate'] = 'A category with this name already exists.';
$string['categories_error_inuse'] = 'This category is used by exceptional circumstances records, so it cannot be deleted. Hide it instead.';
$string['categories_error_notfound'] = 'The category could not be found.';
$string['categories_heading'] = 'Exceptional circumstances categories';
$string['categories_hidden'] = 'Hidden';
$string['categories_intro'] = 'Categories describe the reason for exceptional circumstances. Hidden categories are not offered for new claims or grants but still show on existing records. A category that is in use can be hidden but not deleted.';
$string['categories_inuse'] = 'In use';
$string['categories_name'] = 'Name';
$string['categories_none'] = 'There are no categories yet.';
$string['categories_novisible'] = 'There are no visible categories, so students cannot claim exceptional circumstances.';
$string['categories_saved'] = 'The category was saved.';
$string['categories_status'] = 'Status';
$string['categories_visible'] = 'Visible';
$string['check_coverage_ok'] = 'The site-wide working-day calendar has upcoming closure days.';
$string['check_coverage_stale'] = 'The site-wide working-day calendar has no closure days in the next {$a} days.';
$string['check_feeds_error'] = '{$a} working-day calendar feed(s) failed at their last update.';
$string['check_feeds_failing_item'] = '{$a->feed}: {$a->error}';
$string['check_feeds_none'] = 'No working-day calendar feeds are configured.';
$string['check_feeds_ok'] = 'All {$a} working-day calendar feed(s) updated successfully at their last attempt.';
$string['checkcalendar_coverage'] = 'Working-day calendar coverage';
$string['checkcalendar_feeds'] = 'Working-day calendar feeds';
$string['checknotimplemented'] = 'This check is not available yet.';
$string['event_calendar_feed_sync_failed'] = 'Working-day calendar feed failed to update';
$string['event_exceptional_circumstance_claimed'] = 'Exceptional circumstances claimed';
$string['event_exceptional_circumstance_granted'] = 'Exceptional circumstances granted';
$string['event_exceptional_circumstance_revoked'] = 'Exceptional circumstances revoked';
$string['event_exceptional_circumstances_purged'] = 'Exceptional circumstances records minimised';
$string['excircs_error_alreadyrecorded'] = 'Exceptional circumstances are already recorded for this submission.';
$string['excircs_error_invalidcategory'] = 'Choose a category from the list.';
$string['excircs_error_nocategories'] = 'Exceptional circumstances cannot be claimed at the moment.';
$string['excircs_error_noduedate'] = 'This submission has no due date.';
$string['excircs_error_nopermission'] = 'You do not have permission to do this.';
$string['excircs_error_notactive'] = 'These exceptional circumstances are not active.';
$string['excircs_error_notenabled'] = 'Late penalties are not in use for this assignment.';
$string['excircs_error_notlate'] = 'This submission was not late.';
$string['excircs_error_notlatest'] = 'Exceptional circumstances can only be recorded for the latest attempt.';
$string['excircs_error_notsubmitted'] = 'This submission has not been submitted.';
$string['excircs_error_notsubmitter'] = 'Only the student who submitted, or a member of the submitting group, can claim exceptional circumstances.';
$string['excircs_error_windowclosed'] = 'The four-hour exceptional circumstances window has closed.';
$string['excircs_error_wrongassignment'] = 'This record does not belong to this assignment.';
$string['feed_error_fetch'] = 'The feed could not be downloaded: {$a}';
$string['feed_error_http'] = 'The feed server returned HTTP status {$a}.';
$string['feed_error_noevents'] = 'The feed has no events.';
$string['feed_error_notical'] = 'The feed is not an iCalendar file.';
$string['form_error_cutoff'] = 'The cut-off date must be on or after {$a}, when late work stops receiving a mark (7 working days after the due date).';
$string['form_error_passmark'] = 'A pass mark above 0 is required when Grade penalty is set to Yes.';
$string['form_offlinewarning'] = 'This assignment does not accept online submissions, so late penalties cannot be calculated automatically. Markers will need to apply any late penalty by hand.';
$string['form_settingsnote'] = 'Late penalties follow the University <a href="{$a->policyurl}">late submission policy</a>. Grade penalty controls whether this policy applies to this assignment.';
$string['form_settingsnote_nourl'] = 'Late penalties follow the University late submission policy. Grade penalty controls whether this policy applies to this assignment.';
$string['latesrestorenotice'] = 'Late penalties are off for this assignment because it was copied from a course set up before the University late submission policy changed. Check the Grade penalty setting and save the settings to confirm. This notice then disappears.';
$string['messageprovider:calculationfailed'] = 'Late penalty calculation failed';
$string['messageprovider:calendaralert'] = 'Working-day calendar problems';
$string['notaccurate'] = 'Not accurate';
$string['notaccurate_detail'] = 'There are inconsistent due dates within this group, so this penalty is calculated based on the latest one ({$a}).';
$string['pluginname'] = 'Late submission policy';
$string['privacy:export:notknown'] = 'Not known';
$string['privacy:export:source_claim'] = 'Claimed by a student';
$string['privacy:export:source_grant'] = 'Granted by staff';
$string['privacy:export:state_active'] = 'Active';
$string['privacy:export:state_lapsed'] = 'No longer applies because the due date changed';
$string['privacy:export:state_revoked'] = 'Revoked';
$string['privacy:metadata:core_message'] = 'The plugin sends messages to teachers when a late penalty calculation fails, and to administrators about working-day calendar problems.';
$string['privacy:metadata:local_strathpenalty_calendar'] = 'Working-day calendar dates, including who last changed them.';
$string['privacy:metadata:local_strathpenalty_calendar:timemodified'] = 'When the date was last changed.';
$string['privacy:metadata:local_strathpenalty_calendar:usermodified'] = 'The user who last changed the date.';
$string['privacy:metadata:local_strathpenalty_category'] = 'Exceptional circumstances categories, including who last changed them.';
$string['privacy:metadata:local_strathpenalty_category:timemodified'] = 'When the category was last changed.';
$string['privacy:metadata:local_strathpenalty_category:usermodified'] = 'The user who last changed the category.';
$string['privacy:metadata:local_strathpenalty_excircs'] = 'Exceptional circumstances records for late submissions: the student or group, assignment, due date, category, whether claimed or granted, whether revoked, who claimed, granted or revoked them, and when.';
$string['privacy:metadata:local_strathpenalty_excircs:assignid'] = 'The assignment.';
$string['privacy:metadata:local_strathpenalty_excircs:categoryid'] = 'The category chosen.';
$string['privacy:metadata:local_strathpenalty_excircs:claimedby'] = 'The student who claimed.';
$string['privacy:metadata:local_strathpenalty_excircs:duedate'] = 'The due date the record applies to.';
$string['privacy:metadata:local_strathpenalty_excircs:grantedby'] = 'The member of staff who granted.';
$string['privacy:metadata:local_strathpenalty_excircs:groupid'] = 'The group, for group submissions.';
$string['privacy:metadata:local_strathpenalty_excircs:revokedby'] = 'The member of staff who revoked.';
$string['privacy:metadata:local_strathpenalty_excircs:source'] = 'Whether the record was claimed by a student or granted by staff.';
$string['privacy:metadata:local_strathpenalty_excircs:submissionid'] = 'The submission.';
$string['privacy:metadata:local_strathpenalty_excircs:timecreated'] = 'When the record was created.';
$string['privacy:metadata:local_strathpenalty_excircs:timegranted'] = 'When the record was granted.';
$string['privacy:metadata:local_strathpenalty_excircs:timemodified'] = 'When the record was last changed.';
$string['privacy:metadata:local_strathpenalty_excircs:timepurged'] = 'When the record was minimised.';
$string['privacy:metadata:local_strathpenalty_excircs:timerevoked'] = 'When the record was revoked.';
$string['privacy:metadata:local_strathpenalty_excircs:userid'] = 'The student, for individual submissions.';
$string['privacy:metadata:local_strathpenalty_excircs:usermodified'] = 'The user who last changed the record.';
$string['privacy:metadata:local_strathpenalty_snapshot'] = 'Breakdown records of how a late penalty was calculated: the student, assignment, attempt, due date used, submission time, late penalty band and marks.';
$string['privacy:metadata:local_strathpenalty_snapshot:accurate'] = 'Whether the due date used was the same for every member of the group.';
$string['privacy:metadata:local_strathpenalty_snapshot:assignid'] = 'The assignment.';
$string['privacy:metadata:local_strathpenalty_snapshot:attemptnumber'] = 'The attempt.';
$string['privacy:metadata:local_strathpenalty_snapshot:bandpercentage'] = 'The late penalty band.';
$string['privacy:metadata:local_strathpenalty_snapshot:deductedmark'] = 'The marks deducted.';
$string['privacy:metadata:local_strathpenalty_snapshot:duedate'] = 'The due date used.';
$string['privacy:metadata:local_strathpenalty_snapshot:effectivepercent'] = 'The effective penalty.';
$string['privacy:metadata:local_strathpenalty_snapshot:excircsid'] = 'The exceptional circumstances record used.';
$string['privacy:metadata:local_strathpenalty_snapshot:gradebefore'] = 'The mark before penalty.';
$string['privacy:metadata:local_strathpenalty_snapshot:grademax'] = 'The maximum grade.';
$string['privacy:metadata:local_strathpenalty_snapshot:gradepass'] = 'The pass mark.';
$string['privacy:metadata:local_strathpenalty_snapshot:priorpenalty'] = 'Any penalty applied before the late penalty.';
$string['privacy:metadata:local_strathpenalty_snapshot:submissionid'] = 'The submission.';
$string['privacy:metadata:local_strathpenalty_snapshot:submissiontime'] = 'The submission time used.';
$string['privacy:metadata:local_strathpenalty_snapshot:timecalculated'] = 'When the penalty was calculated.';
$string['privacy:metadata:local_strathpenalty_snapshot:userid'] = 'The student.';
$string['privacy:path:changes'] = 'Late submission policy settings you changed';
$string['privacy:path:excircs'] = 'Exceptional circumstances';
$string['privacy:path:snapshots'] = 'Late penalty breakdowns';
$string['privacy:staff'] = 'staff';
$string['settings_bulkclosures'] = 'Bulk closure days';
$string['settings_bulkclosures_desc'] = 'Site-wide closure days, one per line: a date as YYYY-MM-DD, optionally followed by a space and a label, for example "2027-03-26 Good Friday". These dates are also shown, and can be edited, on the working-day calendar page.';
$string['settings_bulkclosures_error'] = 'These lines are not a valid date as YYYY-MM-DD with an optional label: {$a}. Nothing was changed.';
$string['settings_feeds'] = 'Calendar feeds';
$string['settings_feeds_desc'] = 'iCalendar feeds of site-wide closure days, one per line: a name (lowercase letters, digits and underscores, up to 40 characters), a space, then the feed URL. Feeds are updated daily. If a feed fails, its previous dates are kept and site administrators are alerted. Removing a feed deletes its dates at the next update.';
$string['settings_feeds_error_duplicate'] = 'Each feed name may be used only once: {$a}';
$string['settings_feeds_error_lines'] = 'These lines are not a feed name followed by an http or https URL: {$a}';
$string['settings_heading'] = 'Late penalty settings';
$string['settings_policyurl'] = 'Late submissions policy URL';
$string['settings_policyurl_desc'] = 'Link to the University\'s late submissions policy, shown to students and staff with late penalty information. Leave empty to show the information without a link.';
$string['staff_unknown'] = 'staff';
$string['status_band'] = '{$a}% penalty';
$string['status_disabled'] = 'Late submissions disabled';
$string['status_disabled_help'] = 'No late penalty applies because your due date has been changed to have no due date.';
$string['status_nomark'] = 'No mark';
$string['status_nopenalty'] = 'No penalty';
$string['status_notsubmitted'] = 'Penalties apply for late submissions to this assignment.';
$string['stepchange_error_manifestinvalid'] = 'The file {$a} is not a step change manifest.';
$string['stepchange_error_manifestunreadable'] = 'The step change manifest {$a} cannot be read.';
$string['stepchange_error_manifestunwritable'] = 'The step change manifest {$a} cannot be written.';
$string['strathpenalty:claimexceptionalcircumstances'] = 'Claim exceptional circumstances for a late submission';
$string['strathpenalty:manageexceptionalcircumstances'] = 'Grant, revoke and view exceptional circumstances';
$string['strathpenalty:manageworkingdaycalendar'] = 'Manage the working-day calendar';
$string['strathpenalty:viewalllatesubmissionreports'] = 'View a student\'s late submissions across all courses';
$string['strathpenalty:viewlatesubmissionreport'] = 'View the late submission report';
$string['task_synccalendarfeeds'] = 'Update working-day calendar feeds';
