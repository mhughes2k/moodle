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
 * Late submission details and schedule (S3).
 *
 * @package    assignsubmission_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace assignsubmission_strathpenalty\output;

use assignsubmission_strathpenalty\form\claim_form;
use local_strathpenalty\local\calendar\non_working_date;
use local_strathpenalty\local\category\category_api;
use local_strathpenalty\local\excircs\excircs_record;
use local_strathpenalty\local\penalty\prospective_status;
use local_strathpenalty\local\penalty\status_text;
use local_strathpenalty\local\scheme\schedule;
use local_strathpenalty\local\scheme\scheme;

/**
 * Late submission details and schedule (S3, DESIGN 8.1).
 *
 * @package    assignsubmission_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class detail implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param prospective_status $status The live status of the submission.
     * @param claim_form|null $claimform The claim form when the viewer may claim now, else null.
     * @param int $claimdeadline End of the four-hour window (shown with the claim form).
     */
    public function __construct(
        /** @var prospective_status The live status of the submission. */
        private readonly prospective_status $status,
        /** @var claim_form|null The claim form, or null. */
        private readonly ?claim_form $claimform = null,
        /** @var int End of the four-hour window. */
        private readonly int $claimdeadline = 0,
    ) {
    }

    /**
     * Data for the assignsubmission_strathpenalty/detail template.
     *
     * @param \renderer_base $output The renderer.
     * @return array
     */
    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $status = $this->status;
        $disabled = $status->state === prospective_status::STATE_DISABLED;
        $submitted = $status->state === prospective_status::STATE_SUBMITTED;
        $schedule = $status->schedule;
        $datetimeformat = get_string('strftimedatetime', 'langconfig');

        $policyurl = trim((string) get_config('local_strathpenalty', 'policyurl'));
        if ($policyurl !== '') {
            $intro = get_string('detail_intro', 'assignsubmission_strathpenalty', ['policyurl' => s($policyurl)]);
        } else {
            $intro = get_string('detail_intro_nourl', 'assignsubmission_strathpenalty');
        }

        $data = [
            'notaccurate' => !$status->duedate->accurate,
            'notaccuratedetail' => get_string(
                'notaccurate_detail',
                'local_strathpenalty',
                userdate($status->duedate->duedate, $datetimeformat),
            ),
            'showbox' => $submitted && !$disabled && $schedule !== null,
            'statustext' => status_text::for_status($status),
            'bandtext' => '',
            'excircslines' => [],
            'hasclaimform' => $this->claimform !== null,
            'claimform' => $this->claimform !== null ? $this->claimform->render() : '',
            'claimdeadline' => '',
            'showtimeline' => !$disabled && $schedule !== null,
            'timeline' => [],
            'intro' => $intro,
            'floor' => get_string('detail_floor', 'assignsubmission_strathpenalty'),
        ];

        if ($this->claimform !== null) {
            $data['claimdeadline'] = get_string(
                'claim_deadline',
                'assignsubmission_strathpenalty',
                userdate($this->claimdeadline, $datetimeformat),
            );
        }
        if ($data['showbox']) {
            $data['bandtext'] = self::band_text($status, $schedule, $datetimeformat);
            $data['excircslines'] = self::excircs_lines($status);
        }
        if ($data['showtimeline']) {
            $data['timeline'] = self::timeline($status, $schedule, $datetimeformat);
        }
        return $data;
    }

    /**
     * The band sentence for a submitted attempt.
     *
     * @param prospective_status $status The live status.
     * @param schedule $schedule The schedule.
     * @param string $datetimeformat Date format for userdate().
     * @return string
     */
    private static function band_text(prospective_status $status, schedule $schedule, string $datetimeformat): string {
        if ($status->percentage === scheme::NO_MARK) {
            return get_string('detail_nomark', 'assignsubmission_strathpenalty');
        }
        if ($status->percentage === scheme::NO_PENALTY || $status->bandindex === null) {
            return get_string('detail_nopenalty', 'assignsubmission_strathpenalty');
        }
        $thresholds = array_values($schedule->thresholds);
        return get_string('detail_band', 'assignsubmission_strathpenalty', [
            'from' => userdate($thresholds[$status->bandindex], $datetimeformat),
            'to' => userdate($thresholds[$status->bandindex + 1], $datetimeformat),
        ]);
    }

    /**
     * Exceptional circumstances lines, only for a submission inside the four-hour window (HTML-safe).
     *
     * @param prospective_status $status The live status.
     * @return string[]
     */
    private static function excircs_lines(prospective_status $status): array {
        if (!$status->ingracewindow || $status->duedate->duedate <= 0) {
            return [];
        }
        $active = $status->activeexcircs;
        if ($active === null) {
            return [get_string('detail_excircs_none', 'assignsubmission_strathpenalty')];
        }
        if ($active->source === excircs_record::SOURCE_GRANT) {
            // No granter is shown to students (D13).
            return [get_string('detail_excircs_granted', 'assignsubmission_strathpenalty')];
        }
        $lines = [get_string('detail_excircs_claimed', 'assignsubmission_strathpenalty')];
        $category = $active->categoryid !== null ? category_api::get($active->categoryid) : null;
        if ($category !== null) {
            $lines[] = get_string('detail_excircs_category', 'assignsubmission_strathpenalty', $category->get_display_name());
        }
        return $lines;
    }

    /**
     * Timeline items: due date, then each threshold with the non-working dates before it.
     *
     * @param prospective_status $status The live status.
     * @param schedule $schedule The schedule.
     * @param string $datetimeformat Date format for userdate().
     * @return array[]
     */
    private static function timeline(prospective_status $status, schedule $schedule, string $datetimeformat): array {
        $submitted = $status->state === prospective_status::STATE_SUBMITTED;
        $yousubmitted = '';
        if ($submitted) {
            $yousubmitted = get_string(
                'timeline_yousubmitted',
                'assignsubmission_strathpenalty',
                userdate($status->submissiontime, $datetimeformat),
            );
        }
        $ontime = $submitted && $status->bandindex === null;

        $items = [];
        $items[] = self::item(
            get_string('timeline_due', 'assignsubmission_strathpenalty', userdate($schedule->duedate, $datetimeformat)),
            ['isdue' => true, 'current' => $ontime, 'yousubmitted' => $ontime ? $yousubmitted : ''],
        );

        $thresholds = array_values($schedule->thresholds);
        $excluded = array_values($schedule->excluded);
        $nextexcluded = 0;
        $last = scheme::THRESHOLD_COUNT - 1;
        for ($k = 0; $k <= $last; $k++) {
            while ($nextexcluded < count($excluded) && $excluded[$nextexcluded]->timestamp < $thresholds[$k]) {
                $items[] = self::excluded_item($excluded[$nextexcluded]);
                $nextexcluded++;
            }
            if ($k < $last) {
                $label = get_string('strip_band', 'assignsubmission_strathpenalty', scheme::BANDS[$k]);
            } else {
                $label = get_string('status_nomark', 'local_strathpenalty');
            }
            $current = $submitted && $status->bandindex === $k;
            $items[] = self::item(
                get_string('timeline_after', 'assignsubmission_strathpenalty', [
                    'date' => userdate($thresholds[$k], $datetimeformat),
                    'label' => $label,
                ]),
                [
                    'hasthreshold' => true,
                    'threshold' => $k,
                    'current' => $current,
                    'yousubmitted' => $current ? $yousubmitted : '',
                ],
            );
        }
        return $items;
    }

    /**
     * A timeline item for a non-working date.
     *
     * @param non_working_date $date The excluded date.
     * @return array
     */
    private static function excluded_item(non_working_date $date): array {
        $day = userdate($date->timestamp, get_string('strftimedaydate', 'langconfig'), \core_date::get_server_timezone());
        if ($date->kind === non_working_date::KIND_WEEKEND) {
            $text = get_string('timeline_weekend', 'assignsubmission_strathpenalty', $day);
        } else if ($date->label !== null && trim($date->label) !== '') {
            $text = get_string('timeline_closure', 'assignsubmission_strathpenalty', [
                'date' => $day,
                'label' => format_string($date->label, true, ['context' => \context_system::instance()]),
            ]);
        } else {
            $text = get_string('timeline_closure_nolabel', 'assignsubmission_strathpenalty', $day);
        }
        return self::item($text, [
            'isexcluded' => true,
            'excluded' => $date->date,
            'closure' => $date->kind === non_working_date::KIND_CLOSURE,
        ]);
    }

    /**
     * A timeline item with defaults.
     *
     * @param string $text The item text (HTML-safe).
     * @param array $values Values overriding the defaults.
     * @return array
     */
    private static function item(string $text, array $values): array {
        return array_merge([
            'text' => $text,
            'isdue' => false,
            'hasthreshold' => false,
            'threshold' => 0,
            'isexcluded' => false,
            'excluded' => '',
            'closure' => false,
            'current' => false,
            'yousubmitted' => '',
        ], $values);
    }
}
