-- P1: Trip labour settlement tracking — prevents double weekly payment
ALTER TABLE trip_labours
    ADD COLUMN labour_payment_id INT UNSIGNED NULL DEFAULT NULL AFTER is_override,
    ADD COLUMN paid_at DATETIME NULL DEFAULT NULL AFTER labour_payment_id;

ALTER TABLE trip_labours
    ADD INDEX idx_trip_labours_payment (labour_payment_id);
