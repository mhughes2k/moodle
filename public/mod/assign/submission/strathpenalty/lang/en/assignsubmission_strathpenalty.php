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
 * English language strings for assignsubmission_strathpenalty.
 *
 * @package    assignsubmission_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['claim_category'] = 'Category';
$string['claim_deadline'] = 'You have until {$a} to claim exceptional circumstances for your late submission.';
$string['claim_failed'] = 'Your claim could not be recorded: {$a}';
$string['claim_saved'] = 'Your exceptional circumstances have been recorded.';
$string['claim_submit'] = 'Claim';
$string['detail_band'] = 'You submitted your work between {$a->from} and {$a->to}.';
$string['detail_excircs_category'] = 'Category: {$a}';
$string['detail_excircs_claimed'] = 'You have recorded exceptional circumstances, so you can submit up to four hours late without penalty.';
$string['detail_excircs_granted'] = 'Exceptional circumstances have been recorded for this submission, so it can be up to four hours late without penalty.';
$string['detail_excircs_none'] = 'You submitted within the four-hour exceptional circumstances window, but no exceptional circumstances have been recorded.';
$string['detail_floor'] = 'If your work is of a pass standard, a late penalty will not take your mark below the pass mark. Work at or below the pass mark is not penalised. Work submitted more than 7 working days late receives no mark.';
$string['detail_heading'] = 'Late submissions';
$string['detail_intro'] = 'Late submissions are penalised according to the University <a href="{$a->policyurl}">late submission policy</a>. The penalty depends on how many working days late the work is.';
$string['detail_intro_nourl'] = 'Late submissions are penalised according to the University late submission policy. The penalty depends on how many working days late the work is.';
$string['detail_nomark'] = 'You submitted your work too late to receive a mark.';
$string['detail_nopenalty'] = 'You will receive no penalty for late submission.';
$string['detailslink'] = 'Details and schedule';
$string['pluginname'] = 'Late submission';
$string['privacy:metadata'] = 'The Late submission plugin stores no personal data. Late submission data is held by the Late submission policy plugin (local_strathpenalty).';
$string['staff_excircs_claimed'] = 'Exceptional circumstances: {$a} (claimed)';
$string['staff_excircs_granted'] = 'Exceptional circumstances: {$a->category} (granted by {$a->granter})';
$string['staff_excircs_granted_nocategory'] = 'Exceptional circumstances: granted by {$a}';
$string['staff_excircs_none'] = 'Exceptional circumstances: none recorded';
$string['strip_band'] = '{$a}%';
$string['strip_label'] = 'Late penalty bands';
$string['strip_ontime'] = 'On time';
$string['strip_summary'] = 'Due {$a->due} · no mark after {$a->nomark} (working days only)';
$string['timeline_after'] = 'After {$a->date} — {$a->label}';
$string['timeline_closure'] = '{$a->date} — closure day ({$a->label}), not counted';
$string['timeline_closure_nolabel'] = '{$a} — closure day, not counted';
$string['timeline_due'] = 'Due {$a} — no penalty';
$string['timeline_weekend'] = '{$a} — not a working day, not counted';
$string['timeline_yousubmitted'] = '← you submitted {$a}';
