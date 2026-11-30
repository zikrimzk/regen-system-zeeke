-- Existing announcements keep their schedules and rewards. A null destination adds no action.
ALTER TABLE campaigns ADD COLUMN action_target VARCHAR(32) NULL AFTER total_claim_limit;
