Feature: Autocompletion (comments, mentions)
  Background:
    Given user "nap-alice" exists with display name "Alice Tester" and email "alice@nap.test"
    And user "nap-bob" exists with display name "Bob Tester" and email "bob@nap.test"

  Scenario: Email addresses are shown when the option is disabled
    Given hiding email addresses is disabled
    When user "nap-bob" autocompletes "Alice"
    Then the autocomplete users should be
      | id        | shareWithDisplayNameUnique |
      | nap-alice | alice@nap.test             |

  Scenario: Email addresses are hidden and not searchable when the option is enabled
    Given hiding email addresses is enabled
    When user "nap-bob" autocompletes "Alice"
    Then the autocomplete users should be
      | id        | shareWithDisplayNameUnique |
      | nap-alice | nap-alice                  |
    And the response should not contain "@nap.test"
    When user "nap-bob" autocompletes "nap.test"
    Then the autocomplete users should be
      | id | shareWithDisplayNameUnique |
