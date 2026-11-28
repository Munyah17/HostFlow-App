-- HostFlow 1.3.0: WhatsApp chatbot — sessions (conversation state) and message log

CREATE TABLE IF NOT EXISTS whatsapp_sessions (
    phone VARCHAR(20) NOT NULL PRIMARY KEY,
    customer_id INT UNSIGNED NULL,
    state VARCHAR(40) NOT NULL DEFAULT 'idle',
    data JSON NULL,
    last_message_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY idx_wa_sessions_customer (customer_id),
    CONSTRAINT fk_wa_sessions_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS whatsapp_messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    phone VARCHAR(20) NOT NULL,
    direction ENUM('in','out') NOT NULL,
    sender VARCHAR(20) NOT NULL DEFAULT 'customer',
    wa_message_id VARCHAR(120) NULL,
    type VARCHAR(30) NOT NULL DEFAULT 'text',
    body TEXT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_wa_messages_wa_id (wa_message_id),
    KEY idx_wa_messages_phone (phone, id),
    KEY idx_wa_messages_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
