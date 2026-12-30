-- Since when the mails about orders are not read, and the last notification sent of it (its key).
-- At most one row; none while they are read.
CREATE TABLE order_reading_stop (
    only_one BOOLEAN PRIMARY KEY DEFAULT TRUE CHECK (only_one),
    since TIMESTAMPTZ NOT NULL,
    told TEXT
);
