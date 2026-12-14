Feature: Find items
  In order to find a thing again
  As the owner (or Claude)
  I want to list my items by category, location and status, and find them by words

  Rules:
    - Every word must be found, case and accents ignored: in the name, brand, model, details, serial number, purchase, category, location, notes, link titles and file names.
    - The lists show items in use by default, the latest arrived first.
    - Locations already used are suggested, the most used first.

  Background:
    Given today is "2026-12-14 09:00"
    And the owner has these items:
      | name          | brand   | location            | category    | acquiredOn | status |
      | Frame bag     | Ortlieb | bikepacking box     | Bikepacking | 2026-11-20 |        |
      | Handlebar bag | Ortlieb | Bikepacking box     | Bikepacking | 2026-10-01 |        |
      | Kávéfőző      | Bialetti| kitchen             | Kitchen     | 2020       |        |
      | Old saddle    |         | garage              | Bikepacking | 2019       | SOLD   |

  Scenario: By words, case and accents ignored, gone ones too
    When the owner looks for "kavefozo"
    Then the items found are "Kávéfőző"
    When the owner looks for "ortlieb bag frame"
    Then the items found are "Frame bag"
    When the owner looks for "bikepacking"
    Then the items found are "Frame bag, Handlebar bag, Old saddle"

  Scenario: By location and category, in use only
    When the owner lists the items at "BIKEPACKING BOX"
    Then the items found are "Frame bag, Handlebar bag"
    When the owner lists the items in the category "Bikepacking"
    Then the items found are "Frame bag, Handlebar bag"

  Scenario: The locations in use
    Then the locations are "bikepacking box (2), kitchen (1)"
