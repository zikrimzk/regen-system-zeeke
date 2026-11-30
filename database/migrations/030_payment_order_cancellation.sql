-- Preserve cancelled checkouts for provider reconciliation and payment history audits.
ALTER TABLE payment_orders
  MODIFY COLUMN state ENUM('creating','pending','unavailable','failed','paid','cancelled') NOT NULL DEFAULT 'creating';
