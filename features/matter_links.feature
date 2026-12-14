Feature: Items and matters
  In order to see what a matter is about and how it ended
  As the owner
  I want to link items to matters (a purchase a matter ended in, a warranty claim about an item)

  Rules:
    - Inventory keeps the links; matters knows nothing of them.
    - An item may have several matters, a matter several items; the same link twice is one.
    - A matter's items are the linked ones that are not deleted.

  Background:
    Given today is "2026-12-14 09:00"
    And the owner has these items:
      | name       |
      | Dishwasher |
      | Kettle     |

  Scenario: Linked from both sides
    When the owner links "Dishwasher" to the matter "Dishwasher: warranty claim"
    And the owner links "Dishwasher" to the matter "Dishwasher: warranty claim"
    And the owner links "Kettle" to the matter "Dishwasher: warranty claim"
    Then the items of the matter "Dishwasher: warranty claim" are "Dishwasher, Kettle"
    And "Dishwasher" is linked to the matters "Dishwasher: warranty claim"

  Scenario: Unlinked
    Given the owner linked "Kettle" to the matter "Buy a kettle"
    When the owner unlinks "Kettle" from the matter "Buy a kettle"
    Then the items of the matter "Buy a kettle" are ""

  Scenario: A deleted item leaves the matter's items
    Given the owner linked "Kettle" to the matter "Buy a kettle"
    When the owner deletes "Kettle"
    Then the items of the matter "Buy a kettle" are ""

  Scenario: A matter's id is a UUID
    When the owner links "Kettle" to the matter id "not-a-uuid"
    Then it is refused with "INVALID_MATTER"
