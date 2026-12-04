-- Profile claims: manual identity-verification requests and one-time access links.
-- Safe to run repeatedly.

CREATE TABLE IF NOT EXISTS profile_claims (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  matched_alumni_id INT UNSIGNED DEFAULT NULL,
  first_name VARCHAR(100) NOT NULL,
  middle_name VARCHAR(100) DEFAULT NULL,
  last_name VARCHAR(100) NOT NULL,
  suffix VARCHAR(20) DEFAULT NULL,
  date_of_birth DATE NOT NULL,
  course VARCHAR(150) DEFAULT NULL,
  year_graduated YEAR NOT NULL,
  student_id_hint VARCHAR(30) DEFAULT NULL,
  email VARCHAR(150) NOT NULL,
  contact_number VARCHAR(20) DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  document_path VARCHAR(255) DEFAULT NULL,
  document_name VARCHAR(150) DEFAULT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  review_notes TEXT DEFAULT NULL,
  token_hash CHAR(64) DEFAULT NULL,
  token_expires_at DATETIME DEFAULT NULL,
  reviewed_by INT UNSIGNED DEFAULT NULL,
  reviewed_at DATETIME DEFAULT NULL,
  used_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_claims_status (status, created_at),
  KEY idx_claims_email (email),
  KEY idx_claims_token (token_hash),
  CONSTRAINT fk_claims_alumni FOREIGN KEY (matched_alumni_id) REFERENCES alumni (id) ON DELETE SET NULL,
  CONSTRAINT fk_claims_admin FOREIGN KEY (reviewed_by) REFERENCES admins (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
