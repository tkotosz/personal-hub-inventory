Feature: Warranty and return reminders
  In order to check a thing while it is still covered, and send it back in time
  As the owner
  I want reminders through the notifier

  Rules:
    - A warranty reminds 30 and 7 days before it runs out, at 09:00.
    - A return window reminds 2 days before its last day and on the day, at 09:00.
    - Only items in use remind; each reminder goes out once.
    - A reminder is not sent late by more than a day, nor for a moment before the item was added.
    - A date changed later gets reminders for the new date.

  Background:
    Given today is "2026-12-01 08:00"
    And the owner has these items:
      | name       | warrantyUntil | returnBy   |
      | Dishwasher | 2026-12-31    |            |
      | Rain jacket|               | 2026-12-10 |

  Scenario: 30 days before the warranty runs out
    Given now is "2026-12-01 09:00"
    When the reminders due are sent
    Then the owner is reminded "Warranty ends in 30 days: Dishwasher"
    And the reminder's link is the page of "Dishwasher"
    When the reminders due are sent
    Then no more reminders are sent

  Scenario: The return window
    Given now is "2026-12-08 09:00"
    When the reminders due are sent
    Then the owner is reminded "Return window closes in 2 days: Rain jacket"
    Given now is "2026-12-10 09:30"
    When the reminders due are sent
    Then the owner is reminded "Last day to send back: Rain jacket"

  Scenario: A gone item does not remind
    Given the owner marked "Rain jacket" as "RETURNED"
    And now is "2026-12-08 09:00"
    When the reminders due are sent
    Then no reminder is sent

  Scenario: A worker that was down sends no stale reminders
    Given now is "2026-12-02 09:01"
    When the reminders due are sent
    Then no reminder is sent

  Scenario: A warranty extended later reminds for the new day
    Given now is "2026-12-01 09:00"
    And the reminders due were sent
    When the owner changes "Dishwasher" with:
      | warrantyUntil | 2027-12-31 |
    Then the next reminder of "Dishwasher" is at "2027-12-01 09:00"
