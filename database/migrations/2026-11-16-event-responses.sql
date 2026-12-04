-- Event responses: alumni RSVP (going / not going) per published event.
-- Safe to run repeatedly.

CREATE TABLE IF NOT EXISTS event_responses (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_id INT UNSIGNED NOT NULL,
  alumni_account_id INT UNSIGNED NOT NULL,
  response VARCHAR(20) NOT NULL,
  responded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_event_response_account (event_id, alumni_account_id),
  KEY idx_event_responses_account (alumni_account_id),
  CONSTRAINT fk_event_responses_event FOREIGN KEY (event_id)
    REFERENCES events (id) ON DELETE CASCADE,
  CONSTRAINT fk_event_responses_account FOREIGN KEY (alumni_account_id)
    REFERENCES alumni_accounts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
