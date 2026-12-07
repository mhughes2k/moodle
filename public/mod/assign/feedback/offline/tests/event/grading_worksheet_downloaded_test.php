<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace assignfeedback_offline\event;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/tests/generator.php');

/**
 * Tests for the grading_worksheet_downloaded event.
 *
 * download_grades() streams the worksheet and ends the script, so the event
 * is tested directly rather than by calling it.
 *
 * @package    assignfeedback_offline
 * @category   test
 * @copyright  2026 Michael Hughes
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(grading_worksheet_downloaded::class)]
final class grading_worksheet_downloaded_test extends \advanced_testcase {
    use \mod_assign_test_generator;

    /**
     * Test the event data for all participants and for a single group.
     *
     * @param bool $usegroup Whether the worksheet is limited to a group
     */
    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    public function test_event_data(bool $usegroup): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $groupid = $usegroup ? (int) $this->getDataGenerator()->create_group(['courseid' => $course->id])->id : 0;
        $assign = $this->create_instance($course, ['assignfeedback_offline_enabled' => 1]);
        $this->setUser($teacher);

        $sink = $this->redirectEvents();
        grading_worksheet_downloaded::create_from_assign($assign, $groupid)->trigger();
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertInstanceOf(grading_worksheet_downloaded::class, $event);
        $this->assertEquals($assign->get_context(), $event->get_context());
        $this->assertEquals($assign->get_instance()->id, $event->objectid);
        $this->assertEquals($teacher->id, $event->userid);
        $this->assertEquals('r', $event->crud);
        $this->assertEquals(\core\event\base::LEVEL_TEACHING, $event->edulevel);
        $this->assertSame($groupid, $event->other['groupid']);
        $this->assertEquals(
            new \moodle_url('/mod/assign/view.php', ['id' => $assign->get_course_module()->id, 'action' => 'grading']),
            $event->get_url(),
        );
        $this->assertSame($usegroup, str_contains($event->get_description(), "group with id '{$groupid}'"));
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Test that the event cannot be created without a group id.
     */
    public function test_groupid_required(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->create_instance($course);

        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage('groupid');
        grading_worksheet_downloaded::create([
            'context' => $assign->get_context(),
            'objectid' => $assign->get_instance()->id,
        ]);
    }
}
