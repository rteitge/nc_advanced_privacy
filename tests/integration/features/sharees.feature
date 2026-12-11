Feature: Sharee search in the sharing dialog
  Background:
    Given user "nap-alice" exists with display name "Alice Tester" and email "alice@nap.test"
    And user "nap-bob" exists with display name "Bob Tester" and email "bob@nap.test"
    And user "nap-carol" exists with display name "Carol Tester" and email "carol@nap.test"
    And group "nap-exempt" exists
    And user "nap-carol" is member of group "nap-exempt"

  Scenario: Email addresses are shown and searchable when the option is disabled
    Given hiding email addresses is disabled
    When user "nap-bob" searches sharees for "Tester"
    Then the sharee users should be
      | uid       | shareWithDisplayNameUnique |
      | nap-alice | alice@nap.test             |
      | nap-carol | carol@nap.test             |
    When user "nap-bob" searches sharees for "nap.test"
    Then the sharee users should be
      | uid       | shareWithDisplayNameUnique |
      | nap-alice | alice@nap.test             |
      | nap-carol | carol@nap.test             |

  Scenario: Email addresses are hidden when the option is enabled
    Given hiding email addresses is enabled
    When user "nap-bob" searches sharees for "Tester"
    Then the sharee users should be
      | uid       | shareWithDisplayNameUnique |
      | nap-alice | nap-alice                  |
      | nap-carol | nap-carol                  |
    And the response should not contain "@nap.test"

  Scenario: Accounts cannot be found by their email address when the option is enabled
    Given hiding email addresses is enabled
    When user "nap-bob" searches sharees for "nap.test"
    Then the sharee users should be
      | uid | shareWithDisplayNameUnique |
    When user "nap-bob" searches sharees for "alice@nap.test"
    Then the sharee users should be
      | uid | shareWithDisplayNameUnique |
    And the response should not contain "nap-alice"

  Scenario: Members of an exempt group still see email addresses
    Given hiding email addresses is enabled except for group "nap-exempt"
    When user "nap-carol" searches sharees for "nap.test"
    Then the sharee users should be
      | uid       | shareWithDisplayNameUnique |
      | nap-alice | alice@nap.test             |
      | nap-bob   | bob@nap.test               |
    When user "nap-bob" searches sharees for "nap.test"
    Then the sharee users should be
      | uid | shareWithDisplayNameUnique |
