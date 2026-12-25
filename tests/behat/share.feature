@local @local_examheartbeat
Feature: Shared exam reports
  In order to read a report without an account
  As a visitor with a link
  I need the link to open, or a clear answer when it has ended

  Scenario: A link that does not exist or has ended says so
    When I visit "/local/examheartbeat/share.php?t=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"
    Then I should see "This link is no longer available"
