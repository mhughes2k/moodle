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

namespace local_strathpenalty\local\stepchange;

/**
 * Tests for the late-restore marker and notice rule (ticket 16 decision 7; DESIGN 4.12).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(late_restore::class)]
final class late_restore_test extends \advanced_testcase {
    /** @var int The step-change cut-off used by the notice tests. */
    private const CUTOFF = 1788220800;

    /**
     * Create an assignment and remove any 'decided' marker written while creating it.
     *
     * @param array $record Assignment field values.
     * @return \stdClass The assign DB row.
     */
    private function create_assign(array $record = []): \stdClass {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('assign', ['course' => $course->id] + $record);
        $this->delete_marker((int) $instance->id);
        return $DB->get_record('assign', ['id' => $instance->id], 'id, gradepenalty, duedate', MUST_EXIST);
    }

    /**
     * Delete the 'decided' marker rows of an assignment.
     *
     * @param int $assignid The assignment id.
     * @return void
     */
    private function delete_marker(int $assignid): void {
        global $DB;
        $DB->delete_records('assign_plugin_config', [
            'assignment' => $assignid,
            'subtype' => 'assignsubmission',
            'plugin' => 'strathpenalty',
            'name' => late_restore::MARKER_NAME,
        ]);
    }

    /**
     * Count the 'decided' marker rows of an assignment.
     *
     * @param int $assignid The assignment id.
     * @return int
     */
    private function count_markers(int $assignid): int {
        global $DB;
        return $DB->count_records('assign_plugin_config', [
            'assignment' => $assignid,
            'subtype' => 'assignsubmission',
            'plugin' => 'strathpenalty',
            'name' => late_restore::MARKER_NAME,
        ]);
    }

    /**
     * The cut-off is 0 when unset and returns what was stored.
     *
     * @return void
     */
    public function test_cutoff_round_trip(): void {
        $this->resetAfterTest();
        unset_config(late_restore::CUTOFF_CONFIG, 'local_strathpenalty');
        $this->assertSame(0, late_restore::get_cutoff());

        late_restore::set_cutoff(self::CUTOFF);
        $this->assertSame(self::CUTOFF, late_restore::get_cutoff());
        $this->assertEquals(self::CUTOFF, get_config('local_strathpenalty', 'stepchangecutoff'));
    }

    /**
     * mark_decided() writes one marker row however often it is called, and is_decided() sees it.
     *
     * @return void
     */
    public function test_mark_decided_is_idempotent(): void {
        $this->resetAfterTest();
        $assign = $this->create_assign();
        $this->assertFalse(late_restore::is_decided((int) $assign->id));

        late_restore::mark_decided((int) $assign->id);
        late_restore::mark_decided((int) $assign->id);

        $this->assertTrue(late_restore::is_decided((int) $assign->id));
        $this->assertSame(1, $this->count_markers((int) $assign->id));
    }

    /**
     * mark_decided() turns an existing marker row with another value into '1' without adding a row.
     *
     * @return void
     */
    public function test_mark_decided_updates_existing_row(): void {
        global $DB;
        $this->resetAfterTest();
        $assign = $this->create_assign();
        $DB->insert_record('assign_plugin_config', (object) [
            'assignment' => $assign->id,
            'subtype' => 'assignsubmission',
            'plugin' => 'strathpenalty',
            'name' => late_restore::MARKER_NAME,
            'value' => '0',
        ]);
        $this->assertFalse(late_restore::is_decided((int) $assign->id));

        late_restore::mark_decided((int) $assign->id);

        $this->assertTrue(late_restore::is_decided((int) $assign->id));
        $this->assertSame(1, $this->count_markers((int) $assign->id));
    }

    /**
     * The marker of one assignment does not count for another.
     *
     * @return void
     */
    public function test_marker_is_per_assignment(): void {
        $this->resetAfterTest();
        $first = $this->create_assign();
        $second = $this->create_assign();

        late_restore::mark_decided((int) $first->id);

        $this->assertTrue(late_restore::is_decided((int) $first->id));
        $this->assertFalse(late_restore::is_decided((int) $second->id));
    }

    /**
     * Cases for the notice rule.
     *
     * @return array
     */
    public static function notice_provider(): array {
        return [
            'Penalty off, not decided, due on the cut-off' => [0, false, self::CUTOFF, 0, true],
            'Penalty off, not decided, due after the cut-off' => [0, false, self::CUTOFF, DAYSECS, true],
            'Penalty off, not decided, due before the cut-off' => [0, false, self::CUTOFF, -1, false],
            'Penalty off, decided' => [0, true, self::CUTOFF, DAYSECS, false],
            'Penalty on, not decided' => [1, false, self::CUTOFF, DAYSECS, false],
            'Penalty off, not decided, no cut-off' => [0, false, 0, DAYSECS, false],
        ];
    }

    /**
     * is_notice_due() is true only for Grade penalty No, no marker, a cut-off and a due date on or after it.
     *
     * Pins deviation L23 (late restores arrive with penalties off and a teacher notice).
     *
     * @param int $gradepenalty The assignment's Grade penalty setting.
     * @param bool $decided Whether the marker exists.
     * @param int $cutoff The stored cut-off (0 = unset).
     * @param int $dueoffset Due date relative to self::CUTOFF, in seconds.
     * @param bool $expected Whether the notice is due.
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('notice_provider')]
    public function test_is_notice_due(int $gradepenalty, bool $decided, int $cutoff, int $dueoffset, bool $expected): void {
        $this->resetAfterTest();
        $assign = $this->create_assign([
            'gradepenalty' => $gradepenalty,
            'duedate' => self::CUTOFF + $dueoffset,
        ]);
        if ($decided) {
            late_restore::mark_decided((int) $assign->id);
        }
        if ($cutoff > 0) {
            late_restore::set_cutoff($cutoff);
        } else {
            unset_config(late_restore::CUTOFF_CONFIG, 'local_strathpenalty');
        }

        $this->assertSame($expected, late_restore::is_notice_due($assign));
    }

    /**
     * Saving the decision (writing the marker) clears a notice that was due.
     *
     * @return void
     */
    public function test_notice_disappears_once_decided(): void {
        $this->resetAfterTest();
        late_restore::set_cutoff(self::CUTOFF);
        $assign = $this->create_assign(['gradepenalty' => 0, 'duedate' => self::CUTOFF + DAYSECS]);
        $this->assertTrue(late_restore::is_notice_due($assign));

        late_restore::mark_decided((int) $assign->id);

        $this->assertFalse(late_restore::is_notice_due($assign));
    }
}
