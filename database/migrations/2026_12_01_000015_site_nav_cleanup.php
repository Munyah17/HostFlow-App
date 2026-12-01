<?php

declare(strict_types=1);

use App\Core\Database;

/**
 * Nav/content cleanup for the seeded marketing site:
 *  - drop Node.js and VPS from the header menu (pages stay live, footer keeps links)
 *  - rename "client zone" wording to "client portal" in seeded page copy
 * Idempotent: safe to run on databases seeded before or after the seed update.
 */
return function (Database $db): void {
    $db->query("DELETE FROM site_menus WHERE location = 'header' AND url IN ('/nodejs-hosting', '/vps-hosting')");

    foreach (['site_blocks' => ['body', 'payload', 'heading'], 'site_pages' => ['meta_description', 'nav_label', 'title']] as $table => $columns) {
        foreach ($columns as $col) {
            $db->query(
                "UPDATE {$table} SET {$col} = REPLACE(REPLACE({$col}, 'Client zone', 'Client Portal'), 'client zone', 'client portal') WHERE {$col} LIKE '%lient zone%'"
            );
        }
    }
};
