-- Remove the postgraduate options from the course list.
USE acc_alumni;

DELETE FROM courses WHERE code IN ('MBA', 'MAED');
