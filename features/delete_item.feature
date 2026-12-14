Feature: Delete and restore an item
  In order to remove an item added by mistake
  As the owner
  I want to delete it, restorable for 30 days

  Rules:
    - Gone is not deleted: delete is for mistakes.
    - A deleted item leaves every list and search, and is restorable.
    - An item deleted more than 30 days ago is purged.
    - Search can ask for every document again.

  Background:
    Given today is "2026-12-14 09:00"
    And the owner has the item "Kettle"

  Scenario: Deleted and restored
    When the owner deletes "Kettle"
    Then the items in use are ""
    And the deleted items are "Kettle"
    And the search document of "Kettle" is gone
    When the owner restores "Kettle"
    Then the items in use are "Kettle"
    And the search document of "Kettle" says "Kettle"

  Scenario: Purged after 30 days
    Given the owner deleted "Kettle"
    And now is "2027-01-14 09:01"
    When the items deleted long ago are purged
    Then "Kettle" is purged

  Scenario: Search asks for every document again
    When search asks for every document again
    Then the reindex is answered with 1 document
