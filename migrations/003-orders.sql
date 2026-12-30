-- Orders on their way, and the mails they are known from. An order is read and written whole: its
-- products, parcels, mails and sent notifications are kept as JSON beside the columns it is found by.
CREATE TABLE orders (
    id uuid PRIMARY KEY,
    shop TEXT NOT NULL,
    order_number TEXT,
    ordered_on DATE NOT NULL,
    expected_on DATE,
    total_minor BIGINT,
    total_currency TEXT,
    lines JSONB NOT NULL,
    parcels JSONB NOT NULL,
    mails JSONB NOT NULL,
    notified JSONB NOT NULL,
    needs_look BOOLEAN NOT NULL,
    shipped_at TIMESTAMPTZ,
    marked_arrived_on DATE,
    closed_as TEXT,
    closed_at TIMESTAMPTZ,
    purchase_id uuid REFERENCES purchases (id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL,
    updated_at TIMESTAMPTZ NOT NULL
);
CREATE INDEX orders_open ON orders (ordered_on) WHERE closed_as IS NULL;
CREATE INDEX orders_closed ON orders (closed_at) WHERE closed_as IS NOT NULL;

-- Mails given to be read, by their id in the owner's mailbox. Once read, only the id and the moment
-- stay: the mail's words are forgotten.
CREATE TABLE order_mails (
    id TEXT PRIMARY KEY,
    received_at TIMESTAMPTZ NOT NULL,
    -- the mail (sender, subject, text, attachment names) until it was read
    mail JSONB,
    attempts INTEGER NOT NULL,
    next_try_at TIMESTAMPTZ NOT NULL,
    read_at TIMESTAMPTZ
);
CREATE INDEX order_mails_waiting ON order_mails (received_at) WHERE read_at IS NULL;
