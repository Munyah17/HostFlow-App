<?php

declare(strict_types=1);

use App\Core\Database;

/**
 * Expand audit_logs into the unified activity/audit event store used by the
 * System Health and Activity Log pages. Existing audit rows remain in place.
 */
return function (Database $db): void {
    $columns = array_map('strval', array_column($db->fetchAll('SHOW COLUMNS FROM audit_logs'), 'Field'));
    $add = [];
    $definitions = [
        'category' => "ADD COLUMN category VARCHAR(40) NOT NULL DEFAULT 'audit'",
        'status' => "ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'success'",
        'session_hash' => 'ADD COLUMN session_hash VARCHAR(64) NULL',
        'method' => 'ADD COLUMN method VARCHAR(10) NULL',
        'path' => 'ADD COLUMN path VARCHAR(255) NULL',
        'status_code' => 'ADD COLUMN status_code SMALLINT UNSIGNED NULL',
        'duration_ms' => 'ADD COLUMN duration_ms INT UNSIGNED NULL',
        'user_agent' => 'ADD COLUMN user_agent VARCHAR(255) NULL',
    ];
    foreach ($definitions as $column => $sql) {
        if (!in_array($column, $columns, true)) {
            $add[] = $sql;
        }
    }
    if ($add) {
        $db->pdo()->exec('ALTER TABLE audit_logs ' . implode(', ', $add));
    }

    $indexes = array_map('strval', array_column($db->fetchAll('SHOW INDEX FROM audit_logs'), 'Key_name'));
    if (!in_array('idx_audit_category_status_created', $indexes, true)) {
        $db->pdo()->exec('ALTER TABLE audit_logs ADD KEY idx_audit_category_status_created (category, status, created_at)');
    }
    if (!in_array('idx_audit_session_created', $indexes, true)) {
        $db->pdo()->exec('ALTER TABLE audit_logs ADD KEY idx_audit_session_created (session_hash, created_at)');
    }
    if (!in_array('idx_audit_path_created', $indexes, true)) {
        $db->pdo()->exec('ALTER TABLE audit_logs ADD KEY idx_audit_path_created (path(80), created_at)');
    }
};
