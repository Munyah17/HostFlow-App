<?php

declare(strict_types=1);

use App\Core\Database;

/**
 * Homepage lineup tidy-up: retire "Micro Static" (leaves 4 web plans = one row)
 * and add three Node.js tiers so the Node.js group also shows 4 plans.
 * Idempotent: skips plans whose name already exists.
 */
return function (Database $db): void {
    $now = date('Y-m-d H:i:s');

    $db->query("UPDATE hosting_plans SET status = 'hidden', updated_at = ? WHERE name = 'Micro Static' AND status = 'active'", [$now]);

    // Link to the first hosting provider when one exists (fresh installs have none).
    $providerId = $db->fetchColumn('SELECT id FROM hosting_providers ORDER BY id LIMIT 1');
    $providerId = $providerId === null ? null : (int) $providerId;

    // [name, tagline, monthly, storage_gb, bandwidth_gb, domains, email_accounts, databases, features, sort]
    $plans = [
        ['Starter Node', null, 5.00, 20, 50, 1, 0, 2, "Node.js via cPanel Node Selector\nPick your Node version\n20 GB SSD storage\nCustom domain + free SSL\nGreat for APIs and small apps", 13],
        ['Business Node', 'Popular', 10.00, 50, 150, 3, 0, 5, "Node.js via cPanel Node Selector\nPick your Node version\n50 GB SSD storage\n150 GB bandwidth\nPriority support", 14],
        ['Pro Node', 'Developer', 20.00, 100, 500, 'unlimited', 0, 'unlimited', "Node.js via cPanel Node Selector\nPick your Node version\n100 GB SSD storage\n500 GB bandwidth\nUnlimited domains\nPriority support", 15],
    ];

    foreach ($plans as [$name, $tagline, $monthly, $storage, $bw, $domains, $emails, $dbs, $features, $sort]) {
        $exists = (int) $db->fetchColumn('SELECT COUNT(*) FROM hosting_plans WHERE name = ?', [$name]);
        if ($exists) {
            continue;
        }
        $m = (float) $monthly;
        $db->insert('hosting_plans', [
            'type' => 'nodejs',
            'name' => $name,
            'description' => null,
            'tagline' => $tagline,
            'price_monthly' => $m,
            'price_quarterly' => round($m * 3, 2),
            'price_semiannual' => round($m * 5.5, 2),
            'price_annual' => round($m * 10, 2),
            'setup_fee' => 0,
            'default_cycle' => 'monthly',
            'storage_gb' => $storage,
            'bandwidth_gb' => $bw,
            'domains_allowed' => $domains === 'unlimited' ? null : $domains,
            'email_accounts' => $emails === 'unlimited' ? null : $emails,
            'databases_allowed' => $dbs === 'unlimited' ? null : $dbs,
            'features' => $features,
            'provider_id' => $providerId,
            'provider_package' => match ($name) {
                'Starter Node' => 'globalsp_Starter Plan',
                'Business Node' => 'globalsp_Business',
                default => 'globalsp_Professional',
            },
            'status' => 'active',
            'sort_order' => $sort,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
