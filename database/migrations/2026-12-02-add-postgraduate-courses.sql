-- Add postgraduate course options.
USE acc_alumni;

INSERT IGNORE INTO courses (code, name, sort_order) VALUES
  ('MBA',  'Master in Business Administration (MBA)', 22),
  ('MAED', 'Master of Arts in Education (MAEd)', 23);
