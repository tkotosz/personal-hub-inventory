-- What is on the owner's site. The public API and the addresses of the pictures read these tables and nothing else.

-- A page for each kit that is or was on the site.
CREATE TABLE site_kits (
    kit uuid PRIMARY KEY REFERENCES kits (id) ON DELETE CASCADE,
    -- the last part of its address; kept while it is off the site
    slug TEXT NOT NULL,
    -- null: it is not on the site
    published_at TIMESTAMPTZ,
    -- what the names of its pictures are made with: another one each time it is put on
    picture_key TEXT,
    -- the copy visitors get (KitCopies), and where it is in the list, the lowest one first; null while there is
    -- nothing of it to show
    content TEXT,
    position TEXT,
    CHECK ((published_at IS NULL) = (picture_key IS NULL)),
    CHECK ((content IS NULL) = (position IS NULL)),
    CHECK (content IS NULL OR published_at IS NOT NULL)
);

-- Every slug there ever was: it leads to its kit, also after the kit got another one, and is never given to another.
CREATE TABLE site_kit_slugs (
    slug TEXT PRIMARY KEY,
    -- null when the kit was deleted
    kit uuid REFERENCES site_kits (kit) ON DELETE SET NULL
);

-- The pictures in the copies, and no other. The worker makes each once, from a photo in the hub's files.
CREATE TABLE site_kit_pictures (
    -- 32 hexadecimal characters nobody can guess
    name TEXT PRIMARY KEY,
    kit uuid NOT NULL REFERENCES site_kits (kit) ON DELETE CASCADE,
    file_id TEXT NOT NULL,
    -- WebP, and the size of the large one; null until they are made
    small BYTEA,
    large BYTEA,
    width INTEGER,
    height INTEGER,
    -- when nothing could be made of the file
    tried_at TIMESTAMPTZ
);
CREATE INDEX site_kit_pictures_kit ON site_kit_pictures (kit);
