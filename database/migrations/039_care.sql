-- Admin v3 phase A9: support response targets. Additive.
-- first_response_at: the first staff reply the requester could see. resolved_at: when the request was last resolved or closed.

ALTER TABLE support_tickets
  ADD COLUMN first_response_at DATETIME NULL,
  ADD COLUMN resolved_at DATETIME NULL,
  ADD INDEX idx_support_assignee (assigned_admin_id, status);

-- Existing requests: the first visible staff reply, and the last update for requests already resolved or closed.
UPDATE support_tickets t SET first_response_at = (
  SELECT MIN(m.created_at) FROM support_messages m WHERE m.ticket_id = t.id AND m.author_type = 'admin' AND m.internal_note = 0
) WHERE t.first_response_at IS NULL;
UPDATE support_tickets SET resolved_at = updated_at WHERE status IN ('resolved', 'closed') AND resolved_at IS NULL;
