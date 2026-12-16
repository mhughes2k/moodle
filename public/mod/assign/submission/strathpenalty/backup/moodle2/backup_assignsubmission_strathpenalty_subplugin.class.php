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
 * Backup of late submission data attached to assignment submissions.
 *
 * @package    assignsubmission_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Backs up exceptional circumstances records and penalty snapshots with each submission (DESIGN 10).
 *
 * The submission element only exists when user information is included, so a backup without user data has none.
 *
 * @package    assignsubmission_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_assignsubmission_strathpenalty_subplugin extends backup_subplugin {
    /**
     * Structure attached to each submission element.
     *
     * @return backup_subplugin_element
     */
    protected function define_submission_subplugin_structure() {
        $subplugin = $this->get_subplugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());

        $excircs = new backup_nested_element('excircs', ['id'], [
            'submissionid', 'userid', 'groupid', 'duedate', 'categoryid', 'categoryname', 'source', 'claimedby', 'grantedby',
            'timegranted', 'revokedby', 'timerevoked', 'timepurged', 'timecreated', 'timemodified', 'usermodified',
        ]);
        $snapshot = new backup_nested_element('snapshot', ['id'], [
            'submissionid', 'userid', 'attemptnumber', 'duedate', 'accurate', 'submissiontime', 'bandpercentage', 'excircsid',
            'gradebefore', 'priorpenalty', 'grademax', 'gradepass', 'deductedmark', 'effectivepercent', 'timecalculated',
        ]);

        // Order matters: exceptional circumstances first, so snapshots can map their excircsid on restore.
        $subplugin->add_child($wrapper);
        $wrapper->add_child($excircs);
        $wrapper->add_child($snapshot);

        $excircs->set_source_sql(
            'SELECT e.*, c.name AS categoryname
               FROM {local_strathpenalty_excircs} e
          LEFT JOIN {local_strathpenalty_category} c ON c.id = e.categoryid
              WHERE e.submissionid = ?',
            [backup::VAR_PARENTID],
        );
        $snapshot->set_source_table('local_strathpenalty_snapshot', ['submissionid' => backup::VAR_PARENTID]);

        foreach (['userid', 'claimedby', 'grantedby', 'revokedby', 'usermodified'] as $field) {
            $excircs->annotate_ids('user', $field);
        }
        $excircs->annotate_ids('group', 'groupid');
        $snapshot->annotate_ids('user', 'userid');

        return $subplugin;
    }
}
