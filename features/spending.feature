Feature: Spending
  In order to know what my hobbies and my home cost
  As the owner
  I want the item prices summed by category or by year

  Rules:
    - Totals are per currency, never converted.
    - Shipping stays on the purchase: only item prices count.
    - A return takes its refund off (the whole price when no amount was given); a sale takes nothing off.
    - The year is the one the item arrived in, else the one it was ordered in.
    - Deleted items do not count; gone ones do.

  Background:
    Given today is "2026-12-14 09:00"
    And the owner has these items:
      | name         | category    | price      | acquiredOn | status   | amount |
      | Frame bag    | Bikepacking | 34.99 EUR  | 2026-11-20 |          |        |
      | Pedals       | Bikepacking | 24990      | 2026-12-02 |          |        |
      | Saddle       | Bikepacking | 39990      | 2025-06    | RETURNED | 30000  |
      | Rain jacket  | Bikepacking | 45990      | 2025       | RETURNED |        |
      | Kettle       | Kitchen     | 12990      | 2024-03-01 | SOLD     | 5000   |
      | Gift mug     | Kitchen     |            | 2024       |          |        |
      | Mistake      | Kitchen     | 99999      | 2026-12-01 |          |        |
    And the owner deleted "Mistake"

  Scenario: By category
    When the owner looks at the spending by category
    Then the spending is:
      | group       | totals                  | items |
      | Bikepacking | 34.99 EUR + 34980.00 HUF | 4     |
      | Kitchen     | 12990.00 HUF            | 2     |

  Scenario: By year
    When the owner looks at the spending by year
    Then the spending is:
      | group | totals                  | items |
      | 2026  | 34.99 EUR + 24990.00 HUF | 2     |
      | 2025  | 9990.00 HUF             | 2     |
      | 2024  | 12990.00 HUF            | 2     |

  Scenario: From one day to another
    When the owner looks at the spending by year from "2026-01-01" to "2026-11-30"
    Then the spending is:
      | group | totals    | items |
      | 2026  | 34.99 EUR | 1     |
