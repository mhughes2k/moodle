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

namespace report_strathpenalty;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/report/strathpenalty/lib.php');

/**
 * Tests for report_strathpenalty lib.php callbacks.
 *
 * @package    report_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('report_strathpenalty_myprofile_navigation')]
#[\PHPUnit\Framework\Attributes\CoversFunction('report_strathpenalty_extend_navigation_course')]
#[\PHPUnit\Framework\Attributes\CoversFunction('report_strathpenalty_extend_navigation_module')]
final class lib_test extends \advanced_testcase {
    /**
     * Run the profile callback and return the node keys it added.
     *
     * @param \stdClass $user The profile owner.
     * @return array
     */
    private function profile_nodes(\stdClass $user): array {
        $tree = new \core_user\output\myprofile\tree();
        report_strathpenalty_myprofile_navigation($tree, $user, false, null);
        $nodes = (new \ReflectionObject($tree))->getProperty('nodes');
        return $nodes->getValue($tree);
    }

    /**
     * The cross-course view is linked from a user's profile only for holders of the system capability.
     *
     * Pins deviation L16 (cross-course view reachable from the profile; ticket 09) and D3 (behind a system capability).
     *
     * @return void
     */
    public function test_myprofile_navigation(): void {
        $this->resetAfterTest();
        $student = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id, \context_system::instance()->id);

        $this->setUser($teacher);
        $this->assertArrayNotHasKey('strathpenalty', $this->profile_nodes($student));

        $this->setUser($manager);
        $nodes = $this->profile_nodes($student);
        $this->assertArrayHasKey('strathpenalty', $nodes);
        $this->assertSame(
            (new \moodle_url('/report/strathpenalty/user.php', ['userid' => $student->id]))->out(false),
            $nodes['strathpenalty']->url->out(false)
        );
    }

    /**
     * Course reports (T11) and assignment navigation (T12) link to the report for holders of the view capability only.
     *
     * @return void
     */
    public function test_extend_navigation(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student');
        $assign = $generator->create_module('assign', ['course' => $course->id]);
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $modinfo = get_fast_modinfo($course);
        $assigncm = $modinfo->get_cm($assign->cmid);
        $forumcm = $modinfo->get_cm($forum->cmid);
        $coursecontext = \context_course::instance($course->id);

        $run = function () use ($course, $coursecontext, $assigncm, $forumcm): array {
            $coursenode = \navigation_node::create('course');
            report_strathpenalty_extend_navigation_course($coursenode, $course, $coursecontext);
            $assignnode = \navigation_node::create('assign');
            report_strathpenalty_extend_navigation_module($assignnode, $assigncm);
            $forumnode = \navigation_node::create('forum');
            report_strathpenalty_extend_navigation_module($forumnode, $forumcm);
            return [
                $coursenode->get('report_strathpenalty', \navigation_node::TYPE_SETTING),
                $assignnode->get('report_strathpenalty', \navigation_node::TYPE_SETTING),
                $forumnode->get('report_strathpenalty', \navigation_node::TYPE_SETTING),
            ];
        };

        $this->setUser($student);
        $this->assertSame([false, false, false], $run());

        $this->setUser($teacher);
        [$coursechild, $assignchild, $forumchild] = $run();
        $this->assertSame(
            (new \moodle_url('/report/strathpenalty/index.php', ['contextid' => $coursecontext->id]))->out(false),
            $coursechild->action->out(false)
        );
        $this->assertSame(
            (new \moodle_url('/report/strathpenalty/index.php', ['contextid' => $assigncm->context->id]))->out(false),
            $assignchild->action->out(false)
        );
        $this->assertFalse($forumchild);
    }
}
