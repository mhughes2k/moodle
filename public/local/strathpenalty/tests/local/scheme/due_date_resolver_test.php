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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');

/**
 * Tests for the effective due date rules.
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(due_date_resolver::class)]
final class due_date_resolver_test extends \advanced_testcase {
    /** @var int The base due date. */
    private const DUE = 1800000000;

    /** @var \stdClass The course. */
    private \stdClass $course;

    /**
     * Set up.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        \local_strathpenalty\local\calendar\working_day_calendar::reset_cache();
    }

    /**
     * Create a course (unless given) and an assignment.
     *
     * @param array $assignparams Assignment fields.
     * @param array $courseparams Course fields.
     * @return \assign
     */
    private function create_assign(array $assignparams = [], array $courseparams = []): \assign {
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course($courseparams);
        $defaults = ['course' => $this->course->id, 'duedate' => self::DUE];
        $instance = $generator->create_module('assign', array_merge($defaults, $assignparams));
        [$course, $cm] = get_course_and_cm_from_instance($instance->id, 'assign');
        return new \assign(\context_module::instance($cm->id), $cm, $course);
    }

    /**
     * A fresh assign object for the same assignment (assign caches groups per object).
     *
     * @param \assign $assign The assignment.
     * @return \assign
     */
    private function fresh(\assign $assign): \assign {
        [$course, $cm] = get_course_and_cm_from_instance($assign->get_default_instance()->id, 'assign');
        return new \assign(\context_module::instance($cm->id), $cm, $course);
    }

    /**
     * Enrol a new student.
     *
     * @return int User id.
     */
    private function student(): int {
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        return (int) $user->id;
    }

    /**
     * Give a user an extension.
     *
     * @param \assign $assign The assignment.
     * @param int $userid The user.
     * @param int $extension The extension due date.
     * @return void
     */
    private function extend(\assign $assign, int $userid, int $extension): void {
        $flags = $assign->get_user_flags($userid, true);
        $flags->extensionduedate = $extension;
        $assign->update_user_flags($flags);
    }

    /**
     * Add a user or group override.
     *
     * @param \assign $assign The assignment.
     * @param array $fields userid or groupid, and duedate.
     * @return void
     */
    private function override(\assign $assign, array $fields): void {
        global $DB;
        $DB->insert_record('assign_overrides', (object) array_merge(
            ['assignid' => $assign->get_default_instance()->id, 'sortorder' => isset($fields['groupid']) ? 1 : null],
            $fields
        ));
    }

    /**
     * Individual rule: base, user override, group override, extension.
     */
    public function test_individual(): void {
        $assign = $this->create_assign();
        $base = $this->student();
        $useroverride = $this->student();
        $groupoverride = $this->student();
        $extended = $this->student();
        $earlyextension = $this->student();

        $this->override($assign, ['userid' => $useroverride, 'duedate' => self::DUE + 100]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $groupoverride]);
        $this->override($assign, ['groupid' => $group->id, 'duedate' => self::DUE + 200]);
        $this->extend($assign, $extended, self::DUE + 300);
        $this->override($assign, ['userid' => $earlyextension, 'duedate' => self::DUE + 500]);
        $this->extend($assign, $earlyextension, self::DUE + 400);

        $this->assertSame(self::DUE, due_date_resolver::for_user($assign, $base));
        $this->assertSame(self::DUE + 100, due_date_resolver::for_user($assign, $useroverride));
        $this->assertSame(self::DUE + 200, due_date_resolver::for_user($assign, $groupoverride));
        $this->assertSame(self::DUE + 300, due_date_resolver::for_user($assign, $extended));
        // An extension earlier than the override does not shorten it.
        $this->assertSame(self::DUE + 500, due_date_resolver::for_user($assign, $earlyextension));

        $result = due_date_resolver::for_submission($assign, (object) ['userid' => $extended, 'groupid' => 0]);
        $this->assertSame(self::DUE + 300, $result->duedate);
        $this->assertTrue($result->accurate);
        $this->assertFalse($result->team);
        $this->assertSame(0, $result->groupid);
    }

    /**
     * No due date resolves to 0 (disabled).
     */
    public function test_no_due_date(): void {
        $assign = $this->create_assign(['duedate' => 0]);
        $userid = $this->student();
        $result = due_date_resolver::for_submission($assign, (object) ['userid' => $userid, 'groupid' => 0]);
        $this->assertSame(0, $result->duedate);
        $this->assertTrue($result->is_disabled());
    }

    /**
     * Team rule: the latest member's due date; accurate only when all members agree.
     */
    public function test_team_latest_member(): void {
        $assign = $this->create_assign(['teamsubmission' => 1]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $first = $this->student();
        $second = $this->student();
        foreach ([$first, $second] as $userid) {
            $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $userid]);
        }
        $assign = $this->fresh($assign);
        $submission = (object) ['userid' => 0, 'groupid' => $group->id];

        $result = due_date_resolver::for_submission($assign, $submission);
        $this->assertSame(self::DUE, $result->duedate);
        $this->assertTrue($result->accurate);
        $this->assertTrue($result->team);
        $this->assertSame((int) $group->id, $result->groupid);

        $this->extend($assign, $second, self::DUE + DAYSECS);
        $result = due_date_resolver::for_submission($assign, $submission);
        $this->assertSame(self::DUE + DAYSECS, $result->duedate);
        $this->assertFalse($result->accurate);
        $this->assertSame([min($first, $second), max($first, $second)], due_date_resolver::team_member_ids($assign, $group->id));
    }

    /**
     * Team rule: any member with no due date gives no due date.
     */
    public function test_team_member_without_due_date(): void {
        $assign = $this->create_assign(['teamsubmission' => 1]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $first = $this->student();
        $second = $this->student();
        foreach ([$first, $second] as $userid) {
            $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $userid]);
        }
        $this->override($assign, ['userid' => $second, 'duedate' => 0]);
        $result = due_date_resolver::for_submission($this->fresh($assign), (object) ['userid' => 0, 'groupid' => $group->id]);
        $this->assertSame(0, $result->duedate);
        $this->assertFalse($result->accurate);
        $this->assertTrue($result->team);
        $this->assertSame((int) $group->id, $result->groupid);
    }

    /**
     * Team with no members: the base due date raised to a later group override (amendment A2).
     */
    public function test_team_without_members(): void {
        $assign = $this->create_assign(['teamsubmission' => 1]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $submission = (object) ['userid' => 0, 'groupid' => $group->id];
        $this->assertSame([], due_date_resolver::team_member_ids($assign, $group->id));
        $result = due_date_resolver::for_submission($assign, $submission);
        $this->assertSame(self::DUE, $result->duedate);
        $this->assertTrue($result->accurate);

        $this->override($assign, ['groupid' => $group->id, 'duedate' => self::DUE + 600]);
        $this->assertSame(self::DUE + 600, due_date_resolver::for_submission($assign, $submission)->duedate);
    }

    /**
     * Team with no members: an earlier group override does not lower the base, and a NULL override changes nothing (A2).
     *
     * Pins deviation A2 (an override without a due date does not change it).
     */
    public function test_team_without_members_override_rules(): void {
        $assign = $this->create_assign(['teamsubmission' => 1]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $submission = (object) ['userid' => 0, 'groupid' => $group->id];

        $this->override($assign, ['groupid' => $group->id, 'duedate' => self::DUE - 600]);
        $this->assertSame(self::DUE, due_date_resolver::for_submission($assign, $submission)->duedate);

        $othergroup = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->override($assign, ['groupid' => $othergroup->id, 'duedate' => null, 'cutoffdate' => self::DUE + DAYSECS * 30]);
        $othersubmission = (object) ['userid' => 0, 'groupid' => $othergroup->id];
        $this->assertSame(self::DUE, due_date_resolver::for_submission($assign, $othersubmission)->duedate);
    }

    /**
     * Default group (groupid 0): the base due date; its members are the users without a submission group.
     */
    public function test_default_group(): void {
        $assign = $this->create_assign(['teamsubmission' => 1]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $othergroup = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $grouped = $this->student();
        $ungrouped = $this->student();
        $twogroups = $this->student();
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $grouped]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $twogroups]);
        $this->getDataGenerator()->create_group_member(['groupid' => $othergroup->id, 'userid' => $twogroups]);
        // A teacher (no mod/assign:submit) is never a member.
        $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        // A member's override does not move the default group's due date.
        $this->override($assign, ['userid' => $ungrouped, 'duedate' => self::DUE + 700]);
        $assign = $this->fresh($assign);

        $expected = [min($ungrouped, $twogroups), max($ungrouped, $twogroups)];
        $this->assertSame($expected, due_date_resolver::team_member_ids($assign, 0));
        $this->assertSame([$grouped], due_date_resolver::team_member_ids($assign, $group->id));

        $result = due_date_resolver::for_submission($assign, (object) ['userid' => 0, 'groupid' => 0]);
        $this->assertSame(self::DUE, $result->duedate);
        $this->assertTrue($result->accurate);
        $this->assertTrue($result->team);
        $this->assertSame(0, $result->groupid);
    }

    /**
     * Course-relative dates: the student's own shifted due date, whoever is logged in (decision I-42).
     */
    public function test_course_relative_dates(): void {
        global $CFG;
        $CFG->enablecourserelativedates = 1;
        $coursestart = self::DUE - 10 * DAYSECS;
        $assign = $this->create_assign([], ['relativedatesmode' => 1, 'startdate' => $coursestart]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $this->course->id, 'student', 'manual', $coursestart + 2 * DAYSECS);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $assign = $this->fresh($assign);

        $expected = self::DUE + 2 * DAYSECS;
        $this->setAdminUser();
        $this->assertSame($expected, due_date_resolver::for_user($assign, (int) $student->id));
        $this->setUser($teacher);
        $this->assertSame($expected, due_date_resolver::for_user($this->fresh($assign), (int) $student->id));
        $this->setUser($student);
        $this->assertSame($expected, due_date_resolver::for_user($this->fresh($assign), (int) $student->id));
    }
}
