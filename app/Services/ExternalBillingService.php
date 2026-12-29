<?php

declare(strict_types=1);

namespace App\Services;

/**
 * External services: billing for services hosted outside HostFlow's control
 * (client apps built before HostFlow, hosting managed elsewhere). An 'external'
 * service rides the full billing machinery — renewal invoices, due/overdue
 * reminders, local auto-suspension, reactivation on payment, online and manual
 * payments — but never touches a hosting provider: nothing is provisioned,
 * synced, suspended or terminated anywhere outside HostFlow's own database.
 */
final class ExternalBillingService
{
    /** The hidden umbrella plan every external service attaches to. */
    public static function plan(): array
    {
        $plan = db()->fetch("SELECT * FROM hosting_plans WHERE type = 'external' ORDER BY id LIMIT 1");
        if (!$plan) {
            throw new \RuntimeException('The external billing plan is missing — run migrations (Settings → System → Migrate).');
        }
        return $plan;
    }

    /**
     * Register an external service subscription. The service is born active — the hosting
     * already exists elsewhere, so there is nothing to provision or pay for up front.
     * $nextDueDate is when the first/next billing period starts; the automation
     * generates the renewal invoice ahead of it per the usual settings.
     * With $billNow the first invoice is generated immediately.
     */
    public static function create(int $customerId, string $domain, float $price, string $cycle, string $nextDueDate, ?string $notes, bool $billNow): array
    {
        if (!db()->fetch('SELECT id FROM customers WHERE id = ?', [$customerId])) {
            throw new \InvalidArgumentException('Customer not found.');
        }
        $domain = strtolower(trim($domain));
        if (!preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/', $domain)) {
            throw new \InvalidArgumentException('Enter a valid domain name (e.g. clientapp.co.zw).');
        }
        if ($price <= 0 || $price > 100000) {
            throw new \InvalidArgumentException('Enter a price greater than zero.');
        }
        if (!BillingCycle::isValid($cycle)) {
            throw new \InvalidArgumentException('Invalid billing cycle.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $nextDueDate)) {
            throw new \InvalidArgumentException('Enter a valid first due date (YYYY-MM-DD).');
        }
        $dupe = db()->fetchColumn("SELECT COUNT(*) FROM services WHERE domain = ? AND type = 'external' AND status NOT IN ('terminated','cancelled')", [$domain]);
        if ($dupe) {
            throw new \InvalidArgumentException("An external service subscription for {$domain} already exists.");
        }

        $serviceId = db()->insert('services', [
            'customer_id' => $customerId,
            'plan_id' => (int) self::plan()['id'],
            'type' => 'external',
            'domain' => $domain,
            'provider_id' => null,
            'billing_cycle' => $cycle,
            'price' => round($price, 2),
            'status' => 'active',
            'activation_date' => today(),
            'next_due_date' => $nextDueDate,
            'notes' => $notes !== '' ? $notes : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $invoiceId = null;
        if ($billNow) {
            $invoiceId = BillingService::generateRenewal($serviceId, true);
        }
        audit('external.created', 'service', $serviceId, ['domain' => $domain, 'price' => $price, 'cycle' => $cycle]);
        return ['service_id' => $serviceId, 'invoice_id' => $invoiceId];
    }

    /** Update billing terms. Price/cycle changes apply from the next renewal invoice. */
    public static function update(int $serviceId, float $price, string $cycle, string $nextDueDate, ?string $notes): void
    {
        $s = self::external($serviceId);
        if ($price <= 0 || $price > 100000) {
            throw new \InvalidArgumentException('Enter a price greater than zero.');
        }
        if (!BillingCycle::isValid($cycle)) {
            throw new \InvalidArgumentException('Invalid billing cycle.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $nextDueDate)) {
            throw new \InvalidArgumentException('Enter a valid next due date (YYYY-MM-DD).');
        }
        db()->update('services', [
            'price' => round($price, 2),
            'billing_cycle' => $cycle,
            'next_due_date' => $nextDueDate,
            'notes' => $notes !== '' ? $notes : null,
            'updated_at' => now(),
        ], 'id = :id', ['id' => $s['id']]);
        audit('external.updated', 'service', $serviceId, ['price' => $price, 'cycle' => $cycle]);
    }

    /**
     * End the subscription. Uses the standard termination semantics: unpaid invoices
     * billing only this service are cancelled (write-off), reminders stop, and nothing
     * happens outside HostFlow — the actual hosting is yours to wind down wherever it lives.
     */
    public static function terminate(int $serviceId): array
    {
        $s = self::external($serviceId);
        $r = ProvisioningService::terminate((int) $s['id']);
        if ($r['success']) {
            audit('external.terminated', 'service', $serviceId, ['domain' => $s['domain']]);
        }
        return $r;
    }

    /** Generate the current period's invoice on demand (idempotent per period). */
    public static function invoiceNow(int $serviceId): ?int
    {
        $s = self::external($serviceId);
        return BillingService::generateRenewal((int) $s['id'], true);
    }

    public static function external(int $serviceId): array
    {
        $s = db()->fetch("SELECT * FROM services WHERE id = ? AND type = 'external'", [$serviceId]);
        if (!$s) {
            throw new \InvalidArgumentException('External service subscription not found.');
        }
        return $s;
    }

    /** List all external service subscriptions with customer and outstanding balance. */
    public static function all(): array
    {
        return db()->fetchAll(
            "SELECT s.*, c.full_name, c.business_name, c.email,
                    COALESCE((SELECT SUM(i.total - i.amount_paid) FROM invoices i JOIN invoice_items ii ON ii.invoice_id = i.id
                              WHERE ii.service_id = s.id AND i.status IN ('pending','overdue')), 0) AS outstanding,
                    (SELECT COUNT(*) FROM invoices i JOIN invoice_items ii ON ii.invoice_id = i.id
                              WHERE ii.service_id = s.id AND i.status = 'overdue') AS overdue_count
             FROM services s JOIN customers c ON c.id = s.customer_id
             WHERE s.type = 'external' ORDER BY s.status = 'terminated', s.domain"
        );
    }

    public static function stats(): array
    {
        $row = db()->fetch(
            "SELECT SUM(status = 'active') AS active,
                    SUM(status = 'suspended') AS suspended,
                    SUM(status NOT IN ('terminated','cancelled')) AS total,
                    COALESCE(SUM(CASE WHEN status IN ('active','suspended') THEN
                        price * CASE billing_cycle WHEN 'monthly' THEN 1 WHEN 'quarterly' THEN 1.0/3 WHEN 'semiannual' THEN 0.5 ELSE 1.0/12 END
                    END), 0) AS mrr
             FROM services WHERE type = 'external'"
        );
        $row['outstanding'] = (float) db()->fetchColumn(
            "SELECT COALESCE(SUM(i.total - i.amount_paid), 0) FROM invoices i
             JOIN invoice_items ii ON ii.invoice_id = i.id JOIN services s ON s.id = ii.service_id
             WHERE s.type = 'external' AND i.status IN ('pending','overdue')"
        );
        return $row;
    }
}
