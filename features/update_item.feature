Feature: Change an item
  In order to keep what I know about an item right
  As the owner
  I want to change its fields: the ones I give change, the others stay

  Rules:
    - Only the fields given change; a field given empty is cleared.
    - The same rules hold as when adding it.
    - The official page is the item's link of the address given, or a new one; cleared, the link stays. It has no user
      name or password in its address, as others may see it.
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

  Scenario: A weighed weight takes the place of the maker's
    Given the owner has the item "Kettle" with:
      | weight | 900 MAKER |
    When the owner changes "Kettle" with:
      | weight | 935 SCALE |
    Then "Kettle" has weight "935 SCALE"
    When the owner changes "Kettle" with:
      | about | Boils fast |
    Then "Kettle" has weight "935 SCALE"
    And "Kettle" has about "Boils fast"

  Scenario: One of its links becomes its official page
    Given the owner added the link "https://bosch.example/sms4" titled "Bosch" to "Dishwasher"
    When the owner changes "Dishwasher" with:
      | officialLink | https://bosch.example/sms4 |
    Then "Dishwasher" has officialLink "https://bosch.example/sms4"
    And the timeline of "Dishwasher" shows "LINK"

  Scenario: Another official page is a new link, and cleared it stays as a link
    Given the owner added the link "https://shop.example/dishwasher" titled "The shop" to "Dishwasher"
    When the owner changes "Dishwasher" with:
      | officialLink | https://bosch.example/sms4 |
    Then "Dishwasher" has officialLink "https://bosch.example/sms4"
    And the timeline of "Dishwasher" shows "LINK, LINK"
    When the owner changes "Dishwasher" with:
      | model | SMS4HVI33E |
    Then "Dishwasher" has officialLink "https://bosch.example/sms4"
    When the owner changes "Dishwasher" with:
      | officialLink |  |
    Then "Dishwasher" has officialLink ""
    And the timeline of "Dishwasher" shows "LINK, LINK"

  Scenario: The official page is gone with its link
    Given the owner changed "Dishwasher" with:
      | officialLink | https://bosch.example/sms4 |
    When the owner removes the link "https://bosch.example/sms4" of "Dishwasher"
    Then "Dishwasher" has officialLink ""
    And the timeline of "Dishwasher" shows ""

  Scenario: An official page that is no address changes nothing
    When the owner changes "Dishwasher" with:
      | brand        | Siemens      |
      | officialLink | not a page   |
    Then it is refused at "input.officialLink" with "INVALID_ENTRY"
    And "Dishwasher" has brand "Bosch"

  Scenario Outline: An official page with a user name or password is refused, also when it is a link already
    Given the owner added the link "<address>" titled "Mine" to "Dishwasher"
    When the owner changes "Dishwasher" with:
      | officialLink | <address> |
    Then it is refused at "input.officialLink" with "INVALID_ENTRY"
    And "Dishwasher" has officialLink ""

    Examples:
      | address                               |
      | https://anna:secret@bosch.example/one |
      | https://anna@bosch.example/one        |
      | https://:secret@bosch.example/one     |

  Scenario: A change is checked as a new item is
    When the owner changes "Dishwasher" with:
      | name |  |
    Then it is refused with "INVALID_NAME"
