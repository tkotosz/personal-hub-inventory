Feature: Order mails
  In order not to keep mails in the inbox until a parcel is there
  As the owner
  I want the hub to read the mails about my online orders and keep the orders I wait for

  Rules:
    - Only a mail with a word an order's mail has is read; any other is not kept.
    - A mail is read once, however often it is given.
    - A mail that names an order's number, or its parcel's number, is about that order.
    - A courier's mail names no order: it is about the one open order of its sender that has no parcel yet.
    - When it can be about none or several, it becomes an order of its own (a stray), until the shop's mail says which.
    - An order that is in the inventory already is not made again.
    - A cancellation closes the order. A mail about nothing the owner waits for is forgotten.
    - A mail nobody can read is tried three times, then shown to the owner.
    - A mail is settled once its order holds what it says; while the order needs a look, only once that is corrected or closed.

  Background:
    Given today is "2026-12-14 09:00"

  Scenario: A mail that is about no order is not kept
    When a mail "Dinner on Friday?" comes from "Ada Example"
    Then the mail is ignored
    And every mail is read

  Scenario: The same mail given twice
    Given a mail "Your order BS-1001" came from "Bike Shop"
    When the mail is given again
    Then the mail is known already
    And 1 mail waits to be read

  Scenario: A mail is settled as soon as its order holds it
    Given a mail from "Bike Shop" on "2026-12-10 10:00" says:
      | kind   | ordered |
      | number | BS-1001 |
    When the mails are read
    Then the open orders are "Bike Shop"
    And 1 mail is settled

  Scenario: The mails of an order that needs a look stay until it is corrected
    Given a mail from "Bike Shop" on "2026-12-10 10:00" says:
      | kind     | ordered      |
      | number   | BS-1001      |
      | total    | 1000         |
      | products | Pedals 24990 |
    When the mails are read
    Then the order from "Bike Shop" needs a look
    And 0 mails are settled
    When the owner corrects the order with:
      | shop      | Bike Shop  |
      | orderedOn | 2026-12-10 |
      | total     | 24990      |
    Then 1 mail is settled

  Scenario: From the order to the parcel
    Given a mail from "Bike Shop" on "2026-12-10 10:00" says:
      | kind        | ordered            |
      | number      | BS-1001            |
      | total       | 27980              |
      | products    | Pedals 24990; Oil* |
    And a mail from "Bike Shop" on "2026-12-11 15:00" says:
      | kind     | shipped    |
      | number   | #bs 1001   |
      | expected | 2026-12-15 |
    When the mails are read
    Then the open orders are "Bike Shop"
    And the order from "Bike Shop" is "SHIPPED"
    And the order from "Bike Shop" has the number "BS-1001"
    And the order from "Bike Shop" is due on "2026-12-15"
    And the order from "Bike Shop" has the products "Pedals, Oil"
    And the order from "Bike Shop" keeps "Pedals"
    And the order from "Bike Shop" has 2 mails

  Scenario: The courier's mail finds the order by its sender
    Given a mail from "Bike Shop" on "2026-12-10 10:00" says:
      | kind   | ordered |
      | number | BS-1001 |
    And a mail from "Bike Shop Trading Kft." on "2026-12-12 08:00" says:
      | kind    | out_for_delivery |
      | courier | Swift Parcel     |
      | parcel  | SP 778 001       |
    When the mails are read
    Then the open orders are "Bike Shop"
    And the order from "Bike Shop" is "OUT_FOR_DELIVERY"
    And the order from "Bike Shop" has the parcels "SP778001"

  Scenario: The courier uses its own number for the shop's parcel
    Given a mail from "Bike Shop" on "2026-12-10 10:00" says:
      | kind   | shipped |
      | number | BS-1001 |
      | parcel | 40012   |
    And a mail from "Bike Shop" on "2026-12-11 08:00" says:
      | kind   | shipped  |
      | parcel | SP778001 |
    When the mails are read
    Then the order from "Bike Shop" has the parcels "SP778001"

  Scenario: Two orders of one shop, and the courier's mail comes first
    Given a mail from "Bike Shop" on "2026-12-08 10:00" says:
      | kind   | ordered |
      | number | BS-1001 |
    And a mail from "Bike Shop" on "2026-12-09 10:00" says:
      | kind   | ordered |
      | number | BS-1002 |
    And a mail from "Bike Shop" on "2026-12-10 09:00" says:
      | kind   | shipped  |
      | parcel | SP778001 |
    When the mails are read
    Then there are 3 open orders
    And the stray from "Bike Shop" may belong to 2 orders
    Given a mail from "Bike Shop" on "2026-12-10 09:20" says:
      | kind   | shipped |
      | number | BS-1002 |
    When the mails are read
    Then there are 2 open orders
    And the order "BS-1002" has the parcels "SP778001"
    And the order "BS-1001" has the parcels ""
    And 4 mails are settled

  Scenario: The courier names the shop's company
    Given a mail from "Northwind Trading Ltd." on "2026-12-10 08:00" says:
      | kind   | shipped  |
      | parcel | SP778001 |
    And the mails were read
    And a mail from "Bike Shop" on "2026-12-10 17:00" says:
      | kind   | shipped                |
      | number | BS-1001                |
      | about  | Northwind Trading Ltd. |
    When the mails are read
    Then the open orders are "Bike Shop"
    And the order "BS-1001" has the parcels "SP778001"
    Given a mail from "Bike Shop" on "2026-12-11 10:00" says:
      | kind   | ordered |
      | number | BS-1002 |
    And a mail from "Northwind Trading Ltd." on "2026-12-12 08:00" says:
      | kind   | shipped   |
      | parcel | SP778002  |
      | about  | Bike Shop |
    When the mails are read
    Then the order "BS-1002" has the parcels "SP778002"

  Scenario: A stray of a shop nobody knows may belong to any order
    Given a mail from "Bike Shop" on "2026-12-09 10:00" says:
      | kind   | ordered |
      | number | BS-1001 |
    And a mail from "Northwind Trading Ltd." on "2026-12-10 08:00" says:
      | kind   | shipped  |
      | parcel | SP778001 |
    When the mails are read
    Then there are 2 open orders
    And the stray from "Northwind Trading Ltd." may belong to 1 orders

  Scenario: The shop confirms it without a number, after the courier
    Given a mail from "Lamp Store" on "2026-12-10 08:00" says:
      | kind   | shipped  |
      | parcel | SP778001 |
    And a mail from "Lamp Store" on "2026-12-10 09:00" says:
      | kind | ordered |
    When the mails are read
    Then there are 1 open orders
    And no order is a stray

  Scenario: The owner says where a stray belongs
    Given a mail from "Bike Shop" on "2026-12-08 10:00" says:
      | kind   | ordered |
      | number | BS-1001 |
    And a mail from "Bike Shop" on "2026-12-09 10:00" says:
      | kind   | ordered |
      | number | BS-1002 |
    And a mail from "Bike Shop" on "2026-12-12 09:00" says:
      | kind   | shipped  |
      | parcel | SP778001 |
    And the mails were read
    When the owner merges the stray into the order "BS-1001"
    Then there are 2 open orders
    And the order "BS-1001" has the parcels "SP778001"
    And "inventory.order.merged" was announced

  Scenario: An order is no stray
    Given a mail from "Bike Shop" on "2026-12-08 10:00" says:
      | kind   | ordered |
      | number | BS-1001 |
    And a mail from "Bike Shop" on "2026-12-09 10:00" says:
      | kind   | ordered |
      | number | BS-1002 |
    And the mails were read
    When the owner merges the order "BS-1001" into the order "BS-1002"
    Then it is not allowed with "NOT_A_STRAY"

  Scenario: Delivered
    Given a mail from "Bike Shop" on "2026-12-10 10:00" says:
      | kind   | shipped  |
      | number | BS-1001  |
      | parcel | SP778001 |
    And a mail from "Bike Shop" on "2026-12-13 14:00" says:
      | kind   | delivered |
      | parcel | SP778001  |
    When the mails are read
    Then the order from "Bike Shop" is "ARRIVED"
    And the order from "Bike Shop" came on "2026-12-13"
    And "inventory.order.arrived" was announced

  Scenario: One of two parcels delivered
    Given a mail from "Bike Shop" on "2026-12-10 10:00" says:
      | kind   | shipped  |
      | number | BS-1001  |
      | parcel | SP778001 |
    And a mail from "Bike Shop" on "2026-12-10 11:00" says:
      | kind   | shipped  |
      | number | BS-1001  |
      | parcel | SP778002 |
    And a mail from "Bike Shop" on "2026-12-13 14:00" says:
      | kind   | delivered |
      | parcel | SP778001  |
    When the mails are read
    Then the order from "Bike Shop" is "SHIPPED"

  Scenario: Canceled by the shop
    Given a mail from "Bike Shop" on "2026-12-10 10:00" says:
      | kind   | ordered |
      | number | BS-1001 |
    And a mail from "Bike Shop" on "2026-12-11 10:00" says:
      | kind   | canceled |
      | number | BS-1001  |
    When the mails are read
    Then no order is open
    And the closed orders are "Bike Shop CANCELED"
    And 2 mails are settled

  Scenario: A mail that comes after the order was closed
    Given a mail from "Bike Shop" on "2026-12-10 10:00" says:
      | kind   | ordered |
      | number | BS-1001 |
    And the mails were read
    And the owner closed the order "BS-1001" as "NEVER_CAME"
    And a mail from "Bike Shop" on "2026-12-13 10:00" says:
      | kind   | invoice |
      | number | BS-1001 |
    When the mails are read
    Then no order is open
    And 2 mails are settled

  Scenario: An order that is in the inventory already
    Given the owner bought from "bike-shop.example" on "2026-12-02":
      | name   |
      | Pedals |
    And its order number is "BS-1001"
    And a mail from "bike-shop.example" on "2026-12-03 10:00" says:
      | kind   | shipped |
      | number | BS-1001 |
    When the mails are read
    Then no order is open

  Scenario Outline: A mail that makes no order
    Given a mail from "Bike Shop" on "2026-12-10 10:00" says:
      | kind | <kind> |
    When the mails are read
    Then no order is open
    And every mail is read

    Examples:
      | kind        |
      | nothing     |
      | other       |
      | canceled    |
      | invoice     |

  Scenario: The lines do not fit the total
    Given a mail from "Bike Shop" on "2026-12-10 10:00" says:
      | kind     | ordered       |
      | number   | BS-1001       |
      | total    | 9990          |
      | products | Pedals 24990  |
    When the mails are read
    Then the order from "Bike Shop" needs a look

  Scenario: A mail nobody can read
    Given a mail from "Bike Shop" on "2026-12-14 08:00" that cannot be read
    When the mails are read
    Then 1 mail waits to be read
    And no order is open
    Given now is "2026-12-14 09:15"
    And the mails were read
    And now is "2026-12-14 09:40"
    When the mails are read
    Then every mail is read
    And the order from "Bike Shop" needs a look

  Scenario: The reader cannot be asked
    Given a mail from "Bike Shop" on "2026-12-14 08:00" says:
      | kind   | ordered |
      | number | BS-1001 |
    And the reader cannot be asked
    When the mails are read
    Then 1 mail waits to be read
    And the reading stopped
    Given the reader can be asked again
    When the mails are read
    Then the open orders are "Bike Shop"

  Rule: The owner is told once when the mails are not read

    Background:
      Given a mail from "Bike Shop" on "2026-12-14 08:00" says:
        | kind   | ordered |
        | number | BS-1001 |

    Scenario: No credit is left
      Given now is "2026-12-14 09:00"
      And the reader has no credit left
      When the mails are read
      Then the owner is told "Order mails are not read: no API credit"
      And the alert says "1 mail waits. They are read by themselves once Anthropic has credit again."
      And a tap on it opens "/orders"
      Given now is "2026-12-15 09:00"
      When the mails are read
      Then nothing is told
      Given the reader can be asked again
      When the mails are read
      Then the open orders are "Bike Shop"
      And nothing is told

    Scenario: It happens again another time
      Given now is "2026-12-14 09:00"
      And the reader has no credit left
      And the mails were read
      And the reader can be asked again
      And the mails were read
      And now is "2026-12-20 09:00"
      And a mail "Your order BS-1002" came from "Bike Shop"
      And the reader has no credit left
      When the mails are read
      Then the owner is told "Order mails are not read: no API credit"

    Scenario: The key is refused
      Given now is "2026-12-14 09:00"
      And the reader refuses the key
      When the mails are read
      Then the owner is told "Order mails are not read: Anthropic key"
      And a tap on it opens "/connections"

    Scenario: What may pass by itself is told only when it lasts
      Given now is "2026-12-14 09:00"
      And the reader cannot be asked
      When the mails are read
      Then nothing is told
      Given now is "2026-12-14 11:59"
      When the mails are read
      Then nothing is told
      Given now is "2026-12-14 12:00"
      When the mails are read
      Then the owner is told "Order mails are not read"
      And the alert says "1 mail waits, for 3 hours now. Anthropic did not answer."
      Given now is "2026-12-14 18:00"
      When the mails are read
      Then nothing is told

    Scenario: Something the owner can help with is told also after an error that lasted
      Given now is "2026-12-14 09:00"
      And the reader cannot be asked
      And the mails were read
      And now is "2026-12-14 12:00"
      And the mails were read
      And the reader has no credit left
      When the mails are read
      Then the owner is told "Order mails are not read: no API credit"
