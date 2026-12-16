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

namespace local_strathpenalty\local\scheme;

use local_strathpenalty\local\calendar\working_day_calendar;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/strathpenalty/tests/fixtures/parity_oracle.php');

/**
 * Sampled parity sweep of the scheme against the frozen oracle (DESIGN 12).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(scheme::class)]
final class parity_sweep_test extends \advanced_testcase {
    /** @var int The due date used by the prototype. */
    private const DUE = 1760000400;

    /** @var array[] Maximum grade and pass mark combinations. */
    private const GRADE_SETS = [[100, 40], [100, 50], [20, 8], [37, 14.8], [100, 0.5]];

    /**
     * Sampled sweep: every 6 hours with +/-1 second jitter from 2 hours early to 8 days late, raw grades on a 2.5 grid.
     */
    public function test_sampled_sweep(): void {
        [$cases, $failures] = $this->sweep(6 * HOURSECS, [-1, 0, 1], 2.5);
        $this->assertGreaterThan(10000, $cases);
        $this->assertSame([], $failures);
    }

    /**
     * Full sweep (every 15 minutes, jitter 0/1, 0.5 grid; about 2.2 million cases). Only with STRATHPENALTY_FULL_SWEEP=1.
     */
    public function test_full_sweep(): void {
        if (getenv('STRATHPENALTY_FULL_SWEEP') !== '1') {
            $this->markTestSkipped('Set STRATHPENALTY_FULL_SWEEP=1 to run the full parity sweep.');
        }
        [$cases, $failures] = $this->sweep(900, [0, 1], 0.5);
        $this->assertGreaterThan(2000000, $cases);
        $this->assertSame([], $failures);
    }

    /**
     * Run a sweep and collect the first few failures.
     *
     * @param int $step Seconds between sampled submission times.
     * @param int[] $jitters Offsets added to each sampled time.
     * @param float $grid Raw grade step.
     * @return array{0: int, 1: array} Number of cases and up to ten failure descriptions.
     */
    private function sweep(int $step, array $jitters, float $grid): array {
        $calendar = new working_day_calendar([], false, new \DateTimeZone('UTC'));
        $thresholds = scheme::thresholds(self::DUE, $calendar);
        $cases = 0;
        $failures = [];
        foreach (self::GRADE_SETS as [$grademax, $gradepass]) {
            $grademax = (float) $grademax;
            $gradepass = (float) $gradepass;
            for ($late = -2 * HOURSECS; $late <= 8 * DAYSECS; $late += $step) {
                foreach ($jitters as $jitter) {
                    $submitted = self::DUE + $late + $jitter;
                    for ($raw = 0.0; $raw <= $grademax; $raw += $grid) {
                        foreach ([false, true] as $hasexcircs) {
                            $cases++;
                            $percentage = scheme::band_percentage($submitted, self::DUE, $hasexcircs, $thresholds);
                            $deduction = scheme::deduction($raw, $grademax, $gradepass, $percentage);
                            // No mark always shows 100%, as penalty_engine::calculate() does (DESIGN amendment A1).
                            $effective = $percentage === scheme::NO_MARK
                                ? 100
                                : scheme::effective_percentage($raw, $deduction, $grademax);
                            $oraclepercentage = \local_strathpenalty_parity_oracle::penalty($submitted, self::DUE, $hasexcircs);
                            [$oraclefinal, $oracleeffective] = \local_strathpenalty_parity_oracle::final_grade(
                                $raw,
                                $oraclepercentage,
                                $grademax,
                                $gradepass
                            );
                            $final = $raw - $deduction;
                            if (abs($final - $oraclefinal) >= 0.000005 || $effective !== $oracleeffective) {
                                if (count($failures) < 10) {
                                    $failures[] = json_encode([$late, $jitter, $raw, $grademax, $gradepass, $hasexcircs,
                                        $final, $oraclefinal, $effective, $oracleeffective]);
                                }
                            }
                        }
                    }
                }
            }
        }
        return [$cases, $failures];
    }
}
