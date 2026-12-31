-- What one piece weighs in grams and where that is from (SCALE, MAKER), what the owner thinks of it,
-- and which of its links is its official page (an entry's id; no reference, as entries are only
-- marked removed).
ALTER TABLE items
    ADD COLUMN weight_grams INTEGER,
    ADD COLUMN weight_from TEXT,
    ADD COLUMN about TEXT,
    ADD COLUMN official_link_id uuid;
