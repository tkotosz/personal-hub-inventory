Feature: Warranties ending and return windows closing
  In order to act before it is too late
  As the owner
  I want to see the items in use whose warranty or return window ends soon, the soonest first

  Background:
    Given today is "2026-12-14 09:00"
    And the owner has these items:
      | name        | warrantyUntil | returnBy   | status   |
      | Dishwasher  | 2027-01-10    |            |          |
      | Rain jacket |               | 2026-12-16 |          |
      | Old phone   | 2026-12-20    |            | SOLD     |
      | Kettle      | 2028-05-01    |            |          |
      | Toaster     | 2026-12-01    |            |          |

  Scenario: Within 60 days
    When the owner looks at the deadlines within 60 days
    Then the deadlines are:
      | kind     | date       | daysLeft | item        |
      | RETURN   | 2026-12-16 | 2        | Rain jacket |
      | WARRANTY | 2027-01-10 | 27       | Dishwasher  |
