@report @report_strathpenalty @local_strathpenalty_suite
Feature: Late submissions are reported per course and, for managers, across courses for a student
  In order to see late submissions beyond one assignment
  As a teacher or a manager
  I need a course late submissions report, and a cross-course view from the profile for site managers (T11, T13, D3, L16)

  Background:
    Given the following config values are set as admin:
      | name                         | value         | plugin      |
      | gradepenalty_enabledmodules  | assign        |             |
      | gradepenalty_enabled_plugins | strathpenalty | core_grades |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
      | Course 2 | C2        |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | Student   | One      |
      | teacher1 | Teacher   | One      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | student1 | C2     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | name  | course | duedate      | gradepenalty | assignsubmission_onlinetext_enabled | grade | gradepass |
      | assign   | Essay | C1     | ##-3 hours## | 1            | 1                                   | 100   | 40        |
      | assign   | Paper | C2     | ##-3 hours## | 1            | 1                                   | 100   | 40        |
    And the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted    |
      | Essay  | student1 | ##-2 hours## |
      | Paper  | student1 | ##-2 hours## |

  Scenario: A teacher opens the course late submissions report from course reports
    Given I am on the "Course 1" "course" page logged in as "teacher1"
    When I navigate to "Reports" in current page administration
    And I click on "Late submissions" "link"
    Then I should see "Late submissions: Course 1"
    And I should see "Essay" in the "Student One" "table_row"
    And I should not see "Paper"

  Scenario: A teacher has no cross-course view in the profile
    When I am on the "student1" "user > profile" page logged in as "teacher1"
    Then "Late submissions" "link" should not exist

  Scenario: A site manager sees a student's late submissions across courses from the profile
    Given I am on the "student1" "user > profile" page logged in as "admin"
    When I follow "Late submissions"
    Then I should see "Late submissions: Student One"
    And I should see "Essay"
    And I should see "Paper"
