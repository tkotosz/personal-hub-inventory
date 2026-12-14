Feature: Purchases
  In order to keep an order's items, papers and costs together
  As the owner (or Claude, from an order email)
  I want to add a purchase with its items in one go, and its invoice when it arrives

  Rules:
    - A purchase has a shop and the day it was ordered; a seller, an order number, a total and a link to the order are optional.
    - Its items come with it; the day each arrived is the order's day unless given.
    - Every item can be linked to the matter the purchase ended.
    - A refused item names its place in the list.
    - Its files (the invoice) are its items' too; they can be added any time.
    - A change of the purchase reaches its items' search documents.
    - Deleting a purchase keeps its items, without it.

  Background:
    Given today is "2026-12-14 09:00"

  Scenario: An order with two items and shipping
    When the owner adds a purchase from "bike-shop.example" on "2026-12-02" with:
      | seller      | Pedal Partner Kft. |
      | orderNumber | BS-104422          |
      | total       | 52480              |
    And with these items:
      | name         | brand    | price  | warrantyMonths | category    |
      | Pedals       | Shimano  | 24990  | 24             | Bikepacking |
      | Chain        | KMC      | 9990   |                | Bikepacking |
    Then the purchase from "bike-shop.example" has the items "Pedals, Chain"
    And "Pedals" has acquiredOn "2026-12-02"
    And "Pedals" has warrantyUntil "2028-12-02"
    And "Pedals" has purchase "bike-shop.example"
    And the search document of "Chain" says "Pedal Partner Kft."
    And the search document of "Chain" says "BS-104422"
    And "inventory.purchase.created" was announced

  Scenario: Every item linked to the matter that ended in it
    When the owner adds a purchase from "bike-shop.example" on "2026-12-02" for the matter "Buy new pedals" with these items:
      | name   |
      | Pedals |
      | Cleats |
    Then the items of the matter "Buy new pedals" are "Cleats, Pedals"

  Scenario: A refused item names its place
    When the owner adds a purchase from "bike-shop.example" on "2026-12-02" with these items:
      | name   | price |
      | Pedals | 24990 |
      | Cleats | abc   |
    Then it is refused at "input.items.1.price.amount" with "INVALID_MONEY"
    And there are no purchases

  Scenario: A shop and a day are needed
    When the owner adds a purchase from "" on "2026-12-02" with these items:
      | name   |
      | Pedals |
    Then it is refused with "INVALID_SHOP"

  Scenario: The invoice comes days later
    Given the owner bought from "bike-shop.example" on "2026-12-02":
      | name   |
      | Pedals |
    When the owner adds the invoice "invoice-BS-104422.pdf" to the purchase
    Then the purchase from "bike-shop.example" has the files "invoice-BS-104422.pdf"
    And "Pedals" shows the purchase's file "invoice-BS-104422.pdf"

  Scenario: The seller corrected
    Given the owner bought from "marketplace.example" on "2026-12-05":
      | name       |
      | Head torch |
    When the owner changes the purchase with:
      | seller | Lumen Outdoor Ltd. |
    Then the search document of "Head torch" says "Lumen Outdoor Ltd."
    And "inventory.purchase.updated" was announced

  Scenario: Deleting a purchase keeps its items
    Given the owner bought from "bike-shop.example" on "2026-12-02":
      | name   |
      | Pedals |
    When the owner deletes the purchase
    Then there are no purchases
    And "Pedals" has purchase ""
    And the items in use are "Pedals"
    And "inventory.purchase.deleted" was announced
