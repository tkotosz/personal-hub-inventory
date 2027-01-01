Feature: The photo of an item on the owner's site
  In order to show no photo by accident, such as the one of a serial number
  As the owner
  I want to choose the photo visitors see of a thing

  Rules:
    - Visitors see no photo of an item until the owner chooses one, and then only that one.
    - It is one of the item's own photos: no other file, and no note or link.
    - When it is taken away, no other photo takes its place.

  Background:
    Given today is "2026-12-14 09:00"
    And the owner has the item "Tent"
    And the owner adds the file "inventory/label.jpg" as "PHOTO" to "Tent"
    And the owner adds the file "inventory/lake.jpg" as "PHOTO" to "Tent"
    And the owner saved the kit "Weekend" with:
      | group    | item |
      | Sleeping | Tent |
    And the owner put the kit "Weekend" on the site

  Scenario: Only the one chosen
    When the missing pictures are made
    Then the photo of "Tent" for the site is ""
    And "Tent" has no picture at "weekend"
    When the owner chooses the photo "lake.jpg" of "Tent" for the site
    And the missing pictures are made
    Then the photo of "Tent" for the site is "lake.jpg"
    And the picture of "Tent" at "weekend" is made of "lake.jpg"
    And "inventory.item.updated" was announced for "Tent"
    When the owner chooses no photo of "Tent" for the site
    Then the photo of "Tent" for the site is ""
    And that picture is gone
    And "Tent" has no picture at "weekend"

  Scenario: No photo takes the place of the one removed
    Given the owner chose the photo "lake.jpg" of "Tent" for the site
    And the missing pictures are made
    And the picture of "Tent" at "weekend" is made of "lake.jpg"
    When the owner removes the file "lake.jpg" of "Tent"
    And the missing pictures are made
    Then the photo of "Tent" for the site is ""
    And that picture is gone
    And "Tent" has no picture at "weekend"

  Scenario: It stays the one chosen when the item changes
    Given the owner chose the photo "lake.jpg" of "Tent" for the site
    When the owner changes "Tent" with:
      | brand | Nordal |
    And the owner removes the file "label.jpg" of "Tent"
    And the owner adds the file "inventory/new.jpg" as "PHOTO" to "Tent"
    And the owner marks "Tent" as "LOST"
    And the owner marks "Tent" in use again
    And the owner deletes "Tent"
    And the owner restores "Tent"
    Then the photo of "Tent" for the site is "lake.jpg"

  Scenario: What is no photo of it
    Given the owner has the item "Stove"
    And the owner adds the file "inventory/stove.pdf" as "RECEIPT" to "Stove"
    When the owner chooses the photo "stove.pdf" of "Stove" for the site
    Then it is refused at "entryId" with "NOT_A_PHOTO"
    When the owner chooses for "Stove" the photo "lake.jpg" of "Tent"
    Then it is not found
    And the photo of "Stove" for the site is ""
    Given the owner deletes "Tent"
    When the owner chooses the photo "lake.jpg" of "Tent" for the site
    Then it is not found
