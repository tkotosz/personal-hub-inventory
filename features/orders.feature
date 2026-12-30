Feature: Orders
  In order to know what is still to come, and have it in the inventory once it is there
  As the owner
  I want to see the orders I wait for and put away what stays of them

  Rules:
    - An order can be added by hand; a shop and the day it was ordered are needed.
    - First come the orders to put away, then to pick up, out for delivery, late, then by the day they should come.
    - An order is late 3 days after the day it should come, or 21 days after it was ordered when no day is known.
    - What stays becomes a purchase with its items, by default from the day the order arrived; the order is closed.
    - When the rest is still to come the order stays open, and the rest goes to the same purchase.
    - An order closed without anything put away can be opened again.
    - Once an order is closed its mails are settled, each once.

  Background:
    Given today is "2026-12-14 09:00"

  Scenario: Added by hand
    When the owner adds an order from "Lamp Store" on "2026-12-10" with:
      | orderNumber | L-77       |
      | total       | 12990      |
      | expectedOn  | 2026-12-16 |
      | products    | Desk lamp  |
    Then the open orders are "Lamp Store"
    And the order from "Lamp Store" is "ORDERED"
    And the order from "Lamp Store" is due on "2026-12-16"
    And "inventory.order.created" was announced

  Scenario Outline: Refused
    When the owner adds an order from "<shop>" on "<day>" with:
      | expectedOn | <expected> |
      | products   | <products> |
    Then it is refused with "<code>"

    Examples:
      | shop       | day        | expected | products       | code          |
      |            | 2026-12-10 |          | Desk lamp      | INVALID_SHOP  |
      | Lamp Store |            |          | Desk lamp      | INVALID_DATE  |
      | Lamp Store | 2026-12-10 | soon     | Desk lamp      | INVALID_DATE  |
      | Lamp Store | 2026-12-10 |          | Desk lamp -5   | INVALID_MONEY |

  Scenario: What to act on comes first
    Given the owner added an order from "No day" on "2026-12-10"
    And the owner added an order from "Next week" on "2026-12-10" expected on "2026-12-21"
    And the owner added an order from "Tomorrow" on "2026-12-01" expected on "2026-12-15"
    And the owner added an order from "Late" on "2026-12-01" expected on "2026-12-11"
    And the owner added an order from "Long ago" on "2026-11-23"
    And the owner added an order from "Here" on "2026-12-12"
    And the order from "Here" arrived
    Then the open orders are "Here, Late, Long ago, Tomorrow, Next week, No day"
    And the late orders are "Late, Long ago"

  Scenario: Corrected
    Given the owner added an order from "Lamp Store" on "2026-12-10" expected on "2026-12-16"
    When the owner corrects the order with:
      | shop        | Lamps and More |
      | orderNumber | L-78           |
    Then the order from "Lamps and More" has the number "L-78"
    And the order from "Lamps and More" is due on "2026-12-16"

  Scenario: Put away
    Given a mail from "Bike Shop" on "2026-12-08 10:00" says:
      | kind     | ordered                 |
      | number   | BS-1001                 |
      | total    | 27980                   |
      | products | Pedals 24990; Oil* 1990 |
    And the mails were read
    And the order from "Bike Shop" arrived on "2026-12-12"
    When the owner puts away:
      | line | name        | price | category    |
      | 0    | Trail pedals | 24990 | Bikepacking |
    Then no order is open
    And the closed orders are "Bike Shop PUT_AWAY"
    And the purchase from "Bike Shop" has the items "Trail pedals"
    And "Trail pedals" has acquiredOn "2026-12-12"
    And "Trail pedals" has category "Bikepacking"
    And 1 mail is settled

  Scenario: Nothing of it stays
    Given the owner added an order from "Tea House" on "2026-12-10"
    When the owner puts nothing away
    Then the closed orders are "Tea House PUT_AWAY"
    And there are no purchases

  Scenario: The rest is still to come
    Given the owner added an order from "Bike Shop" on "2026-12-10" of "Pedals; Chain"
    And the order from "Bike Shop" arrived
    When the owner puts away, with the rest still to come:
      | line | name   |
      | 0    | Pedals |
    Then the open orders are "Bike Shop"
    And the order from "Bike Shop" is "ORDERED"
    When the owner puts away:
      | line | name  |
      | 1    | Chain |
    Then no order is open
    And the purchase from "Bike Shop" has the items "Pedals, Chain"

  Scenario: A product is put away once
    Given the owner added an order from "Bike Shop" on "2026-12-10" of "Pedals; Chain"
    And the owner put away, with the rest still to come:
      | line | name   |
      | 0    | Pedals |
    When the owner puts away:
      | line | name   |
      | 0    | Pedals |
    Then it is refused at "input.items.0.line" with "INVALID_LINE"

  Scenario: A refused item names its place, and nothing is put away
    Given the owner added an order from "Bike Shop" on "2026-12-10" of "Pedals; Chain"
    When the owner puts away:
      | line | name   | price |
      | 0    | Pedals | 24990 |
      | 1    | Chain  | abc   |
    Then it is refused at "input.items.1.price.amount" with "INVALID_MONEY"
    And the open orders are "Bike Shop"
    And there are no purchases

  Scenario: Never came, then opened again
    Given the owner added an order from "Lamp Store" on "2026-11-10"
    When the owner closes the order as "NEVER_CAME"
    Then the closed orders are "Lamp Store NEVER_CAME"
    When the owner opens the order again
    Then the open orders are "Lamp Store"

  Scenario: Not closed as something still to come
    Given the owner added an order from "Lamp Store" on "2026-11-10"
    When the owner closes the order as "SHIPPED"
    Then it is refused with "INVALID_STATUS"

  Scenario: Put away stays put away
    Given the owner added an order from "Bike Shop" on "2026-12-10" of "Pedals"
    And the owner put away:
      | line | name   |
      | 0    | Pedals |
    When the owner opens the order again
    Then it is not allowed with "PUT_AWAY"
    When the owner puts nothing away
    Then it is not allowed with "ALREADY_CLOSED"
