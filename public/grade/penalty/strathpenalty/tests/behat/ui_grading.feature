@gradepenalty @gradepenalty_strathpenalty @local_strathpenalty_suite @mod_assign @javascript
Feature: Grading a late submission in the grader UI applies the Strathclyde penalty
  In order to mark late work fairly
  As a teacher
  I need the late penalty applied when I grade through the assignment grader, and my gradebook override to win

  Background:
    Given the following config values are set as admin:
      | name                         | value         | plugin      |
      | gradepenalty_enabledmodules  | assign        |             |
      | gradepenalty_enabled_plugins | strathpenalty | core_grades |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |
      | teacher1 | Teacher   | One      | teacher1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | name  | course | duedate      | gradepenalty | assignsubmission_onlinetext_enabled | submissiondrafts | grade | gradepass |
      | assign   | Essay | C1     | ##-3 hours## | 1            | 1                                   | 0                | 100   | 40        |
    And the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted    |
      | Essay  | student1 | ##-2 hours## |

  Scenario: Grading a submission two hours late deducts 10% of the maximum grade
    Given I am on the "Essay" "assign activity" page logged in as "teacher1"
    And I change window size to "large"
    And I go to "Student One" "Essay" activity advanced grading page
    When I set the field "Grade out of 100" to "90"
    And I set the field "Notify student" to "0"
    And I press "Save changes"
    Then the "data-bs-original-title" attribute of ".penalty-indicator-icon" "css_element" should contain "Late penalty applied -10.00 marks"
    And I follow "View all submissions"
    And "Student One" row "Grade" column of "submissions" table should contain "90.00"
    And "Student One" row "Final grade" column of "submissions" table should contain "80.00"

  Scenario: A teacher override in the gradebook wins over the late penalty
    Given the following "local_strathpenalty > grades" exist:
      | assign | user     | grade | grader   |
      | Essay  | student1 | 90    | teacher1 |
    And I am on the "Course 1" "grades > Grader report > View" page logged in as "teacher1"
    And the following should exist in the "user-grades" table:
      | -1-         | -2-                  | -3- |
      | Student One | student1@example.com | 80  |
    When I turn editing mode on
    And I set the following fields to these values:
      | Student One Essay grade | 95 |
    And I click on "Save changes" "button"
    And I turn editing mode off
    Then the following should exist in the "user-grades" table:
      | -1-         | -2-                  | -3- |
      | Student One | student1@example.com | 95  |
    And ".penalty-indicator-icon" "css_element" should not exist
