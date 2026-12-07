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
require_once($CFG->dirroot . '/mod/assign/feedback/offline/importgradeslib.php');
require_once($CFG->libdir . '/csvlib.class.php');

/**
 * Tests for the grading_worksheet_imported event.
 *
 * @package    assignfeedback_offline
 * @category   test
 * @copyright  2026 Michael Hughes
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(grading_worksheet_imported::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\assign_feedback_offline::class)]
final class grading_worksheet_imported_test extends \advanced_testcase {
    use \mod_assign_test_generator;

    /**
     * Test that importing a worksheet logs one summary event alongside the per-student grade events.
     */
    public function test_import_triggers_event(): void {
        global $PAGE, $USER;

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student1 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $student2 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $assign = $this->create_instance($course, [
            'assignfeedback_offline_enabled' => 1,
            'grade' => 100,
        ]);
        $this->setUser($teacher);

        // Build a minimal worksheet that grades both students.
        $rows = [
            [get_string('recordid', 'assign'), get_string('gradenoun'), get_string('lastmodifiedgrade', 'assign')],
            [get_string('hiddenuser', 'assign') . $assign->get_uniqueid_for_user($student1->id), '50', '-'],
            [get_string('hiddenuser', 'assign') . $assign->get_uniqueid_for_user($student2->id), '75', '-'],
        ];
        $csv = implode("\n", array_map(fn(array $row): string => '"' . implode('","', $row) . '"', $rows));

        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => 'worksheet.csv',
        ], $csv);
        $importid = \csv_import_reader::get_new_iid('assignfeedback_offline');

        // The import renders a results page, so the page needs setting up.
        $PAGE->set_url(new \moodle_url('/mod/assign/view.php', ['id' => $assign->get_course_module()->id]));
        $PAGE->set_cm($assign->get_course_module());

        $_POST['sesskey'] = sesskey();
        $plugin = $assign->get_feedback_plugin_by_type('offline');

        $sink = $this->redirectEvents();
        $plugin->process_import_grades($draftid, $importid, true);
        $events = $sink->get_events();
        $sink->close();

        $graded = array_filter($events, fn($event) => $event instanceof \mod_assign\event\submission_graded);
        $this->assertCount(2, $graded);

        $imported = array_values(array_filter($events, fn($event) => $event instanceof grading_worksheet_imported));
        $this->assertCount(1, $imported);
        $event = $imported[0];
        $this->assertEquals($assign->get_context(), $event->get_context());
        $this->assertEquals($assign->get_instance()->id, $event->objectid);
        $this->assertEquals($teacher->id, $event->userid);
        $this->assertEquals('u', $event->crud);
        $this->assertEquals(\core\event\base::LEVEL_TEACHING, $event->edulevel);
        $this->assertSame(2, $event->other['gradeupdates']);
        $this->assertSame(0, $event->other['markupdates']);
        $this->assertSame(0, $event->other['feedbackupdates']);
        $this->assertTrue($event->other['ignoremodified']);
        $this->assertStringContainsString('updated 2 grade(s)', $event->get_description());
        $this->assertEventContextNotUsed($event);

        // The summary is logged after the changes it summarises.
        $this->assertGreaterThan(array_key_last($graded), array_search($event, $events, true));
    }

    /**
     * Test that the event cannot be created without the update counts.
     */
    public function test_counts_required(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->create_instance($course);

        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage('gradeupdates');
        grading_worksheet_imported::create([
            'context' => $assign->get_context(),
            'objectid' => $assign->get_instance()->id,
        ]);
    }
}
