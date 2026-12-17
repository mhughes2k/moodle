@local @local_strathpenalty @local_strathpenalty_suite
Feature: Managers keep the working-day calendar used for late penalties
  In order that closure days do not count against late students
  As an admin or a category manager
  I need to add closure days and see which graded assignments may need their penalties recalculated (I-6)

  Background:
    Given the following "categories" exist:
      | name       | category | idnumber |
      | Category 1 | 0        | CAT1     |
      | Category 2 | 0        | CAT2     |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | CAT1     |
      | Course 2 | C2        | CAT2     |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | Student   | One      |
      | teacher1 | Teacher   | One      |
      | manager1 | Manager   | One      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | Category     | CAT1      |

  Scenario: An admin adds a site-wide closure day and sees the affected assignments
    Given the following config values are set as admin:
      | name                         | value         | plugin      |
      | gradepenalty_enabledmodules  | assign        |             |
      | gradepenalty_enabled_plugins | strathpenalty | core_grades |
    And the following "activities" exist:
      | activity | name  | course | duedate       | gradepenalty | assignsubmission_onlinetext_enabled | grade | gradepass |
      | assign   | Essay | C1     | ##-10 days##  | 1            | 1                                   | 100   | 40        |
    And the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted   |
      | Essay  | student1 | ##-1 days## |
    And the following "local_strathpenalty > grades" exist:
      | assign | user     | grade | grader   |
      | Essay  | student1 | 70    | teacher1 |
    And I log in as "admin"
    And I navigate to "Grades > Grade penalties > Late submission policy > Working-day calendar" in site administration
    When I follow "Add a date"
    And I set the following fields to these values:
      | Date  | ##-5 days##   |
      | Type  | Closure day   |
      | Label | Storm closure |
    And I press "Save changes"
    Then I should see "The working-day calendar was updated."
    And I should see "Site-wide" in the "Storm closure" "table_row"
    And I should see "Assignments that may need their penalties recalculated"
    And I should see "Essay" in the "[data-region='strathpenalty-affected']" "css_element"
    And "Recalculate penalties" "link" should exist in the "[data-region='strathpenalty-affected']" "css_element"

  Scenario: A category manager adds closure days for their category and sees site-wide days read-only
    Given I log in as "admin"
    And I navigate to "Grades > Grade penalties > Late submission policy > Working-day calendar" in site administration
    And I follow "Add a date"
    And I set the following fields to these values:
      | Date  | ##+5 days##  |
      | Label | Site holiday |
    And I press "Save changes"
    And I log out
    And I log in as "manager1"
    And I am on the "CAT1" "Category" page
    When I navigate to "Working-day calendar" in current page administration
    Then I should see "Working-day calendar: Category 1"
    And I should see "Site-wide" in the "Site holiday" "table_row"
    And "Edit" "link" should not exist in the "Site holiday" "table_row"
    And I follow "Add a date"
    And I set the following fields to these values:
      | Date  | ##+6 days##    |
      | Label | Faculty closure |
    And I press "Save changes"
    And I should see "Category 1" in the "Faculty closure" "table_row"
    And "Edit" "link" should exist in the "Faculty closure" "table_row"

  Scenario: A manager reaches a course's calendar from the course Grade penalties menu
    Given the following config values are set as admin:
      | name                         | value         | plugin      |
      | gradepenalty_enabledmodules  | assign        |             |
      | gradepenalty_enabled_plugins | strathpenalty | core_grades |
    And I log in as "manager1"
    And I am on "Course 1" course homepage
    When I navigate to "Grade penalties > Working-day calendar" in current page administration
    Then I should see "Working-day calendar: Course 1"

  Scenario: A calendar manager who cannot edit grades reaches the course calendar from the More menu instead
    Given the following config values are set as admin:
      | name                         | value         | plugin      |
      | gradepenalty_enabledmodules  | assign        |             |
      | gradepenalty_enabled_plugins | strathpenalty | core_grades |
    And the following "permission overrides" exist:
      | capability                                  | permission | role           | contextlevel | reference |
      | local/strathpenalty:manageworkingdaycalendar | Allow      | editingteacher | Course       | C1        |
      | moodle/grade:edit                           | Prohibit   | editingteacher | Course       | C1        |
    And I log in as "teacher1"
    And I am on "Course 1" course homepage
    When I navigate to "Working-day calendar" in current page administration
    Then I should see "Working-day calendar: Course 1"
