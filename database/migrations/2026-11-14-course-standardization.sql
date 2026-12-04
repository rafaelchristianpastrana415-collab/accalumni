-- ============================================================================
-- Migration: standardize undergraduate Course / Program values
-- Apply once to an existing installation (fresh installs get this from
-- schema.sql). Safe to re-run.
-- ============================================================================

USE acc_alumni;

CREATE TABLE IF NOT EXISTS courses (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(20) NOT NULL,
  name VARCHAR(150) NOT NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_courses_code (code),
  UNIQUE KEY uq_courses_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO courses (code, name, sort_order) VALUES
  ('BSED-ENG',   'Bachelor of Secondary Education - Major in English', 1),
  ('BSED-FIL',   'Bachelor of Secondary Education - Major in Filipino', 2),
  ('BSED-MATH',  'Bachelor of Secondary Education - Major in Mathematics', 3),
  ('BSED-SCI',   'Bachelor of Secondary Education - Major in Science', 4),
  ('BEED',       'Bachelor of Elementary Education', 5),
  ('AB-ENG',     'Bachelor of Arts in English Language', 6),
  ('AB-POLSSCI', 'Bachelor of Arts in Political Science', 7),
  ('BS-CRIM',    'BS Criminology', 8),
  ('BS-NURS',    'BS Nursing', 9),
  ('BSBA-MM',    'BS Business Administration - Major in Marketing Management', 10),
  ('BSBA-HRM',   'BS Business Administration - Major in Human Resource Management', 11),
  ('BSBA-OM',    'BS Business Administration - Major in Operations Management', 12),
  ('BSBA-FM',    'BS Business Administration - Major in Financial Management', 13),
  ('BSHM',       'BS Hospitality Management', 14),
  ('BSHM-CUL',   'BS Hospitality Management (Culinary Arts)', 15),
  ('BSTM',       'BS Tourism Management', 16),
  ('BSA',        'BS Accountancy', 17),
  ('BS-AIS',     'BS Accounting Information System', 18),
  ('BSCS',       'BS Computer Science', 20),
  ('BSIT',       'BS Information Technology', 21),
  ('MAED',       'Master of Arts in Education', 22),
  ('MBA',        'Master in Business Administration', 23),
  ('JD',         'Juris Doctor', 24),
  ('TECP',       'Teacher Education Certificate Program', 25);

-- Rows below use a course that is not in the official list. They remain
-- readable and must be corrected through Admin > Alumni Records before those
-- records can be saved again.
SELECT a.id, a.email, a.course
FROM alumni a
WHERE a.education_level = 'College'
  AND a.course IS NOT NULL
  AND a.course <> ''
  AND NOT EXISTS (SELECT 1 FROM courses c WHERE c.name = a.course)
ORDER BY a.id;
