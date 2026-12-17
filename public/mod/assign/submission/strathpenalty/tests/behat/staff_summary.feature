@assignsubmission @assignsubmission_strathpenalty @local_strathpenalty_suite @mod_assign
Feature: Teachers see a late penalty summary while grading
  In order to grade late work fairly
  As a teacher
  I need to see each submission's late penalty status in the grading table and grading panel (T1, T4)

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
      | activity | name  | course | duedate      | gradepenalty | assignsubmission_onlinetext_enabled | grade | gradepass | submissiondrafts |
      | assign   | Essay | C1     | ##-3 hours## | 1            | 1                                   | 100   | 40        | 0                |
    And the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted    |
      | Essay  | student1 | ##-2 hours## |

  Scenario: The grading table shows the band and who granted exceptional circumstances
    Given the following "local_strathpenalty > exceptional circumstances" exist:
      | assign | user     | source | category  | granter  |
      | Essay  | student1 | grant  | IT issues | teacher1 |
    When I am on the "Essay" "assign activity" page logged in as "teacher1"
    And I follow "Submissions"
    Then I should see "granted by Teacher One" in the "Student One" "table_row"
    And "[data-region='strathpenalty-staff-summary']" "css_element" should exist

  Scenario: The grading table shows the late band
    When I am on the "Essay" "assign activity" page logged in as "teacher1"
    And I follow "Submissions"
    Then I should see "10% penalty" in the "Student One" "table_row"

  @javascript
  Scenario: The grading panel shows the late band
    Given I am on the "Essay" "assign activity" page logged in as "teacher1"
    And I change window size to "large"
    When I go to "Student One" "Essay" activity advanced grading page
    Then I should see "10% penalty" in the "[data-region='strathpenalty-staff-summary']" "css_element"
