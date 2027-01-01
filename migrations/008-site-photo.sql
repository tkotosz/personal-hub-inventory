-- Which of an item's photos visitors of the owner's site see: an entry's id (no reference, as with official_link_id).
-- Null until the owner chooses one, so the copies made before lose the pictures nobody chose.
ALTER TABLE items ADD COLUMN site_photo_id uuid;
