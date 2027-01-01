Feature: Photos of a kit
  In order to see where everything goes when I pack
  As the owner
  I want a photo or two of a kit all packed, with each bag outlined

  Rules:
    - A kit has at most two photos. They are kept in the hub's files, in this service's folder.
    - An outline is of one of the kit's bags, and there once on a photo. It is drawn elsewhere, and given.
    - Writing the kit without its photos leaves them as they are. A bag with an outline is not renamed or taken
      out that way: its outline would be of nothing.

  Background:
    Given today is "2026-12-14 09:00"
    And the owner saves the kit "Weekend" with the bags "Front basket; Seat pack" and:
      | group   | name  | bag       |
      | Kitchen | Spoon | Seat pack |

  Scenario: Two photos with outlines
    When the owner gives the kit "Weekend" these photos:
      | file      | title          | outlines                                                      |
      | left.jpg  | From the left  | Seat pack: M10 10C20 10 30 20 30 30Z; Front basket: M50 50L60 60Z |
      | front.jpg | From the front |                                                               |
    Then the photos of "Weekend" are "left.jpg (Seat pack, Front basket), front.jpg"
    And "inventory.kit.updated" was announced for the kit "Weekend"

  Scenario: They stay when the kit is written without them
    Given the owner gave the kit "Weekend" these photos:
      | file     | outlines                  |
      | left.jpg | Seat pack: M10 10L30 30Z  |
    When the owner saves "Weekend" again with the bags "Seat pack, Top tube bag"
    Then the photos of "Weekend" are "left.jpg (Seat pack)"
    When the owner saves "Weekend" again with the bags "Saddle bag"
    Then it is refused at "input.bags" with "BAG_ON_PHOTO"
    When the owner gives the kit "Weekend" no photos
    And the owner saves "Weekend" again with the bags "Saddle bag"
    Then the photos of "Weekend" are ""

  Scenario: Photos for a kit that changed meanwhile
    Given the owner saves "Weekend" again with the bags "Seat pack"
    When the owner gives version 1 of the kit "Weekend" the photo "left.jpg"
    Then it is not allowed with "KIT_CHANGED"
    And the photos of "Weekend" are ""

  Scenario: At most two
    When the owner gives the kit "Weekend" these photos:
      | file      |
      | left.jpg  |
      | front.jpg |
      | back.jpg  |
    Then it is refused at "photos" with "TOO_MANY"

  Scenario Outline: What is refused
    When the owner gives the kit "Weekend" these photos:
      | file     | folder   | width   | outlines   |
      | left.jpg | <folder> | <width> | <outlines> |
    Then it is refused at "photos.0.<path>" with "<code>"

    Examples:
      | folder | width | outlines                                    | path            | code            |
      | inbox  |       |                                             | path            | INVALID_FILE    |
      |        | 0     |                                             | width           | INVALID_SIZE    |
      |        |       | Seat pack: M10 10L30 30                     | outlines.0.path | INVALID_OUTLINE |
      |        |       | Seat pack: M10 10L3000 30Z                  | outlines.0.path | INVALID_OUTLINE |
      |        |       | Pail: M10 10L30 30Z                         | outlines.0.bag  | NO_SUCH_BAG     |
      |        |       | Seat pack: M1 1L3 3Z; Seat pack: M1 1L3 3Z  | outlines.1.bag  | NAME_USED_TWICE |
