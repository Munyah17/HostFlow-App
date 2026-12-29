<?php

declare(strict_types=1);

use App\Core\Database;

/**
 * Out-house billing: services hosted outside HostFlow's control (e.g. client apps
 * deployed before HostFlow existed) that still need invoicing, reminders and payment
 * collection. Adds the 'external' service type — it rides the full billing machinery
 * (renewal invoices, reminders, auto-suspension locally, reactivation on payment) but
 * never touches a hosting provider. Seeds the hidden umbrella plan these services
 * attach to; the per-service price is what actually gets billed.
 * Idempotent: skips the plan when one of type 'external' already exists.
 */
return function (Database $db): void {
    $db->query("ALTER TABLE hosting_plans MODIFY type ENUM('web','email','nodejs','vps','app','external') NOT NULL DEFAULT 'web'");
    $db->query("ALTER TABLE services MODIFY type ENUM('web','email','nodejs','vps','app','external') NOT NULL DEFAULT 'web'");

    $exists = (int) $db->fetchColumn("SELECT COUNT(*) FROM hosting_plans WHERE type = 'external'");
    if ($exists) {
        return;
    }
    $now = date('Y-m-d H:i:s');
    $db->insert('hosting_plans', [
        'type' => 'external',
        'name' => 'Managed hosting',
        'description' => 'Out-house billing umbrella — services hosted outside HostFlow. Internal only; never shown on the storefront.',
        'tagline' => null,
        'price_monthly' => 0,
        'price_quarterly' => 0,
        'price_semiannual' => 0,
        'price_annual' => 0,
        'setup_fee' => 0,
        'status' => 'hidden',
        'sort_order' => 99,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
};
