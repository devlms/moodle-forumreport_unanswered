@mod @mod_forum @forumreport @forumreport_unanswered
Feature: Teachers see the forum questions still waiting for an answer
  In order to answer every student's question
  As a teacher
  I need a list of discussions nobody has answered

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Teacher   | 1        |
      | student1 | Student   | 1        |
      | student2 | Student   | 2        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "activities" exist:
      | activity | name      | course |
      | forum    | Questions | C1     |
    And the following "mod_forum > discussions" exist:
      | user     | forum     | name                  | message      |
      | student1 | Questions | Help with question 3  | I am stuck.  |
      | student2 | Questions | Is the quiz timed?    | Just asking. |
      | student1 | Questions | Where are the slides? | Can't find.  |
    And the following "mod_forum > posts" exist:
      | user     | parentsubject         | subject  | message           |
      | student2 | Help with question 3  | Re: Help | Me too.           |
      | teacher1 | Where are the slides? | Re: here | In the Week 2 tab |

  Scenario: A teacher sees what waits for a teacher, then what has no reply at all
    When I am on the "Questions" "forumreport_unanswered > Report" page logged in as teacher1
    Then I should see "2 waiting"
    And I should see "Student 1" in the "Help with question 3" "table_row"
    And I should see "Is the quiz timed?"
    And I should not see "Where are the slides?"
    And I set the field "Show" to "No reply at all"
    And I press "Go"
    And I should see "1 waiting"
    And I should see "Is the quiz timed?"
    And I should not see "Help with question 3"

  Scenario: Nothing waiting
    Given the following "mod_forum > posts" exist:
      | user     | parentsubject        | subject    | message      |
      | teacher1 | Help with question 3 | Re: Help 2 | Try step 2.  |
      | teacher1 | Is the quiz timed?   | Re: Timed  | Yes, 20 min. |
    When I am on the "Questions" "forumreport_unanswered > Report" page logged in as teacher1
    Then I should see "Nothing is waiting"
