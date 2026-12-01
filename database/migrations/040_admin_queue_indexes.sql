-- Admin redesign: indexes for the navigation badge counts, which run on every live update. Additive.
-- Feedback "new" and open security issues were counted with full table scans.
-- Roll back: ALTER TABLE user_feedback DROP INDEX idx_feedback_status; ALTER TABLE security_incidents DROP INDEX idx_security_incident_status;

ALTER TABLE user_feedback
  ADD INDEX idx_feedback_status (status);

ALTER TABLE security_incidents
  ADD INDEX idx_security_incident_status (status);
