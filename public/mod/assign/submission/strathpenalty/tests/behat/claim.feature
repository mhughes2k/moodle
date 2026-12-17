@assignsubmission @assignsubmission_strathpenalty @local_strathpenalty_suite @mod_assign
Feature: Students claim exceptional circumstances for a late submission
  In order to avoid a penalty for a short delay with a good reason
  As a student
  I need to claim exceptional circumstances within four hours of the due time (S2)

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
      | assign   | Essay | C1     | ##-1 hours## | 1            | 1                                   | 100   | 40        |

  Scenario: A student claims within the window and the claim is recorded
    Given the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted      |
      | Essay  | student1 | ##-30 minutes## |
    When I am on the "Essay" "assign activity" page logged in as "student1"
    Then "[data-region='strathpenalty-claim']" "css_element" should exist
    And I set the field "Category" to "IT issues"
    And I press "Claim"
    And I should see "Your exceptional circumstances have been recorded."
    And I should see "No penalty" in the "[data-region='strathpenalty-status']" "css_element"
    And "[data-region='strathpenalty-claim']" "css_element" should not exist

  Scenario: A student who has not submitted sees no claim form
    When I am on the "Essay" "assign activity" page logged in as "student2"
    Then "[data-region='strathpenalty-claim']" "css_element" should not exist

  Scenario: With no visible categories the claim form is hidden
    Given the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted       |
      | Essay  | student1 | ##-30 minutes## |
    And I log in as "admin"
    And I navigate to "Grades > Grade penalties > Late submission policy > Exceptional circumstances categories" in site administration
    And I click on "Hide" "link" in the "IT issues" "table_row"
    When I am on the "Essay" "assign activity" page logged in as "student1"
    Then "[data-region='strathpenalty-claim']" "css_element" should not exist

  Scenario: Students see "staff", never the name of the teacher who granted
    Given the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted       |
      | Essay  | student1 | ##-30 minutes## |
    And the following "local_strathpenalty > exceptional circumstances" exist:
      | assign | user     | source | category  | granter  |
      | Essay  | student1 | grant  | IT issues | teacher1 |
    When I am on the "Essay" "assign activity" page logged in as "student1"
    And I follow "Details and schedule"
    Then I should see "Exceptional circumstances have been recorded for this submission"
    And I should not see "Teacher One"
