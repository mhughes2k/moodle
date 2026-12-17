@local @local_strathpenalty @local_strathpenalty_suite
Feature: Admins manage the exceptional circumstances categories
  In order to record why exceptional circumstances were claimed or granted
  As an admin
  I need to add, hide and delete categories, but not delete one that is in use

  Background:
    Given the following "local_strathpenalty > categories" exist:
      | name        |
      | Bereavement |
    And I log in as "admin"
    And I navigate to "Grades > Grade penalties > Late submission policy > Exceptional circumstances categories" in site administration

  Scenario: Add a category
    When I follow "Add category"
    And I set the field "Name" to "Illness"
    And I press "Save changes"
    Then I should see "The category was saved."
    And I should see "Visible" in the "Illness" "table_row"

  Scenario: Hide and show a category
    When I click on "Hide" "link" in the "Bereavement" "table_row"
    Then I should see "Hidden" in the "Bereavement" "table_row"
    And I click on "Show" "link" in the "Bereavement" "table_row"
    And I should see "Visible" in the "Bereavement" "table_row"

  Scenario: Delete a category that is not in use
    When I click on "Delete" "link" in the "Bereavement" "table_row"
    And I should see "Are you sure you want to delete the category 'Bereavement'?"
    And I press "Delete"
    Then I should see "The category was deleted."
    And "Bereavement" "table_row" should not exist

  Scenario: A category in use can be hidden but not deleted
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | Student   | One      |
      | teacher1 | Teacher   | One      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | name  | course | duedate      | gradepenalty | assignsubmission_onlinetext_enabled | grade | gradepass |
      | assign   | Essay | C1     | ##-3 hours## | 1            | 1                                   | 100   | 40        |
    And the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted    |
      | Essay  | student1 | ##-2 hours## |
    And the following "local_strathpenalty > exceptional circumstances" exist:
      | assign | user     | source | category    | granter  |
      | Essay  | student1 | grant  | Bereavement | teacher1 |
    When I reload the page
    Then I should see "In use" in the "Bereavement" "table_row"
    And "Delete" "link" should not exist in the "Bereavement" "table_row"
    And "Hide" "link" should exist in the "Bereavement" "table_row"
