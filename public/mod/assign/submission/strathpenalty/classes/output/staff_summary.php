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
 * Staff late submission line (T1/T4).
 *
 * @package    assignsubmission_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace assignsubmission_strathpenalty\output;

use local_strathpenalty\local\category\category_api;
use local_strathpenalty\local\excircs\excircs_api;
use local_strathpenalty\local\excircs\excircs_record;
use local_strathpenalty\local\penalty\prospective_status;
use local_strathpenalty\local\penalty\status_text;

/**
 * Staff late submission line (T1/T4, DESIGN 8.1): status, not-accurate badge and the exceptional circumstances line.
 *
 * @package    assignsubmission_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class staff_summary implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param \assign $assign The assignment.
     * @param \stdClass $submission The assign_submission row.
     * @param prospective_status $status The live status of the submission.
     */
    public function __construct(
        /** @var \assign The assignment. */
        private readonly \assign $assign,
        /** @var \stdClass The assign_submission row. */
        private readonly \stdClass $submission,
        /** @var prospective_status The live status of the submission. */
        private readonly prospective_status $status,
    ) {
    }

    /**
     * Data for the assignsubmission_strathpenalty/staff_summary template.
     *
     * @param \renderer_base $output The renderer.
     * @return array
     */
    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $status = $this->status;
        $excircstext = '';
        if ($status->duedate->duedate > 0) {
            $excircstext = self::excircs_text(excircs_api::get_active_for_submission($this->assign, $this->submission));
        }
        return [
            'statustext' => status_text::for_status($status),
            'notaccurate' => !$status->duedate->accurate,
            'notaccuratedetail' => get_string(
                'notaccurate_detail',
                'local_strathpenalty',
                userdate($status->duedate->duedate, get_string('strftimedatetime', 'langconfig')),
            ),
            'hasexcircs' => $excircstext !== '',
            'excircstext' => $excircstext,
        ];
    }

    /**
     * The exceptional circumstances line (HTML-safe: names are formatted or escaped).
     *
     * @param excircs_record|null $active The active record, or null.
     * @return string
     */
    private static function excircs_text(?excircs_record $active): string {
        if ($active === null) {
            return get_string('staff_excircs_none', 'assignsubmission_strathpenalty');
        }
        $category = $active->categoryid !== null ? category_api::get($active->categoryid) : null;
        $categoryname = $category !== null ? $category->get_display_name() : '';

        if ($active->source === excircs_record::SOURCE_CLAIM) {
            return get_string('staff_excircs_claimed', 'assignsubmission_strathpenalty', $categoryname);
        }

        $granter = get_string('staff_unknown', 'local_strathpenalty');
        if ($active->grantedby > 0) {
            $user = \core_user::get_user($active->grantedby);
            if ($user) {
                $granter = s(fullname($user));
            }
        }
        if ($category !== null) {
            return get_string('staff_excircs_granted', 'assignsubmission_strathpenalty', [
                'category' => $categoryname,
                'granter' => $granter,
            ]);
        }
        return get_string('staff_excircs_granted_nocategory', 'assignsubmission_strathpenalty', $granter);
    }
}
