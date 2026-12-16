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
 * Worked-sum breakdown renderable (F2).
 *
 * @package    assignfeedback_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace assignfeedback_strathpenalty\output;

use local_strathpenalty\local\scheme\scheme;
use local_strathpenalty\local\snapshot\snapshot;

/**
 * How a late penalty was calculated, from the breakdown snapshot (DESIGN 8.2, F2).
 *
 * Shows the worked sum only when the snapshot is consistent with the marks core actually deducted (decision I-24);
 * otherwise only the marks deducted and a "not available" note. Figures are on the raw grade scale (known issue K-4).
 *
 * @package    assignfeedback_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class breakdown implements \renderable, \templatable {
    /** @var float Tolerance between the snapshot and the applied figure (decision I-24). */
    public const TOLERANCE = 0.0001;

    /** @var float Tolerance for float noise when deciding whether the pass-mark floor applied. */
    private const FLOOR_EPSILON = 0.000001;

    /**
     * Constructor.
     *
     * @param float|null $figure Marks deducted that core applied (applied_penalty), or null when none.
     * @param snapshot|null $snapshot Breakdown snapshot for the grade's attempt, or null when missing.
     * @param int $decimals Decimal places of the assignment's grade item.
     */
    public function __construct(
        /** @var float|null Marks deducted that core applied, or null. */
        public readonly ?float $figure,
        /** @var snapshot|null Breakdown snapshot, or null. */
        public readonly ?snapshot $snapshot,
        /** @var int Decimal places used to display marks. */
        public readonly int $decimals,
    ) {
    }

    /**
     * Whether the snapshot explains the applied figure (decision I-24).
     *
     * @return bool
     */
    public function is_consistent(): bool {
        if ($this->figure === null || $this->snapshot === null) {
            return false;
        }
        $total = $this->snapshot->priorpenalty + $this->snapshot->deductedmark;
        return abs($total - $this->figure) < self::TOLERANCE;
    }

    /**
     * Format a mark with the grade item's decimals.
     *
     * @param float $value The mark.
     * @return string
     */
    private function format(float $value): string {
        return format_float($value, $this->decimals);
    }

    /**
     * Build the worked-sum rows from a consistent snapshot.
     *
     * @param snapshot $snapshot The snapshot.
     * @return array[] Rows with keys row, label, sign, amount, hasamount.
     */
    private function worked_rows(snapshot $snapshot): array {
        $component = 'assignfeedback_strathpenalty';
        $percentage = $snapshot->bandpercentage;
        $rows = [];
        $rows[] = $this->row('markbefore', get_string('breakdown_markbefore', $component), '', $snapshot->gradebefore);

        if ($percentage === scheme::NO_MARK) {
            $rows[] = $this->row('band', get_string('breakdown_nomark', $component), '-', $snapshot->gradebefore);
        } else {
            $bandamount = $snapshot->grademax / 100 * $percentage;
            $rows[] = $this->row('band', get_string('breakdown_band', $component, (object) [
                'percentage' => $percentage,
                'max' => $this->format($snapshot->grademax),
            ]), '-', $bandamount);
            if (in_array($percentage, scheme::BANDS, true) && $snapshot->deductedmark < $bandamount - self::FLOOR_EPSILON) {
                $rows[] = $this->row(
                    'floor',
                    get_string('breakdown_floor', $component),
                    '+',
                    $bandamount - $snapshot->deductedmark
                );
            }
        }

        $rows[] = $this->row(
            'final',
            get_string('breakdown_final', $component),
            '',
            $snapshot->gradebefore - $snapshot->deductedmark
        );
        $rows[] = $this->row('passmark', get_string('breakdown_passmark', $component), '', $snapshot->gradepass);
        $rows[] = [
            'row' => 'effective',
            'label' => get_string('breakdown_effective', $component, (object) [
                'deducted' => $this->format($snapshot->deductedmark),
                'effective' => $snapshot->effectivepercent,
            ]),
            'sign' => '',
            'amount' => '',
            'hasamount' => false,
        ];
        return $rows;
    }

    /**
     * One worked-sum row.
     *
     * @param string $name The data-row hook value.
     * @param string $label The row label.
     * @param string $sign '-', '+' or ''.
     * @param float $amount The amount.
     * @return array
     */
    private function row(string $name, string $label, string $sign, float $amount): array {
        return [
            'row' => $name,
            'label' => $label,
            'sign' => $sign,
            'amount' => $this->format($amount),
            'hasamount' => true,
        ];
    }

    /**
     * Export the data for the template.
     *
     * @param \renderer_base $output The renderer.
     * @return array
     */
    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $data = [
            'none' => false,
            'unavailable' => false,
            'worked' => false,
            'deducted' => '',
            'rows' => [],
        ];
        if ($this->figure === null) {
            $data['none'] = true;
        } else if (!$this->is_consistent()) {
            $data['unavailable'] = true;
            $data['deducted'] = get_string(
                'breakdown_deducted',
                'assignfeedback_strathpenalty',
                $this->format($this->figure)
            );
        } else {
            $data['worked'] = true;
            $data['rows'] = $this->worked_rows($this->snapshot);
        }
        return $data;
    }
}
