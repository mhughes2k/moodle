@assignfeedback @assignfeedback_strathpenalty @local_strathpenalty_suite @mod_assign
Feature: Students and teachers see the applied late penalty in feedback
  In order to understand a late penalty
  As a student
  I need to see the marks deducted and how they were calculated, but only once my grade is released (F1-F3, T2, T7)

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
    And the following "activities" exist:
      | activity | name    | course | duedate      | gradepenalty | assignsubmission_onlinetext_enabled | grade | gradepass | markingworkflow |
      | assign   | Essay   | C1     | ##-3 hours## | 1            | 1                                   | 100   | 40        | 0               |
      | assign   | Report  | C1     | ##-3 hours## | 1            | 1                                   | 100   | 40        | 1               |
    And the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted    |
      | Essay  | student1 | ##-2 hours## |
      | Report | student1 | ##-2 hours## |

  Scenario: The student sees the marks deducted and the worked sum
    Given the following "local_strathpenalty > grades" exist:
      | assign | user     | grade | grader   |
      | Essay  | student1 | 70    | teacher1 |
    When I am on the "Essay" "assign activity" page logged in as "student1"
    Then I should see "- 10.00 marks" in the "[data-region='strathpenalty-feedback-summary']" "css_element"
    And I follow "See the calculation"
    And I should see "How your late penalty was calculated"
    And "[data-region='strathpenalty-breakdown'] [data-row='markbefore']" "css_element" should exist
    And "[data-region='strathpenalty-breakdown'] [data-row='band']" "css_element" should exist
    And "[data-region='strathpenalty-breakdown'] [data-row='final']" "css_element" should exist

  Scenario: A penalty with no breakdown on record still shows the marks deducted
    Given the following "local_strathpenalty > grades" exist:
      | assign | user     | grade | grader   | withoutsnapshot |
      | Essay  | student1 | 70    | teacher1 | 1               |
    When I am on the "Essay" "assign activity" page logged in as "student1"
    Then I should see "- 10.00 marks" in the "[data-region='strathpenalty-feedback-summary']" "css_element"
    And I follow "See the calculation"
    And I should see "A detailed breakdown of this penalty is not available."
    And "[data-region='strathpenalty-breakdown'] [data-row='band']" "css_element" should not exist

  Scenario: The teacher sees the marks deducted in the grading table
    Given the following "local_strathpenalty > grades" exist:
      | assign | user     | grade | grader   |
      | Essay  | student1 | 70    | teacher1 |
    When I am on the "Essay" "assign activity" page logged in as "teacher1"
    And I follow "Submissions"
    Then I should see "- 10.00 marks" in the "Student One" "table_row"

  Scenario: Nothing is shown before the marking workflow releases the grade
    Given the following "local_strathpenalty > grades" exist:
      | assign | user     | grade | grader   | workflowstate |
      | Report | student1 | 70    | teacher1 | inmarking     |
    When I am on the "Report" "assign activity" page logged in as "student1"
    Then "[data-region='strathpenalty-feedback-summary']" "css_element" should not exist

  Scenario: Nothing is shown while the grade is hidden in the gradebook
    Given the following "local_strathpenalty > grades" exist:
      | assign | user     | grade | grader   | hidden |
      | Essay  | student1 | 70    | teacher1 | 1      |
    When I am on the "Essay" "assign activity" page logged in as "student1"
    Then "[data-region='strathpenalty-feedback-summary']" "css_element" should not exist

  Scenario: A previous attempt keeps its own penalty in feedback (F3)
    Given the following "activities" exist:
      | activity | name     | course | duedate      | gradepenalty | assignsubmission_onlinetext_enabled | grade | gradepass | attemptreopenmethod | maxattempts |
      | assign   | Redo     | C1     | ##-3 hours## | 1            | 1                                   | 100   | 40        | manual              | -1          |
    And the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted    |
      | Redo   | student1 | ##-2 hours## |
    And the following "local_strathpenalty > grades" exist:
      | assign | user     | grade | grader   | addattempt |
      | Redo   | student1 | 70    | teacher1 | 1          |
    And the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted    |
      | Redo   | student1 | ##-1 hours## |
    When I am on the "Redo" "assign activity" page logged in as "student1"
    Then I should see "- 10.00 marks"

  @javascript
  Scenario: Markers of an offline assignment are told to apply late penalties by hand (T7)
    Given the following "activities" exist:
      | activity | name    | course | duedate      | gradepenalty | assignsubmission_onlinetext_enabled | grade | gradepass |
      | assign   | Offline | C1     | ##-3 hours## | 1            | 0                                   | 100   | 40        |
    And I am on the "Offline" "assign activity" page logged in as "teacher1"
    And I change window size to "large"
    When I go to "Student One" "Offline" activity advanced grading page
    Then I should see "This assignment does not accept online submissions, so you will have to calculate any late penalty manually."
