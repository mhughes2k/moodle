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
 * Tests for the snapshot API.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_strathpenalty\local\snapshot;

/**
 * Tests for the snapshot API (DESIGN 4.9).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(snapshot_api::class)]
final class snapshot_api_test extends \advanced_testcase {
    /**
     * A snapshot value.
     *
     * @param int $assignid Assignment id.
     * @param int $userid User id.
     * @param int $attemptnumber Attempt number.
     * @param float $deductedmark Deduction.
     * @param int $duedate Due date.
     * @return snapshot
     */
    private function make_snapshot(
        int $assignid,
        int $userid,
        int $attemptnumber,
        float $deductedmark,
        int $duedate = 1760000400,
    ): snapshot {
        return new snapshot(
            assignid: $assignid,
            userid: $userid,
            attemptnumber: $attemptnumber,
            submissionid: 77,
            duedate: $duedate,
            accurate: true,
            submissiontime: $duedate + 3600,
            bandpercentage: 10,
            excircsid: null,
            gradebefore: 80.0,
            priorpenalty: 0.0,
            grademax: 100.0,
            gradepass: 40.0,
            deductedmark: $deductedmark,
            effectivepercent: (int) ceil($deductedmark),
            timecalculated: 1760010000,
        );
    }

    /**
     * Upsert inserts once, then updates the same row (idempotent).
     *
     * @return void
     */
    public function test_upsert_idempotent_and_get(): void {
        global $DB;
        $this->resetAfterTest();

        snapshot_api::upsert($this->make_snapshot(5, 11, 0, 10.0));
        snapshot_api::upsert($this->make_snapshot(5, 11, 0, 10.0));
        $this->assertSame(1, $DB->count_records('local_strathpenalty_snapshot'));

        snapshot_api::upsert($this->make_snapshot(5, 11, 0, 20.0, 1760086800));
        $this->assertSame(1, $DB->count_records('local_strathpenalty_snapshot'));
        $stored = snapshot_api::get(5, 11, 0);
        $this->assertEqualsWithDelta(20.0, $stored->deductedmark, 0.000005);
        $this->assertSame(1760086800, $stored->duedate);
        $this->assertTrue($stored->accurate);
        $this->assertNull($stored->excircsid);

        // Another attempt is another row.
        snapshot_api::upsert($this->make_snapshot(5, 11, 1, 30.0));
        $this->assertSame(2, $DB->count_records('local_strathpenalty_snapshot'));
        $this->assertNull(snapshot_api::get(5, 11, 2));
    }

    /**
     * Upsert inside an open delegated transaction never provokes a duplicate-key error.
     *
     * @return void
     */
    public function test_upsert_inside_transaction(): void {
        global $DB;
        $this->resetAfterTest();
        snapshot_api::upsert($this->make_snapshot(5, 11, 0, 10.0));

        $transaction = $DB->start_delegated_transaction();
        snapshot_api::upsert($this->make_snapshot(5, 11, 0, 15.0));
        snapshot_api::upsert($this->make_snapshot(5, 12, 0, 5.0));
        $transaction->allow_commit();

        $this->assertSame(2, $DB->count_records('local_strathpenalty_snapshot'));
        $this->assertEqualsWithDelta(15.0, snapshot_api::get(5, 11, 0)->deductedmark, 0.000005);
    }

    /**
     * get_for_users() returns snapshots keyed by user for one attempt.
     *
     * @return void
     */
    public function test_get_for_users(): void {
        $this->resetAfterTest();
        snapshot_api::upsert($this->make_snapshot(5, 11, 0, 10.0));
        snapshot_api::upsert($this->make_snapshot(5, 12, 0, 20.0));
        snapshot_api::upsert($this->make_snapshot(5, 13, 1, 30.0));
        snapshot_api::upsert($this->make_snapshot(6, 11, 0, 40.0));

        $snapshots = snapshot_api::get_for_users(5, [11, 12, 13], 0);
        $this->assertEqualsCanonicalizing([11, 12], array_keys($snapshots));
        $this->assertEqualsWithDelta(20.0, $snapshots[12]->deductedmark, 0.000005);
        $this->assertSame([], snapshot_api::get_for_users(5, [], 0));
    }

    /**
     * delete_for_assignment() deletes only that assignment's snapshots.
     *
     * @return void
     */
    public function test_delete_for_assignment(): void {
        global $DB;
        $this->resetAfterTest();
        snapshot_api::upsert($this->make_snapshot(5, 11, 0, 10.0));
        snapshot_api::upsert($this->make_snapshot(5, 12, 0, 20.0));
        snapshot_api::upsert($this->make_snapshot(6, 11, 0, 40.0));

        snapshot_api::delete_for_assignment(5);
        $this->assertSame(0, $DB->count_records('local_strathpenalty_snapshot', ['assignid' => 5]));
        $this->assertSame(1, $DB->count_records('local_strathpenalty_snapshot', ['assignid' => 6]));
        snapshot_api::delete_for_assignment(5);
    }
}
