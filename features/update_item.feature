Feature: Change an item
  In order to keep what I know about an item right
  As the owner
  I want to change its fields: the ones I give change, the others stay

  Rules:
    - Only the fields given change; a field given empty is cleared.
    - The same rules hold as when adding it.
    - Its search document follows.

  Background:
    Given today is "2026-12-14 09:00"
    And the owner has the item "Dishwasher" with:
      | brand    | Bosch   |
      | location | kitchen |
      | price    | 189990  |

  Scenario: One field changes, the others stay
    When the owner changes "Dishwasher" with:
      | model | SMS4HVI33E |
    Then "Dishwasher" has model "SMS4HVI33E"
    And "Dishwasher" has brand "Bosch"
    And "Dishwasher" has price "189990.00 HUF"
    And the search document of "Dishwasher" says "Bosch SMS4HVI33E"

  Scenario: A field given empty is cleared
    When the owner changes "Dishwasher" with:
      | location |  |
    Then "Dishwasher" has location ""

  Scenario: A change is checked as a new item is
    When the owner changes "Dishwasher" with:
      | name |  |
    Then it is refused with "INVALID_NAME"
