@assignsubmission @assignsubmission_strathpenalty @local_strathpenalty_suite @mod_assign
Feature: Students see the late penalty status of their submission
  In order to know whether my work will lose marks
  As a student
  I need to see my late penalty status, band and schedule (S1, S3, S4)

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
      | teacher1 | Teacher   | One      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | teacher1 | C1     | editingteacher |

  Scenario: A submission two hours late is in the 10% band
    Given the following "activities" exist:
      | activity | name     | course | duedate        | gradepenalty | assignsubmission_onlinetext_enabled | grade | gradepass |
      | assign   | Essay    | C1     | ##-3 hours##   | 1            | 1                                   | 100   | 40        |
    And the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted    |
      | Essay  | student1 | ##-2 hours## |
    When I am on the "Essay" "assign activity" page logged in as "student1"
    Then I should see "10% penalty" in the "[data-region='strathpenalty-status']" "css_element"
    And "[data-region='strathpenalty-strip'] [data-band-index='1'][data-current='1']" "css_element" should exist
    And "Details and schedule" "link" should exist

  Scenario: A submission a month late gets no mark
    Given the following "activities" exist:
      | activity | name     | course | duedate       | gradepenalty | assignsubmission_onlinetext_enabled | grade | gradepass |
      | assign   | Essay    | C1     | ##-30 days##  | 1            | 1                                   | 100   | 40        |
    And the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted    |
      | Essay  | student1 | ##-1 hours## |
    When I am on the "Essay" "assign activity" page logged in as "student1"
    Then I should see "No mark" in the "[data-region='strathpenalty-status']" "css_element"
    And "[data-region='strathpenalty-strip'] [data-band-index='8'][data-current='1']" "css_element" should exist

  Scenario: An on-time submission has no penalty
    Given the following "activities" exist:
      | activity | name     | course | duedate       | gradepenalty | assignsubmission_onlinetext_enabled | grade | gradepass |
      | assign   | Essay    | C1     | ##+1 day##    | 1            | 1                                   | 100   | 40        |
    And the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted |
      | Essay  | student1 | ##now##   |
    When I am on the "Essay" "assign activity" page logged in as "student1"
    Then I should see "No penalty" in the "[data-region='strathpenalty-status']" "css_element"

  Scenario: The details page shows the band sentence and the timeline
    Given the following "activities" exist:
      | activity | name     | course | duedate        | gradepenalty | assignsubmission_onlinetext_enabled | grade | gradepass |
      | assign   | Essay    | C1     | ##-3 hours##   | 1            | 1                                   | 100   | 40        |
    And the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted    |
      | Essay  | student1 | ##-2 hours## |
    When I am on the "Essay" "assign activity" page logged in as "student1"
    And I follow "Details and schedule"
    Then "[data-region='strathpenalty-timeline'] [data-threshold='0']" "css_element" should exist
    And "[data-region='strathpenalty-timeline'] [data-current='1']" "css_element" should exist
    And I should see "You submitted your work between"

  Scenario: With Grade penalty off the student sees nothing about late penalties
    Given the following "activities" exist:
      | activity | name     | course | duedate        | gradepenalty | assignsubmission_onlinetext_enabled |
      | assign   | Essay    | C1     | ##-3 hours##   | 0            | 1                                   |
    And the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted    |
      | Essay  | student1 | ##-2 hours## |
    When I am on the "Essay" "assign activity" page logged in as "student1"
    Then "[data-region='strathpenalty-summary']" "css_element" should not exist

  Scenario: A previous attempt keeps its own late status in the submission history (S4)
    Given the following "activities" exist:
      | activity | name  | course | duedate      | gradepenalty | assignsubmission_onlinetext_enabled | grade | gradepass | attemptreopenmethod | maxattempts |
      | assign   | Redo  | C1     | ##-30 days## | 1            | 1                                   | 100   | 40        | manual              | -1          |
    And the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted                |
      | Redo   | student1 | ##-30 days +10 minutes## |
    And the following "local_strathpenalty > grades" exist:
      | assign | user     | grade | grader   | addattempt |
      | Redo   | student1 | 70    | teacher1 | 1          |
    And the following "local_strathpenalty > late submissions" exist:
      | assign | user     | submitted    |
      | Redo   | student1 | ##-1 hours## |
    When I am on the "Redo" "assign activity" page logged in as "student1"
    Then I should see "No mark" in the "[data-region='strathpenalty-status']" "css_element"
    And I should see "10% penalty"

  Scenario: Inconsistent due dates within a group mark the status as not accurate
    Given the following "users" exist:
      | username | firstname | lastname |
      | student2 | Student   | Two      |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student2 | C1     | student |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group 1 | C1     | G1       |
    And the following "group members" exist:
      | user     | group |
      | student1 | G1    |
      | student2 | G1    |
    And the following "activities" exist:
      | activity | name    | course | duedate      | gradepenalty | assignsubmission_onlinetext_enabled | grade | gradepass | teamsubmission | preventsubmissionnotingroup |
      | assign   | Project | C1     | ##-3 hours## | 1            | 1                                   | 100   | 40        | 1              | 0                           |
    And the following "mod_assign > user overrides" exist:
      | assignment | user     | duedate     |
      | Project    | student2 | ##+1 day## |
    And the following "local_strathpenalty > late submissions" exist:
      | assign  | user     | submitted    |
      | Project | student1 | ##-2 hours## |
    When I am on the "Project" "assign activity" page logged in as "student1"
    Then "[data-region='strathpenalty-notaccurate']" "css_element" should exist
    And I should see "Not accurate"
