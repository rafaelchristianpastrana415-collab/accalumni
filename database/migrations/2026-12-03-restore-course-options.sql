-- Add the requested postgraduate and teacher education course options.
USE acc_alumni;

INSERT INTO courses (code, name, sort_order) VALUES
  ('MAED', 'Master of Arts in Education', 22),
  ('MBA', 'Master in Business Administration', 23),
  ('JD', 'Juris Doctor', 24),
  ('TECP', 'Teacher Education Certificate Program', 25)
ON DUPLICATE KEY UPDATE
  name = VALUES(name),
  sort_order = VALUES(sort_order);
