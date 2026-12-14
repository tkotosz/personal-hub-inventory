Feature: Categories
  In order to see my things by kind
  As the owner
  I want a flat list of categories I keep: one per item

  Rules:
    - A category's name is 1 to 60 characters and names one category, case and accents ignored.
    - A rename reaches its items' search documents.
    - Only a category no item is in can be deleted.

  Background:
    Given today is "2026-12-14 09:00"

  Scenario: Created, renamed, and listed with how many items each has
    Given the owner has these items:
      | name        | category |
      | Pedals      | Bike     |
      | Bike lights | Bike     |
      | Kettle      | Kitchen  |
    When the owner renames the category "Bike" to "Cycling"
    And the owner creates the category "Running"
    Then the categories are "Cycling (2), Kitchen (1), Running (0)"
    And the search document of "Pedals" says "Cycling"

  Scenario: A name in use is refused
    Given the owner created the category "Kitchen"
    When the owner creates the category "KITCHEN"
    Then it is not allowed with "CATEGORY_EXISTS"

  Scenario: Deleted when empty
    Given the owner created the category "Running"
    When the owner deletes the category "Running"
    Then the categories are ""

  Scenario: Not while items are in it
    Given the owner has the item "Kettle" with:
      | category | Kitchen |
    When the owner deletes the category "Kitchen"
    Then it is not allowed with "CATEGORY_NOT_EMPTY"
