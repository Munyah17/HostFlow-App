-- HostFlow 1.1.0: background job queue, managed backups, WhatsApp notifications

-- Background job queue processed by bin/worker.php (Fly.io / any always-on host).
CREATE TABLE IF NOT EXISTS jobs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    queue VARCHAR(60) NOT NULL DEFAULT 'default',
    type VARCHAR(80) NOT NULL,
    payload MEDIUMTEXT NULL,
    status ENUM('queued','processing','completed','failed') NOT NULL DEFAULT 'queued',
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 3,
    run_at DATETIME NOT NULL,
    locked_at DATETIME NULL,
    locked_by VARCHAR(80) NULL,
    last_error VARCHAR(1000) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY idx_jobs_claim (status, run_at, queue),
    KEY idx_jobs_type (type, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Managed backups (full database dumps and per-service data exports).
CREATE TABLE IF NOT EXISTS backups (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type ENUM('database','service') NOT NULL DEFAULT 'database',
    customer_id INT UNSIGNED NULL,
    service_id INT UNSIGNED NULL,
    label VARCHAR(190) NOT NULL,
    file_path VARCHAR(255) NULL,
    file_name VARCHAR(190) NULL,
    size_bytes BIGINT UNSIGNED NULL,
    status ENUM('pending','running','completed','failed') NOT NULL DEFAULT 'pending',
    remote_status ENUM('none','pending','uploaded','failed') NOT NULL DEFAULT 'none',
    remote_path VARCHAR(255) NULL,
    error VARCHAR(1000) NULL,
    created_by VARCHAR(60) NULL,
    created_at DATETIME NOT NULL,
    finished_at DATETIME NULL,
    KEY idx_backups_customer (customer_id, type, status),
    KEY idx_backups_service (service_id, type, status),
    KEY idx_backups_status (status, created_at),
    CONSTRAINT fk_backups_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_backups_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
