-- HostFlow 1.4.0 — WhatsApp admin mode: staff phone numbers for bot identification
ALTER TABLE users
    ADD COLUMN phone VARCHAR(40) NULL AFTER email,
    ADD KEY idx_users_phone (phone);
