-- Partial invoicing: one order can have many invoices (one per set of
-- delivered/challaned trips). Drop the one-invoice-per-order unique key.
ALTER TABLE invoices DROP INDEX idx_invoices_active_order;
ALTER TABLE invoices ADD INDEX idx_invoices_active_order (active_order_key);
