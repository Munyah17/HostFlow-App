<?php

declare(strict_types=1);

use App\Core\Database;
use App\Services\Site\SiteCms;
use App\Services\Settings;

/**
 * Seed the default multi-page marketing site and hostname settings.
 * Idempotent: skips when site_pages already has rows.
 */
return function (Database $db): void {
    SiteCms::seedDefaults($db);
    $defaults = [
        'site_host' => 'globalspaceweb.co.zw',
        'admin_host' => 'admin.globalspaceweb.co.zw',
        'client_host' => 'clientzone.globalspaceweb.co.zw',
        'site_tagline' => 'Fast, reliable hosting for Zimbabwean businesses',
        'site_footer' => 'Global Space Web Hosting · Harare, Zimbabwe',
    ];
    foreach ($defaults as $key => $value) {
        $exists = (int) $db->fetchColumn('SELECT COUNT(*) FROM settings WHERE `key` = ?', [$key]);
        if (!$exists) {
            Settings::set($key, $value);
        }
    }
};
