-- The owner's kits: what they take along, or what a bike is made of. A kit is read and written whole,
-- so what it holds is kept as JSON; version counts the writings, and no writing overwrites another
-- it did not know of. The items it points to have no reference: one purged since is not shown.
CREATE TABLE kits (
    id uuid PRIMARY KEY,
    version INTEGER NOT NULL,
    name TEXT NOT NULL,
    content JSONB NOT NULL,
    created_at TIMESTAMPTZ NOT NULL,
    updated_at TIMESTAMPTZ NOT NULL
);
