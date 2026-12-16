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
 * Tests for the local_strathpenalty privacy provider.
 *
 * @package    local_strathpenalty
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_strathpenalty\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_strathpenalty\local\calendar\working_day_calendar;

/**
 * Tests for the privacy provider (DESIGN 11; ticket 17; ticket 13 decision 5).
 *
 * @package    local_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var int Due date: Wednesday 3 February 2027 16:00 Europe/London. */
    private int $due;

    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass Individual assignment instance. */
    private \stdClass $individual;

    /** @var \stdClass Team assignment instance. */
    private \stdClass $team;

    /** @var \stdClass Student with individual records. */
    private \stdClass $student;

    /** @var \stdClass Team member who claimed. */
    private \stdClass $claimant;

    /** @var \stdClass Team member who did not claim. */
    private \stdClass $member;

    /** @var \stdClass Teacher who granted and revoked. */
    private \stdClass $teacher;

    /** @var \stdClass A user with no data. */
    private \stdClass $other;

    /** @var array<string, \stdClass> Fixture excircs rows by name. */
    private array $records = [];

    /** @var \stdClass The group. */
    private \stdClass $group;

    /**
     * London time and the fixtures.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/London', 'Europe/London');
        working_day_calendar::reset_cache();
        $this->due = (new \DateTimeImmutable('2027-02-03 16:00', new \DateTimeZone('Europe/London')))->getTimestamp();
        $this->create_fixtures();
    }

    /**
     * Fixtures: an individual assignment with an active claim, a lapsed claim (older due date) and a revoked grant for
     * one student; a team assignment with a team claim by one member; a snapshot for the student.
     *
     * @return void
     */
    private function create_fixtures(): void {
        $generator = $this->getDataGenerator();
        $plugingenerator = $generator->get_plugin_generator('local_strathpenalty');
        $this->course = $generator->create_course();
        $this->student = $generator->create_and_enrol($this->course, 'student');
        $this->claimant = $generator->create_and_enrol($this->course, 'student');
        $this->member = $generator->create_and_enrol($this->course, 'student');
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->other = $generator->create_and_enrol($this->course, 'student');
        $this->group = $generator->create_group(['courseid' => $this->course->id]);
        $generator->create_group_member(['groupid' => $this->group->id, 'userid' => $this->claimant->id]);
        $generator->create_group_member(['groupid' => $this->group->id, 'userid' => $this->member->id]);

        $this->individual = $generator->create_module('assign', [
            'course' => $this->course->id,
            'duedate' => $this->due,
            'gradepenalty' => 1,
            'grade' => 100,
        ]);
        $this->team = $generator->create_module('assign', [
            'course' => $this->course->id,
            'duedate' => $this->due,
            'gradepenalty' => 1,
            'grade' => 100,
            'teamsubmission' => 1,
        ]);

        $submission = $this->submit((int) $this->individual->id, (int) $this->student->id, 0);
        $category = $plugingenerator->create_category(['name' => 'Illness']);
        $this->records['active'] = $plugingenerator->create_excircs([
            'submissionid' => $submission->id,
            'duedate' => $this->due,
            'categoryid' => $category->id,
        ]);
        $this->records['lapsed'] = $plugingenerator->create_excircs([
            'submissionid' => $submission->id,
            'duedate' => $this->due - DAYSECS,
            'categoryid' => $category->id,
        ]);
        $this->records['revoked'] = $plugingenerator->create_excircs([
            'submissionid' => $submission->id,
            'duedate' => $this->due,
            'source' => 'grant',
            'grantedby' => $this->teacher->id,
            'timegranted' => $this->due + HOURSECS,
            'revokedby' => $this->teacher->id,
            'timerevoked' => $this->due + DAYSECS,
            'usermodified' => $this->teacher->id,
        ]);
        $plugingenerator->create_snapshot([
            'assignid' => $this->individual->id,
            'userid' => $this->student->id,
            'submissionid' => $submission->id,
            'duedate' => $this->due,
            'bandpercentage' => 10,
            'excircsid' => $this->records['active']->id,
        ]);

        $teamsubmission = $this->submit((int) $this->team->id, 0, (int) $this->group->id);
        $this->records['team'] = $plugingenerator->create_excircs([
            'submissionid' => $teamsubmission->id,
            'duedate' => $this->due,
            'claimedby' => $this->claimant->id,
            'categoryid' => $category->id,
            'usermodified' => $this->claimant->id,
        ]);
    }

    /**
     * Insert a submission row.
     *
     * @param int $assignid Assignment id.
     * @param int $userid User (0 for team).
     * @param int $groupid Group (0 for individual).
     * @return \stdClass
     */
    private function submit(int $assignid, int $userid, int $groupid): \stdClass {
        global $DB;
        $submission = (object) [
            'assignment' => $assignid,
            'userid' => $userid,
            'groupid' => $groupid,
            'attemptnumber' => 0,
            'status' => 'submitted',
            'latest' => 1,
            'timecreated' => $this->due + HOURSECS,
            'timemodified' => $this->due + HOURSECS,
        ];
        $submission->id = $DB->insert_record('assign_submission', $submission);
        return $submission;
    }

    /**
     * Module context of an assignment instance.
     *
     * @param \stdClass $instance The instance.
     * @return \context_module
     */
    private function context(\stdClass $instance): \context_module {
        return \context_module::instance($instance->cmid);
    }

    /**
     * The metadata names every table and the message subsystem.
     *
     * @return void
     */
    public function test_get_metadata(): void {
        $collection = provider::get_metadata(new collection('local_strathpenalty'));
        $items = $collection->get_collection();
        $names = array_map(fn($item) => $item->get_name(), $items);
        $this->assertEqualsCanonicalizing([
            'local_strathpenalty_excircs',
            'local_strathpenalty_snapshot',
            'local_strathpenalty_calendar',
            'local_strathpenalty_category',
            'core_message',
        ], $names);
        foreach ($items as $item) {
            if ($item->get_name() === 'local_strathpenalty_excircs') {
                $this->assertCount(16, $item->get_privacy_fields());
            }
            if ($item->get_name() === 'local_strathpenalty_calendar') {
                $this->assertSame(['usermodified', 'timemodified'], array_keys($item->get_privacy_fields()));
            }
        }
    }

    /**
     * Contexts are found for students, team members, staff and settings authors.
     *
     * @return void
     */
    public function test_get_contexts_for_userid(): void {
        $individualcontext = $this->context($this->individual);
        $teamcontext = $this->context($this->team);

        $this->assertEquals(
            [$individualcontext->id],
            provider::get_contexts_for_userid((int) $this->student->id)->get_contextids()
        );
        // The non-claiming member is found through the group.
        $this->assertEquals([$teamcontext->id], provider::get_contexts_for_userid((int) $this->member->id)->get_contextids());
        $this->assertEquals(
            [$teamcontext->id],
            provider::get_contexts_for_userid((int) $this->claimant->id)->get_contextids()
        );
        $this->assertEquals(
            [$individualcontext->id],
            provider::get_contexts_for_userid((int) $this->teacher->id)->get_contextids()
        );
        $this->assertEmpty(provider::get_contexts_for_userid((int) $this->other->id)->get_contextids());

        // Calendar rows (site-wide and course) and categories.
        $plugingenerator = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty');
        $coursecontext = \context_course::instance($this->course->id);
        $plugingenerator->create_calendar_row(['calendardate' => '2027-04-02', 'usermodified' => $this->other->id]);
        $plugingenerator->create_calendar_row(['calendardate' => '2027-04-05', 'contextid' => $coursecontext->id,
            'usermodified' => $this->other->id]);
        $this->assertEqualsCanonicalizing(
            [\context_system::instance()->id, $coursecontext->id],
            provider::get_contexts_for_userid((int) $this->other->id)->get_contextids()
        );

        $author = $this->getDataGenerator()->create_user();
        $plugingenerator->create_category(['usermodified' => $author->id]);
        $this->assertEquals(
            [\context_system::instance()->id],
            provider::get_contexts_for_userid((int) $author->id)->get_contextids()
        );
    }

    /**
     * Users are found in assignment, course and system contexts.
     *
     * @return void
     */
    public function test_get_users_in_context(): void {
        $userlist = new userlist($this->context($this->individual), 'local_strathpenalty');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$this->student->id, $this->teacher->id], $userlist->get_userids());

        $userlist = new userlist($this->context($this->team), 'local_strathpenalty');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$this->claimant->id, $this->member->id], $userlist->get_userids());

        $plugingenerator = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty');
        $coursecontext = \context_course::instance($this->course->id);
        $plugingenerator->create_calendar_row(['calendardate' => '2027-04-02', 'usermodified' => $this->other->id]);
        $plugingenerator->create_calendar_row(['calendardate' => '2027-04-05', 'contextid' => $coursecontext->id,
            'usermodified' => $this->teacher->id]);
        $plugingenerator->create_category(['usermodified' => $this->member->id]);

        $userlist = new userlist(\context_system::instance(), 'local_strathpenalty');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$this->other->id, $this->member->id], $userlist->get_userids());

        $userlist = new userlist($coursecontext, 'local_strathpenalty');
        provider::get_users_in_context($userlist);
        $this->assertEquals([$this->teacher->id], $userlist->get_userids());
    }

    /**
     * A student's export shows their records with states, staff as 'staff', and their snapshots.
     *
     * Pins deviation D13 (students see "staff", never a staff identity).
     *
     * @return void
     */
    public function test_export_student(): void {
        $context = $this->context($this->individual);
        $this->export_context_data_for_user((int) $this->student->id, $context, 'local_strathpenalty');
        $writer = writer::with_context($context);
        $this->assertTrue($writer->has_any_data());

        $data = $writer->get_data([get_string('privacy:path:excircs', 'local_strathpenalty')]);
        $this->assertCount(3, $data->records);
        [$active, $lapsed, $revoked] = $this->records_by_order($data->records);
        $this->assertSame(get_string('privacy:export:state_active', 'local_strathpenalty'), $active->state);
        $this->assertSame('Illness', $active->category);
        $this->assertSame(get_string('privacy:export:source_claim', 'local_strathpenalty'), $active->source);
        $this->assertSame(fullname($this->student), $active->claimedby);
        $this->assertSame(get_string('privacy:export:state_lapsed', 'local_strathpenalty'), $lapsed->state);
        $this->assertSame(get_string('privacy:export:state_revoked', 'local_strathpenalty'), $revoked->state);
        $this->assertSame(get_string('privacy:export:source_grant', 'local_strathpenalty'), $revoked->source);
        $staff = get_string('privacy:staff', 'local_strathpenalty');
        $this->assertSame($staff, $revoked->grantedby);
        $this->assertSame($staff, $revoked->revokedby);
        $this->assertNull($revoked->claimedby);
        $this->assertNull($revoked->category);
        $this->assertNotNull($revoked->timerevoked);
        // Never a staff identity.
        $this->assertStringNotContainsString(fullname($this->teacher), json_encode($data));

        $snapshots = $writer->get_data([get_string('privacy:path:snapshots', 'local_strathpenalty')]);
        $this->assertCount(1, $snapshots->snapshots);
        $this->assertSame(10, $snapshots->snapshots[0]->bandpercentage);
    }

    /**
     * A team member who did not claim sees the team record without the claimant's identity.
     *
     * @return void
     */
    public function test_export_team_member(): void {
        $context = $this->context($this->team);
        $this->export_context_data_for_user((int) $this->member->id, $context, 'local_strathpenalty');
        $data = writer::with_context($context)->get_data([get_string('privacy:path:excircs', 'local_strathpenalty')]);
        $this->assertCount(1, $data->records);
        $this->assertNull($data->records[0]->claimedby);
        $this->assertSame(get_string('privacy:export:state_active', 'local_strathpenalty'), $data->records[0]->state);
        $this->assertStringNotContainsString(fullname($this->claimant), json_encode($data));
    }

    /**
     * A purged team record (claimedby 0) shows the claimant as not known.
     *
     * @return void
     */
    public function test_export_purged_team_record(): void {
        global $DB;
        $DB->set_field('local_strathpenalty_excircs', 'claimedby', 0, ['id' => $this->records['team']->id]);
        $DB->set_field('local_strathpenalty_excircs', 'timepurged', $this->due + DAYSECS, ['id' => $this->records['team']->id]);
        $context = $this->context($this->team);
        $this->export_context_data_for_user((int) $this->claimant->id, $context, 'local_strathpenalty');
        $data = writer::with_context($context)->get_data([get_string('privacy:path:excircs', 'local_strathpenalty')]);
        $this->assertCount(1, $data->records);
        $this->assertSame(get_string('privacy:export:notknown', 'local_strathpenalty'), $data->records[0]->claimedby);
        $this->assertNotNull($data->records[0]->timepurged);
    }

    /**
     * A teacher's export shows the records they acted on, with staff identities still shown as 'staff'.
     *
     * @return void
     */
    public function test_export_staff(): void {
        $context = $this->context($this->individual);
        $this->export_context_data_for_user((int) $this->teacher->id, $context, 'local_strathpenalty');
        $writer = writer::with_context($context);
        $data = $writer->get_data([get_string('privacy:path:excircs', 'local_strathpenalty')]);
        $this->assertCount(1, $data->records);
        $this->assertSame(get_string('privacy:staff', 'local_strathpenalty'), $data->records[0]->grantedby);
        $this->assertSame(get_string('yes'), $data->records[0]->yougranted);
        $this->assertSame(get_string('yes'), $data->records[0]->yourevoked);
        $this->assertEmpty($writer->get_data([get_string('privacy:path:snapshots', 'local_strathpenalty')]));
    }

    /**
     * Calendar dates and categories a user changed are exported in their contexts.
     *
     * @return void
     */
    public function test_export_changes(): void {
        $plugingenerator = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty');
        $plugingenerator->create_calendar_row(['calendardate' => '2027-04-02', 'label' => 'Good Friday',
            'usermodified' => $this->other->id]);
        $plugingenerator->create_category(['name' => 'Bereavement', 'usermodified' => $this->other->id]);
        $system = \context_system::instance();
        $this->export_context_data_for_user((int) $this->other->id, $system, 'local_strathpenalty');
        $data = writer::with_context($system)->get_data([get_string('privacy:path:changes', 'local_strathpenalty')]);
        $this->assertCount(1, $data->calendardates);
        $this->assertSame('2027-04-02', $data->calendardates[0]->date);
        $this->assertSame('Good Friday', $data->calendardates[0]->label);
        $this->assertCount(1, $data->categories);
        $this->assertSame('Bereavement', $data->categories[0]->name);
    }

    /**
     * Deleting everything in an assignment context removes its records and snapshots only.
     *
     * @return void
     */
    public function test_delete_data_for_all_users_in_module_context(): void {
        global $DB;
        provider::delete_data_for_all_users_in_context($this->context($this->individual));
        $this->assertSame(0, $DB->count_records('local_strathpenalty_excircs', ['assignid' => $this->individual->id]));
        $this->assertSame(0, $DB->count_records('local_strathpenalty_snapshot', ['assignid' => $this->individual->id]));
        $this->assertSame(1, $DB->count_records('local_strathpenalty_excircs', ['assignid' => $this->team->id]));
    }

    /**
     * Deleting everything in the system context scrubs the authors of settings, never the settings.
     *
     * @return void
     */
    public function test_delete_data_for_all_users_in_system_context(): void {
        global $DB;
        $plugingenerator = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty');
        $row = $plugingenerator->create_calendar_row(['calendardate' => '2027-04-02', 'usermodified' => $this->other->id]);
        $courserow = $plugingenerator->create_calendar_row(['calendardate' => '2027-04-05',
            'contextid' => \context_course::instance($this->course->id)->id, 'usermodified' => $this->other->id]);
        $category = $plugingenerator->create_category(['usermodified' => $this->other->id]);

        provider::delete_data_for_all_users_in_context(\context_system::instance());

        $this->assertEquals(0, $DB->get_field('local_strathpenalty_calendar', 'usermodified', ['id' => $row->id]));
        $this->assertEquals(0, $DB->get_field('local_strathpenalty_category', 'usermodified', ['id' => $category->id]));
        // Rows in other contexts are untouched.
        $this->assertEquals($this->other->id, $DB->get_field(
            'local_strathpenalty_calendar',
            'usermodified',
            ['id' => $courserow->id]
        ));
        $this->assertSame(2, $DB->count_records('local_strathpenalty_calendar'));
    }

    /**
     * Deleting a student's data removes their snapshots and individual records.
     *
     * @return void
     */
    public function test_delete_data_for_user_student(): void {
        global $DB;
        $context = $this->context($this->individual);
        provider::delete_data_for_user(new approved_contextlist($this->student, 'local_strathpenalty', [$context->id]));
        $this->assertSame(0, $DB->count_records('local_strathpenalty_excircs', ['assignid' => $this->individual->id]));
        $this->assertSame(0, $DB->count_records('local_strathpenalty_snapshot', ['userid' => $this->student->id]));
        $this->assertSame(1, $DB->count_records('local_strathpenalty_excircs', ['assignid' => $this->team->id]));
    }

    /**
     * Deleting a team member's data keeps the team record and scrubs their identity from it.
     *
     * @return void
     */
    public function test_delete_data_for_user_team_keep_and_scrub(): void {
        global $DB;
        $context = $this->context($this->team);
        provider::delete_data_for_user(new approved_contextlist($this->claimant, 'local_strathpenalty', [$context->id]));
        $row = $DB->get_record('local_strathpenalty_excircs', ['id' => $this->records['team']->id], '*', MUST_EXIST);
        $this->assertEquals(0, $row->claimedby);
        $this->assertEquals(0, $row->usermodified);
        $this->assertEquals($this->group->id, $row->groupid);
        $this->assertEquals($this->due, $row->duedate);
    }

    /**
     * Deleting a teacher's data scrubs them from the records they acted on and keeps the records.
     *
     * @return void
     */
    public function test_delete_data_for_user_staff(): void {
        global $DB;
        $context = $this->context($this->individual);
        provider::delete_data_for_user(new approved_contextlist($this->teacher, 'local_strathpenalty', [$context->id]));
        $row = $DB->get_record('local_strathpenalty_excircs', ['id' => $this->records['revoked']->id], '*', MUST_EXIST);
        $this->assertEquals(0, $row->grantedby);
        $this->assertEquals(0, $row->revokedby);
        $this->assertEquals(0, $row->usermodified);
        $this->assertNotNull($row->timerevoked);
        $this->assertSame(3, $DB->count_records('local_strathpenalty_excircs', ['assignid' => $this->individual->id]));
    }

    /**
     * Deleting several users in one context.
     *
     * @return void
     */
    public function test_delete_data_for_users(): void {
        global $DB;
        $context = $this->context($this->individual);
        provider::delete_data_for_users(new approved_userlist(
            $context,
            'local_strathpenalty',
            [$this->student->id, $this->teacher->id]
        ));
        $this->assertSame(0, $DB->count_records('local_strathpenalty_excircs', ['assignid' => $this->individual->id]));
        $this->assertSame(0, $DB->count_records('local_strathpenalty_snapshot', ['assignid' => $this->individual->id]));

        $teamcontext = $this->context($this->team);
        provider::delete_data_for_users(new approved_userlist($teamcontext, 'local_strathpenalty', [$this->member->id]));
        $row = $DB->get_record('local_strathpenalty_excircs', ['id' => $this->records['team']->id], '*', MUST_EXIST);
        // The other member's claim is untouched.
        $this->assertEquals($this->claimant->id, $row->claimedby);
    }

    /**
     * Deleting a user's data in the system and course contexts scrubs calendar and category authors.
     *
     * @return void
     */
    public function test_calendar_and_category_scrub(): void {
        global $DB;
        $plugingenerator = $this->getDataGenerator()->get_plugin_generator('local_strathpenalty');
        $coursecontext = \context_course::instance($this->course->id);
        $siterow = $plugingenerator->create_calendar_row(['calendardate' => '2027-04-02', 'usermodified' => $this->other->id]);
        $courserow = $plugingenerator->create_calendar_row(['calendardate' => '2027-04-05', 'contextid' => $coursecontext->id,
            'usermodified' => $this->other->id]);
        $teacherrow = $plugingenerator->create_calendar_row(['calendardate' => '2027-04-06', 'contextid' => $coursecontext->id,
            'usermodified' => $this->teacher->id]);
        $category = $plugingenerator->create_category(['usermodified' => $this->other->id]);

        provider::delete_data_for_user(new approved_contextlist(
            $this->other,
            'local_strathpenalty',
            [\context_system::instance()->id, $coursecontext->id]
        ));

        $this->assertEquals(0, $DB->get_field('local_strathpenalty_calendar', 'usermodified', ['id' => $siterow->id]));
        $this->assertEquals(0, $DB->get_field('local_strathpenalty_calendar', 'usermodified', ['id' => $courserow->id]));
        $this->assertEquals($this->teacher->id, $DB->get_field(
            'local_strathpenalty_calendar',
            'usermodified',
            ['id' => $teacherrow->id]
        ));
        $this->assertEquals(0, $DB->get_field('local_strathpenalty_category', 'usermodified', ['id' => $category->id]));
        $this->assertSame(3, $DB->count_records('local_strathpenalty_calendar'));

        provider::delete_data_for_users(new approved_userlist($coursecontext, 'local_strathpenalty', [$this->teacher->id]));
        $this->assertEquals(0, $DB->get_field('local_strathpenalty_calendar', 'usermodified', ['id' => $teacherrow->id]));
    }

    /**
     * Exported records in fixture order (active, lapsed, revoked), matched on state and source.
     *
     * @param array $records Exported records.
     * @return array
     */
    private function records_by_order(array $records): array {
        $states = [
            get_string('privacy:export:state_active', 'local_strathpenalty') => 0,
            get_string('privacy:export:state_lapsed', 'local_strathpenalty') => 1,
            get_string('privacy:export:state_revoked', 'local_strathpenalty') => 2,
        ];
        $ordered = [];
        foreach ($records as $record) {
            $ordered[$states[$record->state]] = $record;
        }
        ksort($ordered);
        return array_values($ordered);
    }
}
