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
 * Tests for the local_strathpenalty value classes.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_strathpenalty\local;

use local_strathpenalty\local\category\category_record;
use local_strathpenalty\local\excircs\excircs_record;
use local_strathpenalty\local\penalty\penalty_result;
use local_strathpenalty\local\scheme\effective_due_date;
use local_strathpenalty\local\snapshot\snapshot;

/**
 * Tests for the value classes (DESIGN 4.2).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(penalty_result::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(excircs_record::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(category_record::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(snapshot::class)]
final class value_classes_test extends \advanced_testcase {
    /**
     * A database-shaped excircs row (strings, as the DML layer returns them).
     *
     * @param array $overrides Field values to change.
     * @return \stdClass
     */
    private static function excircs_row(array $overrides = []): \stdClass {
        return (object) array_merge([
            'id' => '11',
            'assignid' => '3',
            'submissionid' => '5',
            'userid' => '7',
            'groupid' => '0',
            'duedate' => '1760000400',
            'categoryid' => null,
            'source' => 'claim',
            'claimedby' => '7',
            'grantedby' => '0',
            'timegranted' => null,
            'revokedby' => null,
            'timerevoked' => null,
            'timepurged' => null,
            'timecreated' => '1760001000',
            'timemodified' => '1760001001',
            'usermodified' => '7',
        ], $overrides);
    }

    /**
     * to_snapshot() maps a calculated result 1:1.
     *
     * @return void
     */
    public function test_penalty_result_to_snapshot(): void {
        $excircs = excircs_record::from_record(self::excircs_row());
        $result = new penalty_result(
            outcome: penalty_result::OUTCOME_CALCULATED,
            assignid: 3,
            userid: 7,
            attemptnumber: 1,
            submission: (object) ['id' => 5],
            duedate: new effective_due_date(1760000400, false, true, 9),
            submissiontime: 1760090000,
            bandpercentage: 20,
            excircs: $excircs,
            priorpenalty: 1.5,
            gradebefore: 62.5,
            grademax: 100.0,
            gradepass: 40.0,
            deduction: 20.0,
            effectivepercentage: 20,
        );
        $this->assertTrue($result->is_calculated());

        $snapshot = $result->to_snapshot(1760100000);
        $this->assertSame(3, $snapshot->assignid);
        $this->assertSame(7, $snapshot->userid);
        $this->assertSame(1, $snapshot->attemptnumber);
        $this->assertSame(5, $snapshot->submissionid);
        $this->assertSame(1760000400, $snapshot->duedate);
        $this->assertFalse($snapshot->accurate);
        $this->assertSame(1760090000, $snapshot->submissiontime);
        $this->assertSame(20, $snapshot->bandpercentage);
        $this->assertSame(11, $snapshot->excircsid);
        $this->assertSame(62.5, $snapshot->gradebefore);
        $this->assertSame(1.5, $snapshot->priorpenalty);
        $this->assertSame(100.0, $snapshot->grademax);
        $this->assertSame(40.0, $snapshot->gradepass);
        $this->assertSame(20.0, $snapshot->deductedmark);
        $this->assertSame(20, $snapshot->effectivepercent);
        $this->assertSame(1760100000, $snapshot->timecalculated);
        $this->assertSame(0, $snapshot->id);
    }

    /**
     * to_snapshot() without exceptional circumstances gives a null excircsid.
     *
     * @return void
     */
    public function test_penalty_result_to_snapshot_without_excircs(): void {
        $result = new penalty_result(
            outcome: penalty_result::OUTCOME_CALCULATED,
            assignid: 3,
            userid: 7,
            attemptnumber: 0,
            submission: (object) ['id' => 5],
            duedate: new effective_due_date(1760000400),
        );
        $snapshot = $result->to_snapshot(1760100000);
        $this->assertNull($snapshot->excircsid);
        $this->assertTrue($snapshot->accurate);
        $this->assertSame(0, $snapshot->bandpercentage);
    }

    /**
     * Data provider for the outcomes that cannot be turned into a snapshot.
     *
     * @return array
     */
    public static function not_calculated_provider(): array {
        return [
            'not applicable' => [penalty_result::OUTCOME_NOT_APPLICABLE],
            'no attempt' => [penalty_result::OUTCOME_NO_ATTEMPT],
            'no submission' => [penalty_result::OUTCOME_NO_SUBMISSION],
            'not submitted' => [penalty_result::OUTCOME_NOT_SUBMITTED],
        ];
    }

    /**
     * to_snapshot() requires a calculated result.
     *
     * @param string $outcome The outcome.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('not_calculated_provider')]
    public function test_penalty_result_to_snapshot_requires_calculated(string $outcome): void {
        $result = new penalty_result(outcome: $outcome, assignid: 3, userid: 7);
        $this->assertFalse($result->is_calculated());
        $this->expectException(\coding_exception::class);
        $result->to_snapshot(1760100000);
    }

    /**
     * from_record() casts ints and keeps nullable fields null.
     *
     * @return void
     */
    public function test_excircs_record_from_record(): void {
        $record = excircs_record::from_record(self::excircs_row());
        $this->assertSame(11, $record->id);
        $this->assertSame(3, $record->assignid);
        $this->assertSame(5, $record->submissionid);
        $this->assertSame(7, $record->userid);
        $this->assertSame(0, $record->groupid);
        $this->assertSame(1760000400, $record->duedate);
        $this->assertNull($record->categoryid);
        $this->assertSame(excircs_record::SOURCE_CLAIM, $record->source);
        $this->assertSame(7, $record->claimedby);
        $this->assertSame(0, $record->grantedby);
        $this->assertNull($record->timegranted);
        $this->assertNull($record->revokedby);
        $this->assertNull($record->timerevoked);
        $this->assertNull($record->timepurged);
        $this->assertSame(1760001000, $record->timecreated);
        $this->assertSame(1760001001, $record->timemodified);
        $this->assertSame(7, $record->usermodified);
        $this->assertFalse($record->is_revoked());
        $this->assertFalse($record->is_purged());

        $full = excircs_record::from_record(self::excircs_row([
            'categoryid' => '2',
            'source' => 'grant',
            'claimedby' => '0',
            'grantedby' => '8',
            'timegranted' => '1760002000',
            'revokedby' => '0',
            'timerevoked' => '1760003000',
            'timepurged' => '1760004000',
        ]));
        $this->assertSame(2, $full->categoryid);
        $this->assertSame(8, $full->grantedby);
        $this->assertSame(1760002000, $full->timegranted);
        // A purged revoked row has revokedby 0 and is still revoked (revoked means timerevoked is set).
        $this->assertSame(0, $full->revokedby);
        $this->assertSame(1760003000, $full->timerevoked);
        $this->assertTrue($full->is_revoked());
        $this->assertTrue($full->is_purged());
    }

    /**
     * Data provider for get_state().
     *
     * @return array
     */
    public static function state_provider(): array {
        return [
            'active on the same due date' => [[], 1760000400, excircs_record::STATE_ACTIVE, true],
            'lapsed after a due date change' => [[], 1760086800, excircs_record::STATE_LAPSED, false],
            'revoked' => [['revokedby' => '8', 'timerevoked' => '1760003000'], 1760000400, excircs_record::STATE_REVOKED, false],
            'revoked beats lapsed' => [['revokedby' => '8', 'timerevoked' => '1760003000'], 1760086800,
                excircs_record::STATE_REVOKED, false],
            'purged revoked row' => [['revokedby' => '0', 'timerevoked' => '1760003000'], 1760000400,
                excircs_record::STATE_REVOKED, false],
        ];
    }

    /**
     * get_state() and is_active_for() follow D9 and soft revoke.
     *
     * @param array $overrides Row overrides.
     * @param int $effectiveduedate The current effective due date.
     * @param string $state Expected state.
     * @param bool $active Expected is_active_for().
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('state_provider')]
    public function test_excircs_record_get_state(array $overrides, int $effectiveduedate, string $state, bool $active): void {
        $record = excircs_record::from_record(self::excircs_row($overrides));
        $this->assertSame($state, $record->get_state($effectiveduedate));
        $this->assertSame($active, $record->is_active_for($effectiveduedate));
    }

    /**
     * get_display_name() formats the name in the system context, applying multilang.
     *
     * @return void
     */
    public function test_category_record_get_display_name(): void {
        $this->resetAfterTest();
        $record = category_record::from_record((object) [
            'id' => '4',
            'name' => 'Illness & injury',
            'sortorder' => '2',
            'visible' => '0',
            'timecreated' => '1760000000',
            'timemodified' => '1760000001',
            'usermodified' => '2',
        ]);
        $this->assertSame(4, $record->id);
        $this->assertSame(2, $record->sortorder);
        $this->assertFalse($record->visible);
        $this->assertSame(2, $record->usermodified);
        $this->assertSame('Illness &amp; injury', $record->get_display_name());

        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_set_applies_to_strings('multilang', true);
        \core_filters\filter_manager::reset_caches();
        $multilang = category_record::from_record((object) [
            'id' => '5',
            'name' => '<span lang="en" class="multilang">Caring duties</span>' .
                '<span lang="fr" class="multilang">Obligations familiales</span>',
            'sortorder' => '3',
            'visible' => '1',
            'timecreated' => '1760000000',
            'timemodified' => '1760000001',
            'usermodified' => '0',
        ]);
        $this->assertTrue($multilang->visible);
        $this->assertSame('Caring duties', $multilang->get_display_name());
    }

    /**
     * to_record() and from_record() round-trip through the database.
     *
     * @return void
     */
    public function test_snapshot_round_trip(): void {
        global $DB;
        $this->resetAfterTest();
        $snapshot = new snapshot(
            assignid: 3,
            userid: 7,
            attemptnumber: 2,
            submissionid: 5,
            duedate: 1760000400,
            accurate: false,
            submissiontime: 1760090000,
            bandpercentage: 100,
            excircsid: null,
            gradebefore: 37.25,
            priorpenalty: 0.5,
            grademax: 37.0,
            gradepass: 14.8,
            deductedmark: 37.25,
            effectivepercent: 100,
            timecalculated: 1760100000,
        );
        $record = $snapshot->to_record();
        $this->assertObjectNotHasProperty('id', $record);
        $this->assertSame(0, $record->accurate);

        $id = $DB->insert_record('local_strathpenalty_snapshot', $record);
        $loaded = snapshot::from_record($DB->get_record('local_strathpenalty_snapshot', ['id' => $id]));
        $this->assertSame((int) $id, $loaded->id);
        $this->assertSame((int) $id, (int) $loaded->to_record()->id);

        $expected = (array) $record;
        $actual = (array) $loaded->to_record();
        unset($actual['id']);
        $this->assertEquals($expected, $actual);
        $this->assertNull($loaded->excircsid);
        $this->assertFalse($loaded->accurate);
        $this->assertEqualsWithDelta(14.8, $loaded->gradepass, 0.000001);

        $withexcircs = new snapshot(
            3,
            8,
            0,
            5,
            1760000400,
            true,
            1760090000,
            10,
            11,
            50.0,
            0.0,
            100.0,
            40.0,
            10.0,
            10,
            1760100000,
            42
        );
        $this->assertSame(42, $withexcircs->to_record()->id);
        $this->assertSame(11, snapshot::from_record($withexcircs->to_record())->excircsid);
    }
}
