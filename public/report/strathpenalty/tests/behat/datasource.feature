@report @report_strathpenalty @local_strathpenalty_suite @core_reportbuilder
Feature: The late submissions report source is for site managers only
  In order to keep late submission data to those allowed to see it across courses
  As a site manager
  I need the Late submissions report source, which teachers cannot use (L27; a teacher given a report is covered by PHPUnit)

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Teacher   | One      |
      | manager1 | Manager   | One      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |
    And the following "core_reportbuilder > Reports" exist:
      | name         | source                                                          | default |
      | Late summary | report_strathpenalty\reportbuilder\datasource\late_submissions  | 1       |
    And the following "core_reportbuilder > Audiences" exist:
      | report       | classname                                           | configdata |
      | Late summary | \core_reportbuilder\reportbuilder\audience\allusers |            |

  Scenario: A site manager can view a report built on the source
    When I am on the "Late summary" "reportbuilder > View" page logged in as "manager1"
    Then I should see "Late summary"
    And I should not see "Report source is not available"

  @javascript
  Scenario: A site manager creates a report from the source
    Given I log in as "manager1"
    And I change window size to "large"
    And I navigate to "Reports > Report builder > Custom reports" in site administration
    When I click on "New report" "button"
    And I set the following fields in the "New report" "dialogue" to these values:
      | Name                  | My late report   |
      | Report source         | Late submissions |
      | Include default setup | 1                |
    And I click on "Save" "button" in the "New report" "dialogue"
    And I wait until "New report" "dialogue" does not exist
    Then I should see "My late report" in the "h1" "css_element"
    And I should see "Late penalty band" in the "[data-region='reportbuilder-table']" "css_element"
    And I should not see "Report source is not available"
