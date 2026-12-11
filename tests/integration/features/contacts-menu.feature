Feature: Contacts menu
  Background:
    Given user "nap-alice" exists with display name "Alice Tester" and email "alice@nap.test"
    And user "nap-bob" exists with display name "Bob Tester" and email "bob@nap.test"
    And user "nap-carol" exists with display name "Carol Tester" and email "carol@nap.test"
    And group "nap-exempt" exists
    And user "nap-carol" is member of group "nap-exempt"

  Scenario: Email addresses are shown when the option is disabled
    Given hiding email addresses is disabled
    When user "nap-bob" searches the contacts menu for "Tester"
    Then the contacts menu users should be
      | uid       | emailAddresses | mail action |
      | nap-alice | alice@nap.test | yes         |
      | nap-carol | carol@nap.test | yes         |
    When user "nap-bob" looks up the contact with email "alice@nap.test"
    Then the HTTP status code should be "200"
    And the response should contain "alice@nap.test"

  Scenario: Email addresses and mail actions are hidden when the option is enabled
    Given hiding email addresses is enabled
    When user "nap-bob" searches the contacts menu for "Tester"
    Then the contacts menu users should be
      | uid       | emailAddresses | mail action |
      | nap-alice |                | no          |
      | nap-carol |                | no          |
    And the response should not contain "@nap.test"

  Scenario: Accounts cannot be found by their email address when the option is enabled
    Given hiding email addresses is enabled
    When user "nap-bob" searches the contacts menu for "nap.test"
    Then the contacts menu users should be
      | uid | emailAddresses | mail action |
    When user "nap-bob" looks up the contact with email "alice@nap.test"
    Then the HTTP status code should be "404"

  Scenario: Looking up an account by user id does not reveal its email address
    Given hiding email addresses is enabled
    When user "nap-bob" looks up the contact of user "nap-alice"
    Then the HTTP status code should be "200"
    And the contact should have no email address

  Scenario: Members of an exempt group still see email addresses
    Given hiding email addresses is enabled except for group "nap-exempt"
    When user "nap-carol" searches the contacts menu for "Tester"
    Then the contacts menu users should be
      | uid       | emailAddresses | mail action |
      | nap-alice | alice@nap.test | yes         |
      | nap-bob   | bob@nap.test   | yes         |
