-- Claims can target any education level, not only College.
ALTER TABLE profile_claims
  ADD COLUMN education_level VARCHAR(40) DEFAULT NULL AFTER date_of_birth,
  ADD COLUMN strand VARCHAR(100) DEFAULT NULL AFTER course;
