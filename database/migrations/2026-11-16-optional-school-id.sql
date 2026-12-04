-- School ID becomes optional for old alumni records without an ID on file.
-- Existing values are kept; multiple records may now have no School ID.
-- Safe to run repeatedly.

ALTER TABLE alumni
  MODIFY school_id VARCHAR(30) NULL DEFAULT NULL;
