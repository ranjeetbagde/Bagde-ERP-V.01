-- P2: Performance indexes for outstanding, ledger, and labour queries
-- Safe to re-run: checks via migration runner (duplicate index names will fail gracefully on re-apply)

ALTER TABLE customers ADD INDEX idx_customers_balance (deleted_at, current_balance);
ALTER TABLE invoices ADD INDEX idx_inv_outstanding (deleted_at, balance_amount);
ALTER TABLE customer_ledger ADD INDEX idx_cl_customer_status (customer_id, status);
ALTER TABLE customer_ledger ADD INDEX idx_cl_ref (reference_type, reference_id);
ALTER TABLE customer_payments ADD INDEX idx_cp_deleted_date (deleted_at, payment_date);
ALTER TABLE trips ADD INDEX idx_trips_order_active (order_id, deleted_at, status);
ALTER TABLE trip_labours ADD INDEX idx_tl_trip (trip_id);
ALTER TABLE trip_labours ADD INDEX idx_tl_labour (labour_id);
ALTER TABLE cash_book ADD INDEX idx_cb_date_id (transaction_date, id);
ALTER TABLE cash_book ADD INDEX idx_cb_status (status);
ALTER TABLE cash_book ADD INDEX idx_cb_ref (reference_type, reference_id);
ALTER TABLE bank_book ADD INDEX idx_bb_date_id (transaction_date, id);
ALTER TABLE bank_book ADD INDEX idx_bb_status (status);
ALTER TABLE bank_book ADD INDEX idx_bb_ref (reference_type, reference_id);
