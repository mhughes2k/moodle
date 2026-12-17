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

  Scenario: Blind marking hides the student from a teacher (L28)
    # Downloads are covered by PHPUnit (report_fixture::download_rows): core's reportbuilder/download.php mutates the
    # closed session, which fails Behat's debugging check intermittently even for core system reports.
    Given the following "roles" exist:
      | shortname  | name                | archetype      |
      | classadmin | Class administrator | editingteacher |
    And the following "permission overrides" exist:
      | capability                  | permission | role           | contextlevel | reference |
      | mod/assign:viewblinddetails | Prohibit   | editingteacher | System       |           |
      | mod/assign:viewblinddetails | Allow      | classadmin     | System       |           |
    And the following "users" exist:
      | username    | firstname | lastname |
      | classadmin1 | Class     | Admin    |
    And the following "course enrolments" exist:
      | user        | course | role       |
      | classadmin1 | C1     | classadmin |
    And the following "role assigns" exist:
      | user     | role       | contextlevel | reference |
      | teacher1 | classadmin | Course       | C1        |
    And the following "activities" exist:
      | activity | name  | course | duedate      | gradepenalty | assignsubmission_onlinetext_enabled | grade | gradepass | blindmarking |
      | assign   | Blind | C1     | ##-3 hours## | 1            | 1                                   | 100   | 40        | 1            |
    And the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted    |
      | Blind  | student1 | ##-2 hours## |
    When I am on the "Blind" "assign activity" page logged in as "teacher1"
    And I navigate to "Late submissions" in current page administration
    Then I should see "Participant " in the "10% penalty" "table_row"
    And I should not see "Student One"
    And I am on the "Blind" "assign activity" page logged in as "classadmin1"
    And I navigate to "Late submissions" in current page administration
    And I should see "10% penalty" in the "Student One" "table_row"
