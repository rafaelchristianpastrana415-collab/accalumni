-- Event RSVP toggle: admins decide per event whether alumni can respond Going / Not going.
-- Safe to run repeatedly.

ALTER TABLE events
  ADD COLUMN IF NOT EXISTS rsvp_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER is_published;
