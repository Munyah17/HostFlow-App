<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Migrator;

/**
 * Core update procedure: back up the database, apply pending versioned migrations,
 * record the result in update_history. Used by `php bin/hostflow migrate`, the deployment
 * workflow and Settings → System. Code rollback does NOT reverse migrations; migrations
 * must therefore be additive/backward-compatible.
 */
final class UpdateService
{
    public static function migrationsDir(): string
    {
        return BASE_PATH . '/database/migrations';
    }

    public static function pending(): array
    {
        return array_keys((new Migrator(db()))->pending(self::migrationsDir()));
    }

    public static function lastVersion(): ?string
    {
        try {
            return db()->fetchColumn("SELECT to_version FROM update_history WHERE status = 'success' ORDER BY id DESC LIMIT 1") ?: null;
        } catch (\PDOException) {
            return null;
        }
    }

    /** Run pending migrations. Returns ['applied' => [...], 'backup' => ?string]. Throws on failure (after recording it). */
    public static function migrate(string $triggeredBy = 'cli', bool $backup = true): array
    {
        return DeploymentService::migrateDatabase($triggeredBy, $backup);
    }
}
