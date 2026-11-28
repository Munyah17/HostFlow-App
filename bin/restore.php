<?php

declare(strict_types=1);

// Restore a HostFlow database backup (.sql.gz) created by BackupService.
//
// WARNING: this DROPS and recreates every table in the dump. It is destructive.
// Always take a fresh backup before restoring.
//
// Usage:
//   php bin/restore.php storage/backups/hostflow-manual-20261128-120000.sql.gz --force
//   php bin/restore.php <file> --force --yes

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/bootstrap.php';

if (!hostflow_installed()) {
    fwrite(STDERR, "HostFlow is not installed.\n");
    exit(1);
}

$file = $argv[1] ?? '';
$force = in_array('--force', $argv, true);
$yes = in_array('--yes', $argv, true);

if ($file === '' || !is_file($file)) {
    fwrite(STDERR, "Usage: php bin/restore.php <backup.sql.gz> --force [--yes]\n");
    exit(1);
}
if (!$force) {
    fwrite(STDERR, "Refusing to restore without --force. This will DROP all tables.\n");
    exit(1);
}
if (!$yes && PHP_SAPI === 'cli') {
    fwrite(STDOUT, "About to restore {$file} into database '" . config('db.database') . "'.\nThis DROPS every table in the dump. Type 'restore' to continue: ");
    $answer = trim((string) fgets(STDIN));
    if ($answer !== 'restore') {
        fwrite(STDOUT, "Aborted.\n");
        exit(1);
    }
}

$gz = gzopen($file, 'rb');
if (!$gz) {
    fwrite(STDERR, "Cannot open backup file.\n");
    exit(1);
}
$sql = '';
while (!gfeof($gz)) {
    $sql .= gzread($gz, 1024 * 1024);
}
gzclose($gz);

// Split on statement terminators at end of line (same convention as Migrator).
$statements = preg_split('/;\s*(\r?\n|$)/', $sql) ?: [];
$pdo = db()->pdo();
$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

$done = 0;
foreach ($statements as $statement) {
    $statement = trim($statement);
    if ($statement === '' || str_starts_with($statement, '--')) {
        continue;
    }
    $pdo->exec($statement);
    $done++;
}

echo "Restore complete: {$done} statements executed.\n";
echo "Run 'php bin/hostflow migrate' if the backup is from an older version.\n";
exit(0);
