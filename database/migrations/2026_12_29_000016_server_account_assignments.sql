-- Link WHM/cPanel accounts to HostFlow customers before (or without) a
-- billing service existing. One account → one customer; a customer may own
-- many accounts. When a services row exists for the account its
-- customer_id remains authoritative — this table covers unmanaged accounts.
CREATE TABLE IF NOT EXISTS server_account_assignments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id INT UNSIGNED NOT NULL,
    username VARCHAR(64) NOT NULL,
    customer_id INT UNSIGNED NOT NULL,
    assigned_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_saa_provider_user (provider_id, username),
    KEY idx_saa_customer (customer_id),
    CONSTRAINT fk_saa_provider FOREIGN KEY (provider_id) REFERENCES hosting_providers(id) ON DELETE CASCADE,
    CONSTRAINT fk_saa_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
