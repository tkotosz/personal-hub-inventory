-- Items, their purchases and categories, their timelines (entries), the purchases' files, the
-- links to matters, the reminders sent; and the tables of the event outbox
-- (tkotosz/cloudevents-outbox, Pdo\): events waiting to be sent, and the events the consumer
-- handled (for deduplication). Amounts are in minor units with their currency.
CREATE TABLE categories (
    id uuid PRIMARY KEY,
    name TEXT NOT NULL,
    -- the name folded (case and accents ignored): one category per name
    key TEXT NOT NULL UNIQUE
);

CREATE TABLE purchases (
    id uuid PRIMARY KEY,
    shop TEXT NOT NULL,
    seller TEXT,
    order_number TEXT,
    ordered_on DATE NOT NULL,
    total_minor BIGINT,
    total_currency TEXT,
    order_link TEXT,
    created_at TIMESTAMPTZ NOT NULL,
    updated_at TIMESTAMPTZ NOT NULL
);

CREATE TABLE items (
    id uuid PRIMARY KEY,
    name TEXT NOT NULL,
    brand TEXT,
    model TEXT,
    details TEXT,
    serial_number TEXT,
    quantity INTEGER NOT NULL,
    category_id uuid REFERENCES categories (id) ON DELETE SET NULL,
    location TEXT,
    acquired TEXT NOT NULL,
    -- a day, a month or a year: YYYY-MM-DD, YYYY-MM or YYYY
    acquired_on TEXT,
    purchase_id uuid REFERENCES purchases (id) ON DELETE SET NULL,
    price_minor BIGINT,
    price_currency TEXT,
    warranty_until DATE,
    warranty_note TEXT,
    return_by DATE,
    status TEXT NOT NULL,
    gone_on DATE,
    gone_minor BIGINT,
    gone_currency TEXT,
    created_at TIMESTAMPTZ NOT NULL,
    updated_at TIMESTAMPTZ NOT NULL,
    deleted_at TIMESTAMPTZ
);
CREATE INDEX items_purchase ON items (purchase_id);
CREATE INDEX items_category ON items (category_id);

CREATE TABLE entries (
    id uuid PRIMARY KEY,
    item_id uuid NOT NULL REFERENCES items (id) ON DELETE CASCADE,
    kind TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL,
    text TEXT,
    url TEXT,
    title TEXT,
    file_id TEXT,
    file_path TEXT,
    file_name TEXT,
    media_type TEXT,
    size BIGINT,
    role TEXT,
    removed_at TIMESTAMPTZ
);
CREATE INDEX entries_item ON entries (item_id);

CREATE TABLE purchase_files (
    id uuid PRIMARY KEY,
    purchase_id uuid NOT NULL REFERENCES purchases (id) ON DELETE CASCADE,
    file_id TEXT NOT NULL,
    file_path TEXT NOT NULL,
    file_name TEXT NOT NULL,
    media_type TEXT,
    size BIGINT,
    role TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL
);
CREATE INDEX purchase_files_purchase ON purchase_files (purchase_id);

-- matters live in the matters service: their ids are kept here without a reference
CREATE TABLE item_matters (
    item_id uuid NOT NULL REFERENCES items (id) ON DELETE CASCADE,
    matter_id uuid NOT NULL,
    created_at TIMESTAMPTZ NOT NULL,
    PRIMARY KEY (item_id, matter_id)
);
CREATE INDEX item_matters_matter ON item_matters (matter_id);

CREATE TABLE sent_reminders (
    item_id uuid NOT NULL REFERENCES items (id) ON DELETE CASCADE,
    kind TEXT NOT NULL,
    day DATE NOT NULL,
    step TEXT NOT NULL,
    sent_at TIMESTAMPTZ NOT NULL,
    PRIMARY KEY (item_id, kind, day, step)
);

CREATE TABLE outbox (
    id VARCHAR(36) PRIMARY KEY,
    type VARCHAR(255) NOT NULL,
    event TEXT NOT NULL,
    recorded_at VARCHAR(32) NOT NULL
);

CREATE TABLE processed_events (
    consumer VARCHAR(255) NOT NULL,
    event_id VARCHAR(255) NOT NULL,
    processed_at VARCHAR(32) NOT NULL,
    PRIMARY KEY (consumer, event_id)
);
