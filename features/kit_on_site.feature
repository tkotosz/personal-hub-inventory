Feature: Kits on the owner's site
  In order to show others what I take along, and what my bikes are made of
  As the owner
  I want to say of each kit whether visitors of my site see it

  Rules:
    - No kit is on the site until the owner puts it there.
    - Visitors get a copy: what things are called, what they weigh, what the owner thinks of them, their official
      page and a picture. Never a price, a shop, a number, a place, a day or a note.
    - Private things are not in it, and it does not say that there are any. What is gone is not in it either.
    - The copy follows every change of the kit and its items at once.
    - An address is a kit's for good: the one it had before leads to it, and no other kit gets it.
    - A kit with nothing left that visitors may see is not shown until there is something again.
    - Of a thing they see the photo the owner chose for them, and no other (site_photo.feature).
    - Pictures are made small from the photos in the hub's files, soon after. One whose photo is replaced, moved or
      deleted there is gone, and made again if it can be.
    - A line is private for itself: the same thing in another line or kit is still shown. The owner is told of it.

  Background:
    Given today is "2026-12-14 09:00"
    And the owner has these items:
      | name  | brand   | weight     | about          | price   | location |
      | Tent  | Nordal  | 1240 MAKER | Dry in any rain | 300 EUR | garage   |
      | Stove | Emberly | 75 SCALE   |                | 50 EUR  | garage   |
    And the owner saved the kit "Weekend by bike" with:
      | group    | item  | name  | weight   | worn | private |
      | Sleeping | Tent  |       |          |      |         |
      | Kitchen  | Stove |       |          |      |         |
      | Kitchen  |       | Cup   |          |      |         |
      | Mine     |       | Pills | 30 SCALE |      | yes     |

  Scenario: Put on the site
    Then visitors see no kits
    When the owner puts the kit "Weekend by bike" on the site
    Then the kit "Weekend by bike" is on the site at "https://example.org/gear/weekend-by-bike"
    And visitors see the kits "Weekend by bike"
    And visitors read at "weekend-by-bike" the things "Sleeping: Tent; Kitchen: Stove, Cup"
    And visitors read at "weekend-by-bike" that it weighs "1315 g carried, 0 g worn, 1 + 0 not weighed"
    And "inventory.kit.updated" was announced for the kit "Weekend by bike"

  Scenario: A thing that is private in another line or kit is shown, and the owner is told
    Given the owner saved the kit "Two nights" with:
      | group    | item  | part  | private |
      | Sleeping | Tent  | poles |         |
      | Sleeping | Tent  | pegs  | yes     |
      | Kitchen  | Stove |       | yes     |
    And the owner put the kit "Two nights" on the site
    And the owner put the kit "Weekend by bike" on the site
    Then visitors read at "two-nights" the things "Sleeping: Tent"
    And visitors read at "weekend-by-bike" the things "Sleeping: Tent; Kitchen: Stove, Cup"
    And visitors can see in the kit "Two nights" what is private elsewhere: "Tent"
    And visitors can see in the kit "Weekend by bike" what is private elsewhere: "Tent, Stove"
    When the owner marks "Stove" as "SOLD"
    Then visitors can see in the kit "Weekend by bike" what is private elsewhere: "Tent"
    When the owner deletes the kit "Two nights"
    Then visitors can see in the kit "Weekend by bike" what is private elsewhere: ""

  Scenario: The bike of a kit can be private elsewhere too
    Given the owner has the item "Gravel bike"
    And the owner saves the kit "A gravel bike" of the item "Gravel bike" with:
      | group  | name  |
      | Wheels | Tires |
    And the owner saved the kit "Day out" with:
      | group | item        | private |
      | Bike  | Gravel bike | yes     |
    Then visitors can see in the kit "A gravel bike" what is private elsewhere: "Gravel bike"
    And visitors can see in the kit "Day out" what is private elsewhere: ""

  Scenario: What they read follows every change
    Given the owner put the kit "Weekend by bike" on the site
    When the owner changes "Tent" with:
      | weight | 1132 SCALE |
    Then visitors read at "weekend-by-bike" that it weighs "1207 g carried, 0 g worn, 1 + 0 not weighed"
    When the owner marks "Stove" as "SOLD"
    Then visitors read at "weekend-by-bike" the things "Sleeping: Tent; Kitchen: Cup"
    When the owner deletes "Tent"
    Then visitors read at "weekend-by-bike" the things "Kitchen: Cup"
    When the owner restores "Tent"
    Then visitors read at "weekend-by-bike" the things "Sleeping: Tent; Kitchen: Cup"
    When the owner deletes the kit "Weekend by bike"
    Then visitors see no kits

  Scenario: Taken off the site
    Given the owner put the kit "Weekend by bike" on the site at "weekend"
    When the owner takes the kit "Weekend by bike" off the site
    Then visitors see no kits
    And there is nothing for visitors at "weekend"
    And the kit "Weekend by bike" is not on the site
    When the owner puts the kit "Weekend by bike" on the site
    Then the kit "Weekend by bike" is on the site at "https://example.org/gear/weekend"

  Scenario: Another address
    Given the owner put the kit "Weekend by bike" on the site
    And the owner saved the kit "Weekend, by bike" with:
      | group   | item  |
      | Kitchen | Stove |
    When the owner puts the kit "Weekend by bike" on the site at "two-nights"
    Then visitors find "Weekend by bike" at "two-nights"
    And visitors find "Weekend by bike" at "weekend-by-bike"
    When the owner puts the kit "Weekend, by bike" on the site at "weekend-by-bike"
    Then it is refused at "input.slug" with "SLUG_TAKEN"
    When the owner puts the kit "Weekend, by bike" on the site
    Then the kit "Weekend, by bike" is on the site at "https://example.org/gear/weekend-by-bike-2"
    When the owner puts the kit "Weekend, by bike" on the site at "Two Nights"
    Then it is refused at "input.slug" with "INVALID_SLUG"

  Scenario: Nothing to show
    Given the owner saved the kit "Mine" with:
      | group | name  | private |
      | All   | Pills | yes     |
    When the owner puts the kit "Mine" on the site
    Then it is not allowed with "NOTHING_TO_SHOW"
    And visitors see no kits

  Scenario: Nothing to show any more
    Given the owner saved the kit "Kitchen" with:
      | group | item  |
      | All   | Stove |
    And the owner put the kit "Kitchen" on the site
    When the owner marks "Stove" as "BROKEN"
    Then visitors see no kits
    And the kit "Kitchen" is on the site, but not shown
    When the owner marks "Stove" in use again
    Then visitors see the kits "Kitchen"

  Scenario: A bike, and what takes it along
    Given the owner has the item "Gravel bike" with:
      | weight | 9850 SCALE |
    And the owner saves the kit "A gravel bike" of the item "Gravel bike" with:
      | group  | name  | weight    | private |
      | Wheels | Tires | 980 MAKER |         |
      | Locks  | Lock  | 400 SCALE | yes     |
    And the owner saved the kit "Day out" with:
      | group | item        | worn |
      | Bike  | Gravel bike | yes  |
    When the owner puts the kit "A gravel bike" on the site
    And the owner puts the kit "Day out" on the site
    Then visitors see the kits "Day out, A gravel bike"
    And visitors read at "a-gravel-bike" that it weighs "9850 g carried, 0 g worn"
    And visitors read at "a-gravel-bike" that it is taken along for "Day out"
    When the owner marks "Gravel bike" as "SOLD"
    Then visitors see no kits

  Scenario: Pictures are made small, soon after
    Given the owner adds the file "inventory/tent.jpg" as "PHOTO" to "Tent"
    And the owner chose the photo "tent.jpg" of "Tent" for the site
    And the owner gave the kit "Weekend by bike" these photos:
      | file     | title         |
      | left.jpg | From the left |
    When the owner puts the kit "Weekend by bike" on the site
    Then "Tent" has no picture at "weekend-by-bike"
    And there are 0 photos at "weekend-by-bike"
    When the missing pictures are made
    Then the picture of "Tent" at "weekend-by-bike" is made of "tent.jpg"
    And there are 1 photos at "weekend-by-bike"
    When the owner takes the kit "Weekend by bike" off the site
    Then that picture is gone

  Scenario: A photo that is replaced
    Given the owner adds the file "inventory/tent.jpg" as "PHOTO" to "Tent"
    And the owner chose the photo "tent.jpg" of "Tent" for the site
    And the owner put the kit "Weekend by bike" on the site
    And the missing pictures are made
    And the picture of "Tent" at "weekend-by-bike" is made of "tent.jpg"
    When the file of "Tent" is replaced by "blurred.jpg"
    Then that picture is gone
    And "Tent" has no picture at "weekend-by-bike"
    When the missing pictures are made
    Then the picture of "Tent" at "weekend-by-bike" is made of "blurred.jpg"

  Scenario: A file nothing can be made of is tried again a day later
    Given the owner adds the file "inventory/tent.jpg" as "PHOTO" to "Tent"
    And the owner chose the photo "tent.jpg" of "Tent" for the site
    And the file of "Tent" cannot be read
    And the owner put the kit "Weekend by bike" on the site
    When the missing pictures are made
    Then 0 pictures were made, and 1 could not be
    When the missing pictures are made
    Then 0 pictures were made, and 0 could not be
    Given today is "2026-12-15 09:00"
    When the missing pictures are made
    Then 0 pictures were made, and 1 could not be
