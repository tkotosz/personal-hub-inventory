Feature: Order alerts
  In order to act on an order in time
  As the owner
  I want to be told when a parcel can be picked up, is there, is late or was canceled

  Rules:
    - Ready to pick up: at once, with the place, the code and the last day; again the day before the last day at 09:00.
    - Delivered: at once, to put it away. Not when the owner said so.
    - Late: at 09:00, 3 days after the day it should come, or 21 days after it was ordered.
    - Canceled by the shop: at once.
    - Each is told once, and nothing more than a day late.

  Scenario: Ready to pick up
    Given today is "2026-12-14 09:30"
    And a mail from "Bike Shop" on "2026-12-14 09:20" says:
      | kind    | ready_to_pick_up |
      | number  | BS-1001          |
      | parcel  | SP778001         |
      | place   | Corner locker    |
      | code    | 4711             |
      | lastDay | 2026-12-17       |
    And the mails were read
    When the order alerts are sent
    Then the owner is told "Ready to pick up: Bike Shop"
    And the alert says "Corner locker. Code 4711. Until 2026-12-17."
    When the order alerts are sent
    Then nothing is told
    Given now is "2026-12-16 08:59"
    When the order alerts are sent
    Then nothing is told
    Given now is "2026-12-16 09:00"
    When the order alerts are sent
    Then the owner is told "Pick it up by tomorrow: Bike Shop"

  Scenario: Delivered
    Given today is "2026-12-14 09:30"
    And a mail from "Bike Shop" on "2026-12-14 09:20" says:
      | kind   | delivered |
      | parcel | SP778001  |
    And the mails were read
    When the order alerts are sent
    Then the owner is told "Delivered: Bike Shop"

  Scenario: The owner said it is there
    Given today is "2026-12-14 09:30"
    And the owner added an order from "Bike Shop" on "2026-12-10"
    And the order from "Bike Shop" arrived
    When the order alerts are sent
    Then nothing is told

  Scenario: Late
    Given today is "2026-12-14 09:00"
    And the owner added an order from "Lamp Store" on "2026-12-10" expected on "2026-12-16"
    And now is "2026-12-19 08:59"
    When the order alerts are sent
    Then nothing is told
    Given now is "2026-12-19 09:00"
    When the order alerts are sent
    Then the owner is told "Still not here: Lamp Store"
    And the alert says "Ordered on 2026-12-10. Expected on 2026-12-16."

  Scenario: Late, no day known
    Given today is "2026-12-14 09:00"
    And the owner added an order from "Lamp Store" on "2026-11-23"
    When the order alerts are sent
    Then the owner is told "Still not here: Lamp Store"

  Scenario: Canceled
    Given today is "2026-12-14 09:30"
    And a mail from "Bike Shop" on "2026-12-10 10:00" says:
      | kind   | ordered |
      | number | BS-1001 |
    And a mail from "Bike Shop" on "2026-12-14 09:20" says:
      | kind   | canceled |
      | number | BS-1001  |
    And the mails were read
    When the order alerts are sent
    Then the owner is told "Canceled: Bike Shop"
    When the order alerts are sent
    Then nothing is told

  Scenario: Old mails read late tell nothing
    Given today is "2026-12-14 09:30"
    And a mail from "Bike Shop" on "2026-12-09 10:00" says:
      | kind   | delivered |
      | parcel | SP778001  |
    And the mails were read
    When the order alerts are sent
    Then nothing is told
