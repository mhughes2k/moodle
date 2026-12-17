@local @local_strathpenalty @local_strathpenalty_suite @mod_assign
Feature: The assignment settings form explains and checks the late submission policy
  In order to set up an assignment under the University late submission policy
  As a teacher
  I need the settings form to explain the policy, default it on, and stop settings that break it (T9, T10)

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
      | teacher1 | Teacher   | One      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |

  Scenario: A new assignment defaults Grade penalties to Yes and shows the policy note
    Given I log in as "teacher1"
    When I add an "assign" activity to course "Course 1" section "1"
    Then the field "Grade penalties" matches value "Yes"
    And I should see "Late penalties follow the University late submission policy."

  Scenario: The pass mark must be above 0 when Grade penalties is Yes
    Given the following "activities" exist:
      | activity | name  | course | duedate      | gradepenalty | assignsubmission_onlinetext_enabled | grade | gradepass |
      | assign   | Essay | C1     | ##+1 week##  | 1            | 1                                   | 100   | 40        |
    And I am on the "Essay" "assign activity editing" page logged in as "teacher1"
    When I set the field "Grade to pass" to "0"
    And I press "Save and display"
    Then I should see "A pass mark above 0 is required when Grade penalty is set to Yes."

  Scenario: The pass mark is not checked when Grade penalties is No
    Given the following "activities" exist:
      | activity | name  | course | duedate      | gradepenalty | assignsubmission_onlinetext_enabled | grade | gradepass |
      | assign   | Essay | C1     | ##+1 week##  | 1            | 1                                   | 100   | 40        |
    And I am on the "Essay" "assign activity editing" page logged in as "teacher1"
    When I set the following fields to these values:
      | Grade penalties | No |
      | Grade to pass   | 0  |
    And I press "Save and display"
    Then I should not see "A pass mark above 0 is required"
    And I should see "Essay" in the "page-header" "region"

  @javascript
  Scenario: An assignment with no online submissions warns that penalties need applying by hand
    Given the following "activities" exist:
      | activity | name  | course | duedate      | gradepenalty | assignsubmission_onlinetext_enabled | assignsubmission_file_enabled | grade | gradepass |
      | assign   | Essay | C1     | ##+1 week##  | 1            | 1                                   | 0                             | 100   | 40        |
    And I am on the "Essay" "assign activity editing" page logged in as "teacher1"
    And I expand all fieldsets
    And I should not see "late penalties cannot be calculated automatically"
    When I set the field "Online text" to "0"
    Then I should see "late penalties cannot be calculated automatically"
    And I set the field "Grade penalties" to "No"
    And I should not see "late penalties cannot be calculated automatically"

  Scenario: A late-restored assignment shows a notice until its settings are saved
    Given the following config values are set as admin:
      | name             | value | plugin              |
      | stepchangecutoff | 1     | local_strathpenalty |
    And the following "activities" exist:
      | activity | name  | course | duedate      | gradepenalty | assignsubmission_onlinetext_enabled | grade | gradepass |
      | assign   | Essay | C1     | ##+1 week##  | 0            | 1                                   | 100   | 40        |
    And I am on the "Essay" "assign activity editing" page logged in as "teacher1"
    And I should see "Late penalties are off for this assignment because it was copied from a course"
    When I press "Save and display"
    And I am on the "Essay" "assign activity editing" page
    Then I should not see "Late penalties are off for this assignment because it was copied from a course"
