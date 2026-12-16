@local @local_examheartbeat
Feature: The exam operations center
  In order to supervise exams from one place
  As a teacher
  I need an overview of the exams I can watch

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
      | student1 | Student   | One      | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Anatomy  | ANAT      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | ANAT   | editingteacher |
      | student1 | ANAT   | student        |
    And the following "activities" exist:
      | activity | name        | course | idnumber | timeopen        | timeclose        |
      | quiz     | Final exam  | ANAT   | quiz1    | ##tomorrow##    | ##tomorrow + 2 hours## |

  Scenario: A teacher sees upcoming exams in the operations center
    Given I log in as "teacher1"
    When I visit "/local/examheartbeat/index.php"
    Then I should see "Exam operations center"
    And I should see "Final exam"
    And I should see "Starting within 24 hours"

  Scenario: A learner sees nothing to supervise
    Given I log in as "student1"
    When I visit "/local/examheartbeat/index.php"
    Then I should see "Exam operations center"
    And I should not see "Final exam"
