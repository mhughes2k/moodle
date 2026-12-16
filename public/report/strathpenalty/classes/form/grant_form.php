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

namespace report_strathpenalty\form;

/**
 * Confirmation form for granting exceptional circumstances from the report (T14; decision I-10).
 *
 * Custom data: contextid (int), submissionid (int), name (string, the user or group), categories (array<int, string>,
 * visible categories), noeffect (bool, D12).
 *
 * @package    report_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grant_form extends \moodleform {
    /**
     * Form definition.
     *
     * @return void
     */
    #[\Override]
    protected function definition() {
        global $OUTPUT;
        $mform = $this->_form;
        $customdata = $this->_customdata;

        $mform->addElement('hidden', 'action', 'grant');
        $mform->setType('action', PARAM_ALPHA);
        $mform->addElement('hidden', 'contextid', (int) $customdata['contextid']);
        $mform->setType('contextid', PARAM_INT);
        $mform->addElement('hidden', 'submissionid', (int) $customdata['submissionid']);
        $mform->setType('submissionid', PARAM_INT);

        $mform->addElement('html', \html_writer::tag('p', s(get_string(
            'confirm_grant',
            'report_strathpenalty',
            $customdata['name']
        ))));
        if (!empty($customdata['noeffect'])) {
            $mform->addElement('html', $OUTPUT->notification(
                get_string('noeffect', 'report_strathpenalty'),
                \core\output\notification::NOTIFY_WARNING,
                false
            ));
        }

        $options = [0 => get_string('grant_nocategory', 'report_strathpenalty')];
        foreach ($customdata['categories'] as $categoryid => $categoryname) {
            $options[(int) $categoryid] = $categoryname;
        }
        $mform->addElement('select', 'categoryid', get_string('grant_category', 'report_strathpenalty'), $options);
        $mform->setType('categoryid', PARAM_INT);
        $mform->setDefault('categoryid', 0);

        $this->add_action_buttons(true, get_string('action_grant', 'report_strathpenalty'));
    }
}
