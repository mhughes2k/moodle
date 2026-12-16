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
 * Student late submission summary (S1/S4).
 *
 * @package    assignsubmission_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace assignsubmission_strathpenalty\output;

use assignsubmission_strathpenalty\form\claim_form;
use local_strathpenalty\local\penalty\prospective_status;
use local_strathpenalty\local\penalty\status_text;
use local_strathpenalty\local\scheme\scheme;

/**
 * Student late submission summary (S1/S4, DESIGN 8.1): status, band strip, details link and the claim form.
 *
 * @package    assignsubmission_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class summary implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param \assign $assign The assignment.
     * @param \stdClass $submission The assign_submission row.
     * @param prospective_status $status The live status of the submission.
     * @param claim_form|null $claimform The claim form when the viewer may claim now, else null.
     * @param int $claimdeadline End of the four-hour window (shown with the claim form).
     */
    public function __construct(
        /** @var \assign The assignment. */
        private readonly \assign $assign,
        /** @var \stdClass The assign_submission row. */
        private readonly \stdClass $submission,
        /** @var prospective_status The live status of the submission. */
        private readonly prospective_status $status,
        /** @var claim_form|null The claim form, or null. */
        private readonly ?claim_form $claimform = null,
        /** @var int End of the four-hour window. */
        private readonly int $claimdeadline = 0,
    ) {
    }

    /**
     * Data for the assignsubmission_strathpenalty/summary template.
     *
     * @param \renderer_base $output The renderer.
     * @return array
     */
    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $status = $this->status;
        $disabled = $status->state === prospective_status::STATE_DISABLED;
        $schedule = $status->schedule;
        $showstrip = !$disabled && $schedule !== null;
        $datetimeformat = get_string('strftimedatetime', 'langconfig');

        $data = [
            'statustext' => status_text::for_status($status),
            'helpicon' => $disabled ? $output->help_icon('status_disabled', 'local_strathpenalty') : '',
            'notaccurate' => !$status->duedate->accurate,
            'notaccuratedetail' => get_string(
                'notaccurate_detail',
                'local_strathpenalty',
                userdate($status->duedate->duedate, $datetimeformat),
            ),
            'showstrip' => $showstrip,
            'segments' => [],
            'stripsummary' => '',
            'showdetailslink' => !$disabled,
            'detailsurl' => (new \moodle_url('/mod/assign/view.php', [
                'id' => $this->assign->get_course_module()->id,
                'action' => 'viewpluginassignsubmission',
                'plugin' => 'strathpenalty',
                'sid' => $this->submission->id,
            ]))->out(false),
            'hasclaimform' => $this->claimform !== null,
            'claimform' => '',
            'claimdeadline' => '',
        ];

        if ($showstrip) {
            $data['segments'] = self::segments($status);
            $data['stripsummary'] = get_string('strip_summary', 'assignsubmission_strathpenalty', [
                'due' => userdate($schedule->duedate, $datetimeformat),
                'nomark' => userdate($schedule->nomarkafter, $datetimeformat),
            ]);
        }

        if ($this->claimform !== null) {
            $data['claimform'] = $this->claimform->render();
            $data['claimdeadline'] = get_string(
                'claim_deadline',
                'assignsubmission_strathpenalty',
                userdate($this->claimdeadline, $datetimeformat),
            );
        }
        return $data;
    }

    /**
     * The nine band strip segments: 0 = on time, 1..7 = 10%..40%, 8 = no mark.
     *
     * @param prospective_status $status The live status.
     * @return array[]
     */
    private static function segments(prospective_status $status): array {
        $current = null;
        if ($status->state === prospective_status::STATE_SUBMITTED) {
            $current = $status->bandindex === null ? 0 : $status->bandindex + 1;
        }
        $labels = [get_string('strip_ontime', 'assignsubmission_strathpenalty')];
        foreach (scheme::BANDS as $band) {
            $labels[] = get_string('strip_band', 'assignsubmission_strathpenalty', $band);
        }
        $labels[] = get_string('status_nomark', 'local_strathpenalty');

        $segments = [];
        foreach ($labels as $index => $label) {
            $segments[] = [
                'index' => $index,
                'label' => $label,
                'current' => $index === $current,
                'ontime' => $index === 0,
                'nomark' => $index === count($labels) - 1,
            ];
        }
        return $segments;
    }
}
