<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Applies the single-archive deployment uploaded by the GitHub Actions workflow.
 * The archive replaces application code, while .env and storage/ are always protected.
 */
final class DeploymentService
{
    private const ARCHIVE = 'storage/deploy-incoming.tar.gz';
    private const MANIFEST = 'storage/deploy-manifest.json';

    /** Authenticated deployment endpoint used by both the router and the standalone bootstrap file. */
    public static function handleHook(): never
    {
        $provided = (string) ($_SERVER['HTTP_X_DEPLOY_TOKEN'] ?? '');
        if (\App\Core\Auth::throttleExceeded('deploy_hook', 20, 60)) {
            http_response_code(429);
            json_response(['ok' => false, 'error' => 'Too many requests']);
        }
        if (!self::tokenIsValid($provided)) {
            \App\Core\Auth::recordThrottle('deploy_hook');
            http_response_code(403);
            json_response(['ok' => false, 'error' => 'Forbidden']);
        }
        self::consumeOneTimeToken();
        \App\Core\Auth::recordThrottle('deploy_hook');
        try {
            $deployment = is_file(BASE_PATH . '/storage/deploy-incoming.tar.gz') ? self::installIncomingArchive() : null;
            $result = self::migrateDatabase('deploy', true);
            \App\Core\Logger::info('Deploy hook completed', ['applied' => count($result['applied']), 'version' => app_version(), 'deployment' => $deployment], 'deploy');
            json_response(['ok' => true, 'applied' => $result['applied'], 'version' => app_version(), 'deployment' => $deployment]);
        } catch (\Throwable $e) {
            \App\Core\Logger::error('Deploy hook migration failed: ' . $e->getMessage(), [], 'deploy');
            http_response_code(500);
            json_response(['ok' => false, 'error' => 'Deployment or migration failed — see server logs']);
        }
    }

    /** Apply pending database migrations with the same backup/history behaviour as the web updater. */
    public static function migrateDatabase(string $triggeredBy = 'deploy', bool $backup = true): array
    {
        $migrator = new \App\Core\Migrator(db());
        $migrator->ensureTable();
        $pending = $migrator->pending(BASE_PATH . '/database/migrations');
        $from = self::lastVersion();
        $to = app_version();
        if (!$pending) {
            if ($from !== $to) {
                self::recordMigration($from, $to, [], null, 'success', 'Version updated (no database changes).', $triggeredBy);
            }
            return ['applied' => [], 'backup' => null];
        }

        $backupFile = null;
        $hasTables = (int) db()->fetchColumn("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'settings'") > 0;
        if ($backup && $hasTables) {
            $backupId = BackupService::create('pre-migrate');
            $backupFile = db()->fetchColumn('SELECT file_path FROM backups WHERE id = ?', [$backupId]) ?: null;
        }
        try {
            $applied = $migrator->migrate(BASE_PATH . '/database/migrations');
        } catch (\Throwable $e) {
            self::recordMigration($from, $to, [], $backupFile, 'failed', $e->getMessage(), $triggeredBy);
            throw $e;
        }
        self::recordMigration($from, $to, $applied, $backupFile, 'success', count($applied) . ' migration(s) applied.', $triggeredBy);
        return ['applied' => $applied, 'backup' => $backupFile];
    }

    private static function lastVersion(): ?string
    {
        try {
            return db()->fetchColumn("SELECT to_version FROM update_history WHERE status = 'success' ORDER BY id DESC LIMIT 1") ?: null;
        } catch (\PDOException) {
            return null;
        }
    }

    private static function recordMigration(?string $from, string $to, array $migrations, ?string $backup, string $status, string $message, string $by): void
    {
        try {
            db()->insert('update_history', [
                'from_version' => $from,
                'to_version' => $to,
                'migrations' => $migrations ? implode("\n", $migrations) : null,
                'backup_file' => $backup ? basename($backup) : null,
                'status' => $status,
                'message' => mb_substr($message, 0, 5000),
                'triggered_by' => $by,
                'created_at' => now(),
            ]);
        } catch (\PDOException) {
            // update_history may not exist if the very first migration failed
        }
    }

    /** Validate either the configured deploy token or the one-time token uploaded with a release. */
    public static function tokenIsValid(string $provided): bool
    {
        if ($provided === '') {
            return false;
        }
        $configured = (string) \App\Core\Env::get('DEPLOY_HOOK_TOKEN', '');
        if ($configured !== '' && strlen($configured) >= 24 && hash_equals($configured, $provided)) {
            return true;
        }
        $file = BASE_PATH . '/storage/deploy-auth';
        if (!is_file($file)) {
            return false;
        }
        $oneTime = trim((string) file_get_contents($file));
        return strlen($oneTime) >= 32 && hash_equals($oneTime, $provided);
    }

    /** One-time deploy tokens must not be reusable, even when extraction or migrations fail. */
    public static function consumeOneTimeToken(): void
    {
        @unlink(BASE_PATH . '/storage/deploy-auth');
    }

    /** Extract the uploaded archive and remove files that prior archive deployments removed. */
    public static function installIncomingArchive(): array
    {
        $archive = BASE_PATH . '/' . self::ARCHIVE;
        if (!is_file($archive) || (int) filesize($archive) === 0) {
            throw new \RuntimeException('Deployment archive was not uploaded or is incomplete.');
        }

        $size = (int) filesize($archive);
        try {
            $phar = new \PharData($archive);
            [$files, $entries] = self::inspect($phar);
        } catch (\Throwable $e) {
            throw new \RuntimeException('Deployment archive is invalid: ' . $e->getMessage(), 0, $e);
        }

        $removed = [];
        $previous = self::previousManifest();
        if ($previous) {
            $removed = array_values(array_diff($previous, $files));
        }

        try {
            $phar->extractTo(BASE_PATH, null, true);
        } catch (\Throwable $e) {
            throw new \RuntimeException('Could not extract deployment archive: ' . $e->getMessage(), 0, $e);
        }

        $deleted = 0;
        foreach ($removed as $relative) {
            if (self::removeDeployedFile($relative)) {
                $deleted++;
            }
        }

        $manifest = BASE_PATH . '/' . self::MANIFEST;
        @file_put_contents($manifest, json_encode($files));
        @chmod($manifest, 0600);
        @unlink($archive);

        return ['files' => count($files), 'entries' => $entries, 'removed' => $deleted, 'bytes' => $size];
    }

    /** @return array{0:array<int,string>,1:int} */
    private static function inspect(\PharData $phar): array
    {
        $files = [];
        $entries = 0;
        $iterator = new \RecursiveIteratorIterator($phar, \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $file) {
            $relative = str_replace(chr(92), '/', $iterator->getSubPathName());
            self::assertSafePath($relative);
            if ($file->isLink()) {
                throw new \RuntimeException("Symbolic links are not allowed ({$relative}).");
            }
            $entries++;
            if (!$file->isDir()) {
                $files[] = $relative;
            }
        }
        if (!$files) {
            throw new \RuntimeException('Deployment archive contains no files.');
        }
        sort($files, SORT_STRING);
        return [$files, $entries];
    }

    private static function assertSafePath(string $relative): void
    {
        $invalid = $relative === ''
            || $relative === '.'
            || str_starts_with($relative, '/')
            || preg_match('/^[A-Za-z]:/', $relative)
            || str_contains($relative, "\0")
            || preg_match('#(^|/)\.\.?(/|$)#', $relative);
        $first = explode('/', $relative, 2)[0];
        $protected = $relative === '.env' || $first === '.git' || $first === 'storage';
        if ($invalid || $protected) {
            throw new \RuntimeException("Unsafe or protected archive path: {$relative}");
        }
    }

    /** @return array<int,string> */
    private static function previousManifest(): array
    {
        $file = BASE_PATH . '/' . self::MANIFEST;
        if (!is_file($file)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($file), true);
        return is_array($decoded) ? array_values(array_filter(array_map('strval', $decoded))) : [];
    }

    private static function removeDeployedFile(string $relative): bool
    {
        try {
            self::assertSafePath($relative);
        } catch (\Throwable) {
            return false;
        }
        $path = BASE_PATH . '/' . $relative;
        if (!is_file($path) && !is_link($path)) {
            return false;
        }
        return @unlink($path);
    }
}
