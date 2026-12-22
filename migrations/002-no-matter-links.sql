-- Items no longer point at matters: what belongs together is linked in the brain. The migration
-- stops when a link is still there, so none is lost unnoticed.
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM item_matters) THEN
        RAISE EXCEPTION 'item_matters still holds links: move them before dropping the table';
    END IF;
END
$$;

DROP TABLE item_matters;
