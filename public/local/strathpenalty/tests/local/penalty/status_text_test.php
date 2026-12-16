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
 * Tests for the shared status text helper.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_strathpenalty\local\penalty;

use local_strathpenalty\local\scheme\effective_due_date;

/**
 * Tests for status_text (DESIGN 4.15).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(status_text::class)]
final class status_text_test extends \advanced_testcase {
    /**
     * Data provider for test_for_status.
     *
     * @return array
     */
    public static function for_status_provider(): array {
        return [
            'disabled' => [prospective_status::STATE_DISABLED, 0, 'status_disabled', null],
            'not submitted' => [prospective_status::STATE_NOT_SUBMITTED, 0, 'status_notsubmitted', null],
            'submitted on time' => [prospective_status::STATE_SUBMITTED, 0, 'status_nopenalty', null],
            'submitted 10%' => [prospective_status::STATE_SUBMITTED, 10, 'status_band', 10],
            'submitted 15%' => [prospective_status::STATE_SUBMITTED, 15, 'status_band', 15],
            'submitted 20%' => [prospective_status::STATE_SUBMITTED, 20, 'status_band', 20],
            'submitted 25%' => [prospective_status::STATE_SUBMITTED, 25, 'status_band', 25],
            'submitted 30%' => [prospective_status::STATE_SUBMITTED, 30, 'status_band', 30],
            'submitted 35%' => [prospective_status::STATE_SUBMITTED, 35, 'status_band', 35],
            'submitted 40%' => [prospective_status::STATE_SUBMITTED, 40, 'status_band', 40],
            'submitted no mark' => [prospective_status::STATE_SUBMITTED, 100, 'status_nomark', null],
        ];
    }

    /**
     * Every state and percentage maps to the right local_strathpenalty string.
     *
     * @param string $state One of prospective_status::STATE_*.
     * @param int $percentage The band percentage.
     * @param string $expectedkey The expected string key.
     * @param int|null $a The expected string placeholder.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('for_status_provider')]
    public function test_for_status(string $state, int $percentage, string $expectedkey, ?int $a): void {
        $duedate = new effective_due_date($state === prospective_status::STATE_DISABLED ? 0 : 1760000400);
        $status = new prospective_status(
            state: $state,
            duedate: $duedate,
            schedule: null,
            submissiontime: $state === prospective_status::STATE_SUBMITTED ? 1760000500 : 0,
            percentage: $percentage,
        );
        $this->assertSame(get_string($expectedkey, 'local_strathpenalty', $a), status_text::for_status($status));
    }

    /**
     * The band string includes the percentage.
     *
     * @return void
     */
    public function test_band_text_includes_percentage(): void {
        $status = new prospective_status(
            state: prospective_status::STATE_SUBMITTED,
            duedate: new effective_due_date(1760000400),
            schedule: null,
            submissiontime: 1760100000,
            percentage: 25,
            bandindex: 3,
        );
        $this->assertSame('25% penalty', status_text::for_status($status));
    }
}
