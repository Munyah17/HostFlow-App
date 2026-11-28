<?php

declare(strict_types=1);

use App\Core\Database;

/**
 * Seed the 1.2.0 product lineup: Micro Hosting, normal web plans, and VPS plans.
 * Idempotent: skips plans whose name already exists. Provider packages are left
 * unmapped — map them to WHM packages in Plans & Pricing after creating the
 * matching packages under Hosting → Server packages.
 */
return function (Database $db): void {
    $now = date('Y-m-d H:i:s');

    // [type, name, tagline, monthly, storage_gb, bandwidth_gb, domains, email_accounts, databases, features, sort]
    $plans = [
        // ---- Micro Hosting (developer niche) ----
        ['web', 'Micro Static', 'Micro', 1.50, 1, 5, 1, 0, 0, "Static site hosting\nFree SSL certificate\nCustom domain\nPerfect for portfolios and landing pages", 10],
        ['nodejs', 'Micro Node', 'Micro', 2.50, 10, 20, 1, 0, 1, "Node.js via cPanel Node Selector\nPick your Node version\n10 GB SSD storage\nCustom domain + free SSL\nGreat for bots, APIs and small apps", 11],
        ['web', 'Micro PHP', 'Micro', 2.00, 1, 10, 1, 2, 1, "PHP 8.x + MySQL\n1 GB SSD storage\nCustom domain + free SSL\nIdeal for small sites and tests", 12],
        // ---- Normal web hosting ----
        ['web', 'Starter', null, 4.00, 5, 10, 1, 5, 2, "5 GB SSD storage\n10 GB bandwidth\n1 domain\n5 email accounts\nFree SSL", 20],
        ['web', 'Business', 'Popular', 8.00, 20, 50, 3, 'unlimited', 5, "20 GB SSD storage\n50 GB bandwidth\n3 domains\nUnlimited email accounts\nFree SSL + backups", 21],
        ['web', 'Pro', 'Developer', 15.00, 50, 200, 'unlimited', 'unlimited', 'unlimited', "50 GB SSD storage\n200 GB bandwidth\nUnlimited domains\nNode.js enabled\nPriority support", 22],
        // ---- VPS (manual provisioning) ----
        ['vps', 'VPS Nano', null, 5.00, 20, null, null, null, null, "1 vCPU\n1 GB RAM\n20 GB NVMe SSD\nFull root access\nUbuntu / Debian / AlmaLinux", 30],
        ['vps', 'VPS Micro', null, 8.00, 40, null, null, null, null, "1 vCPU\n2 GB RAM\n40 GB NVMe SSD\nFull root access\nDDoS protection", 31],
        ['vps', 'VPS Standard', 'Popular', 15.00, 80, null, null, null, null, "2 vCPU\n4 GB RAM\n80 GB NVMe SSD\nFull root access\nDaily backups available", 32],
        ['vps', 'VPS Pro', null, 30.00, 160, null, null, null, null, "4 vCPU\n8 GB RAM\n160 GB NVMe SSD\nFull root access\nPriority support", 33],
    ];

    foreach ($plans as [$type, $name, $tagline, $monthly, $storage, $bw, $domains, $emails, $dbs, $features, $sort]) {
        $exists = (int) $db->fetchColumn('SELECT COUNT(*) FROM hosting_plans WHERE name = ?', [$name]);
        if ($exists) {
            continue;
        }
        $m = (float) $monthly;
        $db->insert('hosting_plans', [
            'type' => $type,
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
            'provider_id' => null,
            'provider_package' => null,
            'status' => 'active',
            'sort_order' => $sort,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
