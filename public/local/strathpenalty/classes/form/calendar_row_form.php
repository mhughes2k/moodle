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

namespace local_strathpenalty\form;

use local_strathpenalty\local\calendar\calendar_manager;
use local_strathpenalty\local\scheme\scheme;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Add or edit a working-day calendar row (DESIGN 8.6).
 *
 * Custom data: contextid (int, the page context), row (?\stdClass, the row being edited, null when adding).
 * The date is chosen in the site time zone and returned by get_calendar_date() as 'Y-m-d'.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calendar_row_form extends \moodleform {
    /**
     * Form definition.
     *
     * @return void
     */
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $row = $this->_customdata['row'] ?? null;

        $mform->addElement('hidden', 'contextid', (int) $this->_customdata['contextid']);
        $mform->setType('contextid', PARAM_INT);
        $mform->addElement('hidden', 'id', $row ? (int) $row->id : 0);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'action', $row ? 'edit' : 'add');
        $mform->setType('action', PARAM_ALPHA);

        $mform->addElement(
            'date_selector',
            'calendardate',
            get_string('calendar_date', 'local_strathpenalty'),
            ['timezone' => \core_date::get_server_timezone()],
        );

        $kinds = [
            calendar_manager::KIND_CLOSURE => get_string('calendar_kind_closure', 'local_strathpenalty'),
            calendar_manager::KIND_EXCEPTION => get_string('calendar_kind_exception', 'local_strathpenalty'),
        ];
        if ($row) {
            $mform->addElement('static', 'kindname', get_string('calendar_kind', 'local_strathpenalty'), $kinds[$row->kind] ?? '');
        } else {
            $mform->addElement('select', 'kind', get_string('calendar_kind', 'local_strathpenalty'), $kinds);
            $mform->setDefault('kind', calendar_manager::KIND_CLOSURE);
            $mform->addHelpButton('kind', 'calendar_kind', 'local_strathpenalty');
        }

        $mform->addElement('text', 'label', get_string('calendar_label', 'local_strathpenalty'), ['size' => 60]);
        $mform->setType('label', PARAM_TEXT);
        $mform->addRule('label', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        if ($row) {
            $mform->setDefault('calendardate', self::date_to_timestamp($row->calendardate));
            $mform->setDefault('label', $row->label ?? '');
        }

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * Validation: no duplicate row in the same context with the same date, kind and source.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Errors by element name.
     */
    #[\Override]
    public function validation($data, $files) {
        global $DB;
        $errors = parent::validation($data, $files);
        $row = $this->_customdata['row'] ?? null;
        $date = scheme::local_date((int) $data['calendardate']);
        if ($row) {
            $contextid = $row->contextid === null ? null : (int) $row->contextid;
            $kind = $row->kind;
            $source = $row->source;
            $excludeid = (int) $row->id;
        } else {
            $pagecontext = \context::instance_by_id((int) $this->_customdata['contextid']);
            $contextid = $pagecontext->contextlevel == CONTEXT_SYSTEM ? null : (int) $pagecontext->id;
            $kind = $data['kind'] ?? '';
            $source = calendar_manager::SOURCE_MANUAL;
            $excludeid = 0;
        }
        if (\core_text::strlen((string) ($data['label'] ?? '')) > 255) {
            $errors['label'] = get_string('maximumchars', '', 255);
        }
        $params = ['calendardate' => $date, 'kind' => $kind, 'source' => $source, 'excludeid' => $excludeid];
        $contextsql = 'contextid IS NULL';
        if ($contextid !== null) {
            $contextsql = 'contextid = :contextid';
            $params['contextid'] = $contextid;
        }
        $duplicate = $DB->record_exists_select(
            'local_strathpenalty_calendar',
            "{$contextsql} AND calendardate = :calendardate AND kind = :kind AND source = :source AND id <> :excludeid",
            $params,
        );
        if ($duplicate) {
            $errors['calendardate'] = get_string('calendar_error_duplicate', 'local_strathpenalty');
        }
        return $errors;
    }

    /**
     * The chosen date as 'Y-m-d' in the site time zone, or null when the form was not submitted.
     *
     * @return string|null
     */
    public function get_calendar_date(): ?string {
        $data = $this->get_data();
        return $data ? scheme::local_date((int) $data->calendardate) : null;
    }

    /**
     * Midnight of a local date in the site time zone.
     *
     * @param string $date 'Y-m-d'.
     * @return int
     */
    public static function date_to_timestamp(string $date): int {
        return (new \DateTimeImmutable($date, \core_date::get_server_timezone_object()))->getTimestamp();
    }
}
