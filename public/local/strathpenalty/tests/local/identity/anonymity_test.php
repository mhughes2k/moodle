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

namespace local_strathpenalty\local\identity;

use local_strathpenalty\tests\blind_marking_fixture;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the anonymity rule (ticket 29).
 *
 * Pins deviation L28 (identities hidden on blind-marked assignments as in the grading table).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(anonymity::class)]
final class anonymity_test extends \advanced_testcase {
    use blind_marking_fixture;

    /** @var \stdClass The course. */
    private \stdClass $course;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->set_up_blind_roles();
        $this->course = $this->getDataGenerator()->create_course();
    }

    /**
     * Create an assignment and return its course module.
     *
     * @param array $settings Assignment settings.
     * @return \cm_info
     */
    private function create_assign(array $settings = []): \cm_info {
        $instance = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id] + $settings);
        return get_fast_modinfo($this->course->id)->get_cm($instance->cmid);
    }

    /**
     * A teacher (Prohibit) never sees identities on a blind assignment until they are revealed.
     */
    public function test_teacher_hidden_until_revealed(): void {
        $cm = $this->create_assign(['blindmarking' => 1]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');

        $this->assertTrue(anonymity::hides_identity($cm, (int) $teacher->id));
        $this->assertTrue(anonymity::hides_identity_for_assign((int) $cm->instance, (int) $teacher->id));

        $this->reveal_identities((int) $cm->instance);
        $this->assertFalse(anonymity::hides_identity($cm, (int) $teacher->id));
    }

    /**
     * Assignments without blind marking never hide identities.
     */
    public function test_not_blind(): void {
        $cm = $this->create_assign(['blindmarking' => 0]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->assertFalse(anonymity::hides_identity($cm, (int) $teacher->id));
        $this->assertSame([], anonymity::hidden_assign_ids((int) $teacher->id));
    }

    /**
     * A user with both roles is blind by default (the Prohibit wins) and sees identities after switching role.
     */
    public function test_dual_role_hidden_by_default_and_shown_after_switch(): void {
        $cm = $this->create_assign(['blindmarking' => 1]);
        $dual = $this->create_dual_role_user($this->course);

        $this->setUser($dual);
        $this->assertTrue(anonymity::hides_identity($cm));
        $this->assertSame([(int) $cm->instance], anonymity::hidden_assign_ids());

        $this->switch_to_class_administrator($dual, $this->course);
        $this->assertFalse(anonymity::hides_identity($cm));
        $this->assertSame([], anonymity::hidden_assign_ids());
    }

    /**
     * Holding the class administrator role alone shows identities; so does a site admin.
     */
    public function test_capability_holder_sees_identities(): void {
        $cm = $this->create_assign(['blindmarking' => 1]);
        $classadmin = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($classadmin->id, $this->course->id, 'classadmin');

        $this->assertFalse(anonymity::hides_identity($cm, (int) $classadmin->id));
        $this->assertFalse(anonymity::hides_identity($cm, (int) get_admin()->id));
    }

    /**
     * This plugin's capabilities and a system manager role do not reveal identities to a teacher in the course.
     */
    public function test_no_shortcut_through_report_capabilities(): void {
        global $DB;
        $cm = $this->create_assign(['blindmarking' => 1]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $managerroleid = (int) $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
        role_assign($managerroleid, $teacher->id, \context_system::instance()->id);
        accesslib_clear_all_caches_for_unit_testing();

        $this->assertTrue(has_capability('local/strathpenalty:viewalllatesubmissionreports', \context_system::instance(),
            $teacher));
        $this->assertTrue(anonymity::hides_identity($cm, (int) $teacher->id));
    }

    /**
     * Other modules have no blind marking, so they never hide identities.
     */
    public function test_other_modules_never_hide(): void {
        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $this->course->id]);
        $cm = get_fast_modinfo($this->course->id)->get_cm($forum->cmid);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->assertFalse(anonymity::hides_identity($cm, (int) $teacher->id));
    }

    /**
     * The label is core's participant number for the assignment.
     */
    public function test_anonymous_label(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $cm = $this->create_assign(['blindmarking' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $label = anonymity::anonymous_label($cm, (int) $student->id);
        $this->assertSame(
            get_string('hiddenuser', 'assign') . \assign::get_uniqueid_for_user_static((int) $cm->instance, (int) $student->id),
            $label
        );
        $this->assertStringNotContainsString(fullname($student), $label);
    }

    /**
     * Hidden assignment ids can be limited to some courses.
     */
    public function test_hidden_assign_ids_by_course(): void {
        $cm = $this->create_assign(['blindmarking' => 1]);
        $othercourse = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_module('assign', ['course' => $othercourse->id, 'blindmarking' => 1]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->getDataGenerator()->enrol_user($teacher->id, $othercourse->id, 'editingteacher');

        $this->assertEqualsCanonicalizing([(int) $cm->instance, (int) $other->id],
            anonymity::hidden_assign_ids((int) $teacher->id));
        $this->assertSame([(int) $cm->instance], anonymity::hidden_assign_ids((int) $teacher->id, [(int) $this->course->id]));
        $this->assertSame([], anonymity::hidden_assign_ids((int) $teacher->id, []));
    }
}
