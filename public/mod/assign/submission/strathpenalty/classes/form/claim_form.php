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
 * Student exceptional circumstances claim form (S2).
 *
 * @package    assignsubmission_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace assignsubmission_strathpenalty\form;

use local_strathpenalty\local\category\category_api;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Student exceptional circumstances claim form (S2, DESIGN 8.1).
 *
 * Custom data: 'cmid' (int), 'submissionid' (int), 'categories' (array<int, string> id => display name).
 *
 * @package    assignsubmission_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class claim_form extends \moodleform {
    /** @var string Prefix of the unique form id attribute. */
    public const FORM_ID_PREFIX = 'strathpenaltyclaim_';

    /**
     * Build a claim form for a submission, posting to the assignment view page.
     *
     * @param \assign $assign The assignment.
     * @param int $submissionid The assign_submission id.
     * @return self
     */
    public static function create_for(\assign $assign, int $submissionid): self {
        $categories = [];
        foreach (category_api::get_all(true) as $category) {
            $categories[$category->id] = $category->get_display_name();
        }
        return new self(
            new \moodle_url('/mod/assign/view.php'),
            [
                'cmid' => (int) $assign->get_course_module()->id,
                'submissionid' => $submissionid,
                'categories' => $categories,
            ],
            'post',
            '',
            ['id' => self::FORM_ID_PREFIX . $submissionid],
        );
    }

    /**
     * Form definition.
     *
     * @return void
     */
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $customdata = $this->_customdata;

        $mform->addElement('hidden', 'id', $customdata['cmid']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'action', 'viewpluginpage');
        $mform->setType('action', PARAM_ALPHA);
        $mform->addElement('hidden', 'pluginsubtype', 'assignsubmission');
        $mform->setType('pluginsubtype', PARAM_ALPHA);
        $mform->addElement('hidden', 'plugin', 'strathpenalty');
        $mform->setType('plugin', PARAM_PLUGIN);
        $mform->addElement('hidden', 'pluginaction', 'claim');
        $mform->setType('pluginaction', PARAM_ALPHANUMEXT);
        $mform->addElement('hidden', 'sid', $customdata['submissionid']);
        $mform->setType('sid', PARAM_INT);

        $mform->addElement(
            'select',
            'categoryid',
            get_string('claim_category', 'assignsubmission_strathpenalty'),
            $customdata['categories'],
        );
        $mform->setType('categoryid', PARAM_INT);
        $mform->addRule('categoryid', null, 'required', null, 'client');

        $mform->addElement('submit', 'submitbutton', get_string('claim_submit', 'assignsubmission_strathpenalty'));
    }
}
