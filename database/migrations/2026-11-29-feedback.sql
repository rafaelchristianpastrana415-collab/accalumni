-- Public feedback submissions and their admin review state.
-- Safe to run repeatedly.

CREATE TABLE IF NOT EXISTS feedback (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  account_id INT UNSIGNED DEFAULT NULL,
  name VARCHAR(150) NOT NULL,
  email VARCHAR(150) NOT NULL,
  category VARCHAR(40) NOT NULL,
  message TEXT NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'new',
  reviewed_by INT UNSIGNED DEFAULT NULL,
  reviewed_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_feedback_status (status, created_at),
  KEY idx_feedback_account (account_id),
  KEY idx_feedback_email (email),
  CONSTRAINT fk_feedback_account FOREIGN KEY (account_id)
    REFERENCES alumni_accounts (id) ON DELETE SET NULL,
  CONSTRAINT fk_feedback_admin FOREIGN KEY (reviewed_by)
    REFERENCES admins (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
