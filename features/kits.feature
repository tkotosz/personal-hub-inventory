Feature: Kits
  In order to know what I take along, and what it weighs
  As the owner
  I want lists of my things in groups and bags, which only point at the items

  Rules:
    - A kit is written whole. It is not overwritten by a writing that did not know of the last one.
    - A line is an item, or a thing in words that is not in the inventory. An item's weight is its own.
    - An item is in a kit once: again only as another part of it, or for another variant.
    - A sum has the weights of the lines taken, times how many: carried and worn apart. The lines
      without a weight are counted beside it.
    - A line for one variant counts only in that variant's sum.
    - An item that is gone or in the trash stays on the list, and is not counted.
    - The kit of a bike weighs what the bike does as a whole; its lines are not added up.
    - A bag's own weight counts only when it is on the list like any other thing.
    - Each kit is a search document.

  Background:
    Given today is "2026-12-14 09:00"
    And the owner has these items:
      | name     | brand  | weight     |
      | Tent     | Nordal | 1240 MAKER |
      | Stove    | Emberly | 75 SCALE  |
      | Shoes    | Trekko | 410 SCALE  |
      | Headlamp | Luxo   |            |

  Scenario: What a kit weighs, carried and worn apart
    When the owner saves the kit "Weekend" with:
      | group    | item     | name  | weight   | quantity | worn |
      | Sleeping | Tent     |       |          |          |      |
      | Kitchen  | Stove    |       |          |          |      |
      | Kitchen  |          | Spoon | 12 SCALE | 2        |      |
      | Clothes  | Shoes    |       |          | 2        | yes  |
      | Clothes  | Headlamp |       |          |          | yes  |
      | Clothes  |          | Socks |          | 3        |      |
    Then the kit "Weekend" weighs "1339 g carried, 820 g worn, 1 + 1 not weighed"
    And the group "Kitchen" of "Weekend" weighs "99 g carried, 0 g worn"
    And the groups of "Weekend" are "Sleeping, Kitchen, Clothes"
    And "inventory.kit.created" was announced for the kit "Weekend"
    And the search document of the kit "Weekend" says "Spoon"

  Scenario: What it weighs follows the items
    Given the owner saved the kit "Weekend" with:
      | group    | item  |
      | Sleeping | Tent  |
      | Kitchen  | Stove |
    When the owner changes "Tent" with:
      | weight | 1132 SCALE |
    Then the kit "Weekend" weighs "1207 g carried, 0 g worn"

  Scenario: Bags, and a thing packed in two of them
    When the owner saves the kit "Weekend" with the bags "Front basket; Seat pack" and:
      | group    | item  | part   | weight    | bag            |
      | Sleeping | Tent  | sheets | 890 SCALE | Seat pack      |
      | Sleeping | Tent  | poles  | 350 SCALE | Front basket   |
      | Kitchen  | Stove |        |           | Front basket   |
    Then the bag "Front basket" of "Weekend" weighs "425 g carried, 0 g worn"
    And the bag "Seat pack" of "Weekend" weighs "890 g carried, 0 g worn"
    And the kit "Weekend" weighs "1315 g carried, 0 g worn"

  Scenario: A bag that is an item itself
    Given the owner has the item "Seat pack" with:
      | weight | 280 SCALE |
    When the owner saves the kit "Weekend" with the item "Seat pack" as a bag and:
      | group    | item | bag       |
      | Sleeping | Tent | Seat pack |
    Then the kit "Weekend" weighs "1240 g carried, 0 g worn"
    And "Seat pack" is in the kits "Weekend"

  Scenario: One kit for two seasons
    When the owner saves the kit "Hiking" with the variants "Summer, Winter" and:
      | group   | item  | name   | weight    | quantity | variant |
      | Kitchen | Stove |        |           |          |         |
      | Clothes |       | Cap    | 40 SCALE  |          | Summer  |
      | Clothes |       | Mitts  | 90 SCALE  |          | Winter  |
      | Clothes | Shoes |        |           | 1        | Summer  |
      | Clothes | Shoes |        |           | 2        | Winter  |
    Then the kit "Hiking" weighs in "Summer" "525 g carried, 0 g worn"
    And the kit "Hiking" weighs in "Winter" "985 g carried, 0 g worn"

  Scenario: An item that is gone stays on the list, and is not counted
    Given the owner saved the kit "Weekend" with:
      | group    | item  |
      | Sleeping | Tent  |
      | Kitchen  | Stove |
    When the owner marks "Tent" as "BROKEN"
    Then the kit "Weekend" weighs "75 g carried, 0 g worn"
    And the kit "Weekend" lists "Tent (not taken), Stove"

  Scenario: An item in the trash comes back with its line
    Given the owner saved the kit "Weekend" with:
      | group    | item  |
      | Sleeping | Tent  |
      | Kitchen  | Stove |
    When the owner deletes "Tent"
    Then the kit "Weekend" lists "Tent (not taken), Stove"
    When the owner restores "Tent"
    Then the kit "Weekend" lists "Tent, Stove"

  Scenario: An item purged for good is no longer on the list
    Given the owner saved the kit "Weekend" with:
      | group    | item  |
      | Sleeping | Tent  |
      | Kitchen  | Stove |
    And the owner deletes "Tent"
    And today is "2027-02-14 09:00"
    When the items deleted long ago are purged
    Then the kit "Weekend" lists "Stove"
    And the kit "Weekend" weighs "75 g carried, 0 g worn"

  Scenario: The kit of a bike weighs what the bike does
    Given the owner has the item "Gravel bike" with:
      | weight | 9850 SCALE |
    When the owner saves the kit "Gravel bike" of the item "Gravel bike" with:
      | group  | item | name  | weight    |
      | Wheels |      | Tires | 980 MAKER |
      | Wheels |      | Rims  |           |
    Then the kit "Gravel bike" weighs "9850 g carried, 0 g worn"
    And the group "Wheels" of "Gravel bike" weighs "980 g carried, 0 g worn, 1 + 0 not weighed"
    And "Gravel bike" is in the kits "Gravel bike"

  Scenario: The kits an item is in
    Given the owner saved the kit "Weekend" with:
      | group   | item  |
      | Kitchen | Stove |
    And the owner saved the kit "Alps" with:
      | group    | item  |
      | Kitchen  | Stove |
      | Sleeping | Tent  |
    Then "Stove" is in the kits "Alps, Weekend"
    And "Tent" is in the kits "Alps"
    And "Shoes" is in the kits ""

  Scenario: One more thing, in a group that is there or a new one
    Given the owner saved the kit "Weekend" with:
      | group   | item  |
      | Kitchen | Stove |
    When the owner adds "Tent" to the group "Sleeping" of the kit "Weekend"
    And the owner adds "Headlamp" to the group "kitchen" of the kit "Weekend"
    Then the kit "Weekend" lists "Stove, Headlamp, Tent"
    And the groups of "Weekend" are "Kitchen, Sleeping"
    And "inventory.kit.updated" was announced for the kit "Weekend"
    When the owner adds "Tent" to the group "Kitchen" of the kit "Weekend"
    Then it is refused at "input.line.itemId" with "ALREADY_IN_KIT"

  Scenario: One group too many
    Given the owner saved the kit "Weekend" with 30 groups
    When the owner adds "Tent" to the group "Sleeping" of the kit "Weekend"
    Then it is refused at "input.group" with "TOO_MANY"

  Scenario: A kit changed meanwhile is not overwritten
    Given the owner saved the kit "Weekend" with:
      | group   | item  |
      | Kitchen | Stove |
    And the owner adds "Tent" to the group "Sleeping" of the kit "Weekend"
    When the owner saves the kit "Weekend" from its version 1 with:
      | group   | item     |
      | Kitchen | Headlamp |
    Then it is not allowed with "KIT_CHANGED"
    And the kit "Weekend" lists "Stove, Tent"
    When the owner saves the kit "Weekend" from its version 2 with:
      | group   | item     |
      | Kitchen | Headlamp |
    Then the kit "Weekend" lists "Headlamp"

  Scenario: A kit deleted, its items stay
    Given the owner saved the kit "Weekend" with:
      | group   | item  |
      | Kitchen | Stove |
    When the owner deletes the kit "Weekend"
    Then there is no kit "Weekend"
    And the search document of the kit "Weekend" is gone
    And the items found by "Stove" are "Stove"
    When the owner deletes the kit "Weekend"
    Then it is not found

  Scenario Outline: What is refused
    When the owner saves the kit "<kit>" with the bags "Seat pack" and:
      | group   | item   | name   | weight   | quantity   | bag   | part   | variant   |
      | Kitchen | <item> | <name> | <weight> | <quantity> | <bag> | <part> | <variant> |
      | Kitchen | Stove  |        |          |            |       |        |           |
    Then it is refused at "input.<path>" with "<code>"

    Examples:
      | kit     | item  | name  | weight   | quantity | bag  | part  | variant | path                    | code             |
      |         | Tent  |       |          |          |      |       |         | name                    | INVALID_NAME     |
      | Weekend |       |       |          |          |      |       |         | groups.0.lines.0.name   | INVALID_NAME     |
      | Weekend | Tent  |       | 5 SCALE  |          |      |       |         | groups.0.lines.0.weight | INVALID_WEIGHT   |
      | Weekend |       | Spoon | 0 SCALE  |          |      |       |         | groups.0.lines.0.weight.grams | INVALID_WEIGHT |
      | Weekend | Tent  |       |          | 0        |      |       |         | groups.0.lines.0.quantity | INVALID_QUANTITY |
      | Weekend | Tent  |       |          |          | Pail |       |         | groups.0.lines.0.bag    | NO_SUCH_BAG      |
      | Weekend | Tent  |       |          |          |      |       | Winter  | groups.0.lines.0.variant | NO_SUCH_VARIANT |
      | Weekend | Stove |       |          |          |      |       |         | groups.0.lines.1.itemId | ALREADY_IN_KIT   |
      | Weekend | Stove |       |          |          |      | burner |        | groups.0.lines.1.itemId | ALREADY_IN_KIT   |
      | Weekend | ?     |       |          |          |      |       |         | groups.0.lines.0.itemId | NO_SUCH_ITEM     |

  Scenario: A name is there once
    When the owner saves the kit "Weekend" with the bags "Seat pack; seat pack" and:
      | group   | item  |
      | Kitchen | Stove |
    Then it is refused at "input.bags.1" with "NAME_USED_TWICE"
