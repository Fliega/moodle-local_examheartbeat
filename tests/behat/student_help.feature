@local @local_examheartbeat @javascript @accessibility
Feature: The help button during an exam
  In order to reach a proctor
  As a learner
  I need a help button that I can read

  Scenario: The help button of a running attempt is accessible
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Anatomy  | ANAT      |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | ANAT   | student |
    And the following "activities" exist:
      | activity | name       | course | idnumber |
      | quiz     | Final exam | ANAT   | quiz1    |
    And the following "question categories" exist:
      | contextlevel    | reference | name      |
      | Activity module | quiz1     | Questions |
    And the following "questions" exist:
      | questioncategory | qtype     | name       | questiontext         |
      | Questions        | truefalse | Question 1 | The heart is a pump. |
    And quiz "Final exam" contains the following questions:
      | question   | page |
      | Question 1 | 1    |
    When I am on the "Final exam" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    Then "button[data-action='help']" "css_element" should be visible
    And the ".ehb-stu" "css_element" should meet accessibility standards
