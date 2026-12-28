-- Trust & Safety: abuse/Trust & Safety flags against customers.
-- One row per report; a customer can have many flags. Optionally linked to
-- a specific service for context.
CREATE TABLE IF NOT EXISTS abuse_flags (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    service_id INT UNSIGNED NULL,
    flag_type VARCHAR(40) NOT NULL,
    severity ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
    status ENUM('open','under_review','resolved','dismissed') NOT NULL DEFAULT 'open',
    title VARCHAR(190) NOT NULL,
    details TEXT NULL,
    evidence_url VARCHAR(500) NULL,
    reported_by INT UNSIGNED NULL,
    resolved_by INT UNSIGNED NULL,
    resolved_at DATETIME NULL,
    resolution_note VARCHAR(500) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY idx_abuse_status (status),
    KEY idx_abuse_customer (customer_id),
    KEY idx_abuse_type (flag_type),
    KEY idx_abuse_severity (severity),
    CONSTRAINT fk_abuse_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_abuse_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
