Feature: Admin settings
  Background:
    Given user "nap-bob" exists with display name "Bob Tester" and email "bob@nap.test"
    And group "nap-exempt" exists

  Scenario: Only admins can change the settings
    When user "nap-bob" saves the settings with hideEmails "false"
    Then the HTTP status code should be "403"

  Scenario: Unknown exempt groups are dropped
    Given hiding email addresses is enabled except for group "nap-does-not-exist"
    Then the response should contain "\"exemptGroups\":[]"
    Given hiding email addresses is enabled except for group "nap-exempt"
    Then the response should contain "\"exemptGroups\":[\"nap-exempt\"]"
