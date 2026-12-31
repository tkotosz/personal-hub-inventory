Feature: Add an item
  In order to look up what I have later
  As the owner
  I want to add an item with what I know about it, its name first, everything else optional

  Rules:
    - A name is 1 to 200 characters; everything else is optional.
    - It came BOUGHT (the default), as a GIFT or OTHER; a quantity is a whole number from 1.
    - The day it arrived may be a whole day, a month or only a year.
    - A price is an amount with at most two decimals, in the owner's currency (HUF) unless another is given.
    - The warranty is a day, or a number of months from the day it arrived.
    - A category is given by name: the one of that name (case and accents ignored), or a new one.
    - A weight is what one piece weighs: 1 to 1000000 grams, weighed on the owner's SCALE or said by the MAKER.
    - What the owner thinks of it is at most 500 characters, for others to read.
    - Its official page is one of its links, given by the address.
    - Each item is a search document.

  Background:
    Given today is "2026-12-14 09:00"

  Scenario: A name is enough
    When the owner adds the item "Dishwasher"
    Then "Dishwasher" has quantity "1"
    And "Dishwasher" has acquired "BOUGHT"
    And "Dishwasher" has status "IN_USE"
    And "inventory.item.created" was announced for "Dishwasher"

  Scenario: Everything the owner knows
    When the owner adds the item "Frame bag" with:
      | brand        | Ortlieb         |
      | model        | Frame-Pack RC   |
      | details      | M, black        |
      | serialNumber | OR-2291-55      |
      | category     | Bikepacking     |
      | location     | garage          |
      | acquiredOn   | 2026-11-20      |
      | price        | 34.99 EUR       |
      | warrantyUntil| 2028-11-20      |
      | warrantyNote | 2 years by law  |
    Then "Frame bag" has price "34.99 EUR"
    And "Frame bag" has category "Bikepacking"
    And "Frame bag" has warrantyUntil "2028-11-20"
    And the search document of "Frame bag" says "Frame bag, Ortlieb Frame-Pack RC"
    And the search document of "Frame bag" says "OR-2291-55"
    And the search document of "Frame bag" says "Bikepacking"

  Scenario: A price without a currency is in the owner's
    When the owner adds the item "Running socks" with:
      | quantity | 3      |
      | price    | 8 990  |
    Then "Running socks" has price "8990.00 HUF"
    And "Running socks" has quantity "3"

  Scenario: Only the year an old thing came
    When the owner adds the item "Toolbox" with:
      | acquiredOn | 2015  |
      | acquired   | GIFT  |
    Then "Toolbox" has acquiredOn "2015"
    And "Toolbox" has acquired "GIFT"

  Scenario: The warranty as months from the day it arrived
    When the owner adds the item "Kettle" with:
      | acquiredOn     | 2026-01-31 |
      | warrantyMonths | 13         |
    Then "Kettle" has warrantyUntil "2027-02-28"

  Scenario: Months of warranty need the day it arrived
    When the owner adds the item "Kettle" with:
      | acquiredOn     | 2026-01 |
      | warrantyMonths | 24      |
    Then it is refused with "INVALID_WARRANTY"

  Scenario: A category of the same name in another spelling is the same category
    Given the owner has the item "Tent" with:
      | category | Túrázás |
    When the owner adds the item "Sleeping mat" with:
      | category | turazas |
    Then "Sleeping mat" has category "Túrázás"
    And the categories are "Túrázás (2)"

  Scenario: What it weighs, what it is like and its official page
    When the owner adds the item "Frame bag" with:
      | weight       | 220 MAKER                          |
      | about        | Never let water in, in three years |
      | officialLink | https://bags.example/frame-pack    |
    Then "Frame bag" has weight "220 MAKER"
    And "Frame bag" has about "Never let water in, in three years"
    And "Frame bag" has officialLink "https://bags.example/frame-pack"
    And the timeline of "Frame bag" shows "LINK"
    And the search document of "Frame bag" says "Never let water in"

  Scenario Outline: What is refused
    When the owner adds the item "<name>" with:
      | <field> | <value> |
    Then it is refused with "<code>"

    Examples:
      | name   | field      | value       | code             |
      | Kettle | price      | -5          | INVALID_MONEY    |
      | Kettle | price      | 12.345      | INVALID_MONEY    |
      | Kettle | price      | 10 EURO     | INVALID_MONEY    |
      | Kettle | quantity   | 0           | INVALID_QUANTITY |
      | Kettle | acquiredOn | 2026-02-30  | INVALID_DATE     |
      | Kettle | acquired   | STOLEN      | INVALID_ACQUIRED |
      | Kettle | returnBy   | 14.12.2026  | INVALID_DATE     |
      | Kettle | weight     | 0 SCALE     | INVALID_WEIGHT   |
      | Kettle | weight     | 1000001 SCALE | INVALID_WEIGHT |
      | Kettle | weight     | 900 GUESS   | INVALID_WEIGHT   |
      | Kettle | officialLink | bags.example | INVALID_ENTRY |
      |        | brand      | Bosch       | INVALID_NAME     |
