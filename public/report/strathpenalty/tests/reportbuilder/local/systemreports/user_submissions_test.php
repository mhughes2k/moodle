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

namespace report_strathpenalty\reportbuilder\local\systemreports;

use core_reportbuilder\exception\report_access_exception;
use core_reportbuilder\system_report_factory;
use report_strathpenalty\tests\report_fixture;

/**
 * Tests for the cross-course view of one user's submissions.
 *
 * @package    report_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(user_submissions::class)]
final class user_submissions_test extends \advanced_testcase {
    use report_fixture;

    /**
     * Enable penalties.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->enable_penalties();
    }

    /**
     * Render the user view.
     *
     * @param int $userid The user shown.
     * @return string HTML.
     */
    private function render_report(int $userid): string {
        global $PAGE;
        $PAGE->set_url('/report/strathpenalty/user.php', ['userid' => $userid]);
        return system_report_factory::create(
            user_submissions::class,
            \context_system::instance(),
            '',
            '',
            0,
            ['userid' => $userid]
        )->output();
    }

    /**
     * Only holders of viewalllatesubmissionreports at system level can open the user view.
     *
     * Pins deviation D3 (the cross-course view is behind a system capability).
     *
     * @return void
     */
    public function test_requires_system_capability(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student');

        $this->setUser($teacher);
        $this->expectException(report_access_exception::class);
        $this->render_report((int) $student->id);
    }

    /**
     * Rows are the user's possibly-late submitted attempts across courses, on penalty-enabled assignments only.
     *
     * @return void
     */
    public function test_rows_across_courses(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['fullname' => 'First course']);
        $othercourse = $generator->create_course(['fullname' => 'Second course']);
        $student = $generator->create_and_enrol($course, 'student');
        $generator->enrol_user($student->id, $othercourse->id, 'student');
        $otherstudent = $generator->create_and_enrol($course, 'student');
        $manager = $generator->create_user();
        $generator->role_assign('manager', $manager->id, \context_system::instance()->id);

        $late = $this->create_penalty_assignment($course, ['name' => 'Late essay']);
        $ontime = $this->create_penalty_assignment($course, ['name' => 'Prompt essay']);
        $off = $this->create_penalty_assignment($course, ['name' => 'Unpenalised essay', 'gradepenalty' => 0]);
        $elsewhere = $this->create_penalty_assignment($othercourse, ['name' => 'Remote essay']);
        $others = $this->create_penalty_assignment($course, ['name' => 'Other student essay']);
        $this->submit($late, $student->id, self::$due + DAYSECS);
        $this->submit($ontime, $student->id, self::$due - HOURSECS);
        $this->submit($off, $student->id, self::$due + DAYSECS);
        $this->submit($elsewhere, $student->id, self::$due + DAYSECS);
        $this->submit($others, $otherstudent->id, self::$due + DAYSECS);

        $this->setUser($manager);
        $html = $this->render_report((int) $student->id);
        $this->assertStringContainsString('Late essay', $html);
        $this->assertStringContainsString('Remote essay', $html);
        $this->assertStringContainsString('First course', $html);
        $this->assertStringContainsString('Second course', $html);
        $this->assertStringNotContainsString('Prompt essay', $html);
        $this->assertStringNotContainsString('Unpenalised essay', $html);
        $this->assertStringNotContainsString('Other student essay', $html);
    }
}
