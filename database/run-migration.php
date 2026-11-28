<?php
// One-off: apply a migration file to the configured database.
// Usage: php database/run-migration.php database/migrations/2026_11_28_000011_whatsapp_bot.sql
$envFile = __DIR__ . '/../.env';
$env = [];
foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
    [$k, $v] = explode('=', $line, 2);
    $env[trim($k)] = trim($v, " \t\"'");
}
$file = $argv[1] ?? '';
if ($file === '' || !is_file($file)) {
    fwrite(STDERR, "Usage: php database/run-migration.php <migration.sql>\n");
    exit(1);
}
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $env['DB_HOST'] ?? '127.0.0.1', (int) ($env['DB_PORT'] ?? 3306), $env['DB_DATABASE'] ?? ''),
    $env['DB_USERNAME'] ?? 'root',
    (string) ($env['DB_PASSWORD'] ?? ''),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$sql = file_get_contents($file);
$pdo->exec($sql);
echo "Applied: $file\n";
