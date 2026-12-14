Feature: Items that are gone
  In order to keep the things I no longer have findable without them cluttering the lists
  As the owner
  I want to mark an item gone: returned, sold, given away, thrown out, lost or broken

  Rules:
    - An item is in use, or gone since a day (today unless another is given).
    - A return may carry the refund, a sale the price it was sold for; nothing else has an amount.
    - The lists show the items in use by default; the gone ones are still found.
    - An item gone by mistake is in use again.

  Background:
    Given today is "2026-12-14 09:00"
    And the owner has these items:
      | name             | price  |
      | Old phone        | 99990  |
      | Rain jacket      | 45990  |
      | Bike lights      | 12990  |

  Scenario: Sold, with the price it went for
    When the owner marks "Old phone" as "SOLD" on "2026-12-10" for "30000"
    Then "Old phone" has status "SOLD"
    And "Old phone" has goneOn "2026-12-10"
    And "Old phone" has goneAmount "30000.00 HUF"
    And "inventory.item.gone" was announced for "Old phone"
    And the items in use are "Bike lights, Rain jacket"
    And the gone items are "Old phone"
    And the items found by "old phone" are "Old phone"
    And the search document of "Old phone" says "sold"

  Scenario: Lost, today, with no amount
    When the owner marks "Bike lights" as "LOST"
    Then "Bike lights" has goneOn "2026-12-14"

  Scenario: Only a return or a sale has an amount
    When the owner marks "Bike lights" as "LOST" on "2026-12-14" for "100"
    Then it is refused with "INVALID_MONEY"

  Scenario: Gone already
    Given the owner marked "Rain jacket" as "RETURNED"
    When the owner marks "Rain jacket" as "SOLD"
    Then it is not allowed with "ALREADY_GONE"

  Scenario: In use again
    Given the owner marked "Rain jacket" as "RETURNED"
    When the owner marks "Rain jacket" in use again
    Then "Rain jacket" has status "IN_USE"
    And "Rain jacket" has goneOn ""

  Scenario: In use already
    When the owner marks "Rain jacket" in use again
    Then it is not allowed with "NOT_GONE"
