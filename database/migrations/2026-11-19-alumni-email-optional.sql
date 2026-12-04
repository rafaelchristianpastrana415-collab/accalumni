-- Office imports may not include an email address. A NULL email keeps the
-- (email, education_level) unique key from clashing between such records.
ALTER TABLE alumni MODIFY email VARCHAR(150) NULL DEFAULT NULL;
