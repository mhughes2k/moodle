@report @report_strathpenalty @local_strathpenalty_suite
Feature: Teachers see the late submissions for an assignment and grant exceptional circumstances
  In order to review late penalties and record exceptional circumstances
  As a teacher
  I need a late submissions report for each assignment with grant and revoke actions (T12, T13, T14)

  Background:
    Given the following config values are set as admin:
      | name                         | value         | plugin      |
      | gradepenalty_enabledmodules  | assign        |             |
      | gradepenalty_enabled_plugins | strathpenalty | core_grades |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | Student   | One      |
      | student2 | Student   | Two      |
      | teacher1 | Teacher   | One      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "local_strathpenalty > categories" exist:
      | name      |
      | IT issues |
    And the following "activities" exist:
      | activity | name  | course | duedate      | gradepenalty | assignsubmission_onlinetext_enabled | grade | gradepass |
      | assign   | Essay | C1     | ##-3 hours## | 1            | 1                                   | 100   | 40        |
    And the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted    |
      | Essay  | student1 | ##-2 hours## |
      | Essay  | student2 | ##-4 hours## |

  Scenario: The activity navigation leads to the late submissions report
    Given I am on the "Essay" "assign activity" page logged in as "teacher1"
    When I navigate to "Late submissions" in current page administration
    Then I should see "Late submissions: Essay"
    And I should see "10% penalty" in the "Student One" "table_row"
    And I should see "No penalty" in the "Student Two" "table_row"

  Scenario: A teacher grants exceptional circumstances with a category and then revokes them
    Given I am on the "Essay" "assign activity" page logged in as "teacher1"
    And I navigate to "Late submissions" in current page administration
    When I press "Grant exceptional circumstances" action in the "Student One" report row
    And I should see "Grant exceptional circumstances to Student One?"
    And I set the field "Category (optional)" to "IT issues"
    And I press "Grant exceptional circumstances"
    Then I should see "Exceptional circumstances granted to Student One."
    And I should see "Granted by Teacher One" in the "Student One" "table_row"
    And I should see "Category: IT issues" in the "Student One" "table_row"
    And I should see "No penalty" in the "Student One" "table_row"
    And I press "Revoke exceptional circumstances" action in the "Student One" report row
    And I should see "Revoke the exceptional circumstances recorded for Student One?"
    And I press "Revoke exceptional circumstances"
    And I should see "Exceptional circumstances revoked for Student One."
    And I should see "Revoked by Teacher One" in the "Student One" "table_row"
    And I should see "10% penalty" in the "Student One" "table_row"

  Scenario: Granting exceptional circumstances that would not change the penalty shows a notice
    Given I am on the "Essay" "assign activity" page logged in as "teacher1"
    And I navigate to "Late submissions" in current page administration
    When I press "Grant exceptional circumstances" action in the "Student Two" report row
    Then I should see "These exceptional circumstances would not change the current penalty. You can still record them."
    And I press "Grant exceptional circumstances"
    And I should see "Exceptional circumstances granted to Student Two."
