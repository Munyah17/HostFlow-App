<?php

declare(strict_types=1);

use App\Core\Database;

/**
 * Universal billing calendar: every due date is the 1st of a month.
 *
 * 1. Aligns existing services forward to the nearest 1st — never backward, so no
 *    client ever loses paid time. Services with an open (unpaid) renewal invoice
 *    for the current period are skipped: those invoices still reference the old
 *    period, and touching the due date would break payment matching. They align
 *    automatically at their next renewal, because renewal period ends are now
 *    extended forward to the 1st (alignedPeriodEnd) — the client is never
 *    shortchanged either way.
 * 2. Enforces the collection pipeline settings: invoices out on the 25th,
 *    suspension on day +4 (the 5th), deletion warning at +9 (the 10th),
 *    permanent deletion at +11 (the 12th). Only overwritten when still at the
 *    old defaults or unset — genuine customisations are left alone.
 */
return function (Database $db): void {
    // --- service due-date alignment (forward only, open-invoice services skipped)
    $services = $db->fetchAll(
        "SELECT id, next_due_date, billing_cycle FROM services
         WHERE status IN ('active','suspended') AND next_due_date IS NOT NULL AND DAY(next_due_date) <> 1"
    );
    $aligned = 0;
    $skipped = 0;
    foreach ($services as $s) {
        $openInvoice = (int) $db->fetchColumn(
            "SELECT COUNT(*) FROM invoice_items ii JOIN invoices i ON i.id = ii.invoice_id
             WHERE ii.service_id = ? AND ii.item_type = 'renewal' AND ii.period_start = ? AND i.status IN ('pending','overdue')",
            [$s['id'], $s['next_due_date']]
        );
        if ($openInvoice > 0) {
            $skipped++;
            continue;
        }
        $newDue = (new DateTimeImmutable($s['next_due_date']))->modify('first day of next month')->format('Y-m-d');
        $db->update('services', ['next_due_date' => $newDue, 'updated_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $s['id']]);
        $aligned++;
    }

    // --- enforcement settings (only when unset or still at old defaults)
    $enforce = function (string $key, string $newValue, ?string $oldDefault = null) use ($db): void {
        $current = $db->fetchColumn('SELECT value FROM settings WHERE `key` = ?', [$key]);
        if ($current === null || $current === false || ($oldDefault !== null && (string) $current === $oldDefault)) {
            $db->query(
                'INSERT INTO settings (`key`, `value`, is_encrypted, updated_at) VALUES (?, ?, 0, NOW())
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), updated_at = NOW()',
                [$key, $newValue]
            );
        }
    };
    $enforce('suspend_grace_days', '4', '7');
    $enforce('renewal_invoice_day', '25');
    $enforce('deletion_warning_enabled', '1');
    $enforce('deletion_warning_days', '9');
    $enforce('deletion_days', '11');
    $enforce('auto_delete_enabled', '1');

    $db->insert('automation_logs', [
        'task' => 'migration',
        'action' => 'universal_billing_alignment',
        'status' => 'info',
        'message' => "Universal billing calendar: {$aligned} service(s) aligned forward to the 1st; {$skipped} skipped (open renewal invoice — will align at next renewal)",
        'created_at' => date('Y-m-d H:i:s'),
    ]);
};
