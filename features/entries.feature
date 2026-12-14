Feature: An item's notes, links and files
  In order to keep what belongs to an item with it
  As the owner
  I want to add notes, links and files to its timeline

  Rules:
    - A note is 1 to 10000 characters; a link an http or https address with an optional title.
    - A file is one the files service keeps (its id, path and name), with a role: RECEIPT, WARRANTY, MANUAL, PHOTO or OTHER.
    - The first photo is the item's picture.
    - Entries are found by search: notes, link titles, file names.

  Background:
    Given today is "2026-12-14 09:00"
    And the owner has the item "Road bike"

  Scenario: Notes, a link and photos, newest first
    When the owner adds the note "Chain replaced at 3 000 km" to "Road bike"
    And the owner adds the link "https://manuals.example/roadbike-2024" titled "Owner's manual" to "Road bike"
    And the owner adds the file "inventory/road-bike/side.jpg" as "PHOTO" to "Road bike"
    And the owner adds the file "inventory/road-bike/front.jpg" as "PHOTO" to "Road bike"
    Then the timeline of "Road bike" shows "FILE, FILE, LINK, NOTE"
    And the picture of "Road bike" is "side.jpg"
    And the search document of "Road bike" says "Chain replaced"
    And the search document of "Road bike" says "Owner's manual"
    And the items found by "front.jpg" are "Road bike"

  Scenario: An entry taken out
    Given the owner added the note "Wrong bike" to "Road bike"
    When the owner removes the note "Wrong bike"
    Then the timeline of "Road bike" shows ""

  Scenario Outline: What is refused
    When the owner adds the <entry> to "Road bike"
    Then it is refused with "<code>"

    Examples:
      | entry                                   | code          |
      | link "javascript:alert(1)" titled "x"   | INVALID_ENTRY |
      | note " "                                | INVALID_ENTRY |
      | file "" as "PHOTO"                      | INVALID_FILE  |
      | file "inventory/x.jpg" as "SELFIE"      | INVALID_FILE  |
