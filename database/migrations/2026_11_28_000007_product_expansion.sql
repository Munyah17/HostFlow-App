-- HostFlow 1.2.0: product expansion — Node.js hosting, VPS, plan taglines, VPS connection details

-- New service/plan types: nodejs (cPanel Node.js Selector) and vps (manual provisioning).
ALTER TABLE hosting_plans MODIFY type ENUM('web','email','nodejs','vps') NOT NULL DEFAULT 'web';
ALTER TABLE services MODIFY type ENUM('web','email','nodejs','vps') NOT NULL DEFAULT 'web';

-- Marketing tagline shown as a badge on the storefront (e.g. "Micro", "Popular", "Developer").
ALTER TABLE hosting_plans ADD COLUMN tagline VARCHAR(120) NULL AFTER description;

-- VPS connection details (manual provisioning). Password is stored encrypted (Crypto::encrypt).
ALTER TABLE services ADD COLUMN vps_ip VARCHAR(45) NULL AFTER provider_status;
ALTER TABLE services ADD COLUMN vps_username VARCHAR(64) NULL AFTER vps_ip;
ALTER TABLE services ADD COLUMN vps_password TEXT NULL AFTER vps_username;
ALTER TABLE services ADD COLUMN vps_os VARCHAR(60) NULL AFTER vps_password;
ALTER TABLE services ADD COLUMN vps_provider_name VARCHAR(120) NULL AFTER vps_os;
ALTER TABLE services ADD COLUMN vps_notes TEXT NULL AFTER vps_provider_name;

-- AI / vibecoding: conversations, messages, usage metering, customer BYOK keys.
CREATE TABLE IF NOT EXISTS ai_conversations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    title VARCHAR(190) NOT NULL DEFAULT 'New conversation',
    model VARCHAR(120) NOT NULL,
    provider VARCHAR(40) NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY idx_ai_conv_customer (customer_id, updated_at),
    CONSTRAINT fk_ai_conv_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    conversation_id INT UNSIGNED NOT NULL,
    role ENUM('user','assistant','system') NOT NULL,
    content MEDIUMTEXT NOT NULL,
    tokens_in INT UNSIGNED NULL,
    tokens_out INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    KEY idx_ai_msg_conv (conversation_id, id),
    CONSTRAINT fk_ai_msg_conv FOREIGN KEY (conversation_id) REFERENCES ai_conversations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Per-customer, per-day AI usage for rate limiting and admin visibility.
CREATE TABLE IF NOT EXISTS ai_usage (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    provider VARCHAR(40) NOT NULL,
    model VARCHAR(120) NOT NULL,
    tokens_in INT UNSIGNED NOT NULL DEFAULT 0,
    tokens_out INT UNSIGNED NOT NULL DEFAULT 0,
    requests INT UNSIGNED NOT NULL DEFAULT 1,
    usage_date DATE NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_ai_usage (customer_id, provider, model, usage_date),
    KEY idx_ai_usage_date (usage_date),
    CONSTRAINT fk_ai_usage_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Customer-supplied API keys (BYOK). Encrypted at rest with Crypto.
CREATE TABLE IF NOT EXISTS customer_ai_keys (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    provider VARCHAR(40) NOT NULL,
    label VARCHAR(120) NULL,
    api_key TEXT NOT NULL,
    base_url VARCHAR(255) NULL,
    status ENUM('active','invalid','disabled') NOT NULL DEFAULT 'active',
    last_tested_at DATETIME NULL,
    last_error VARCHAR(500) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_ai_key (customer_id, provider),
    CONSTRAINT fk_ai_key_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
