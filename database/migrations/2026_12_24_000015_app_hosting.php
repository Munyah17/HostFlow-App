<?php

declare(strict_types=1);

use App\Core\Database;

/**
 * App hosting plan type: one 'app' service = one isolated client app.
 * Services and plans gain the 'app' type; provisioning itself lives in the
 * vercel_supabase hosting provider (no schema changes needed there —
 * credentials are stored as encrypted JSON in hosting_providers.api_token).
 */
return function (Database $db): void {
    $db->query("ALTER TABLE hosting_plans MODIFY type ENUM('web','email','nodejs','vps','app') NOT NULL DEFAULT 'web'");
    $db->query("ALTER TABLE services MODIFY type ENUM('web','email','nodejs','vps','app') NOT NULL DEFAULT 'web'");
};
