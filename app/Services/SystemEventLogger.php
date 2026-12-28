<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;

/**
 * Unified audit/event writer. Events are stored in audit_logs; newer schema
 * columns are detected so the app keeps logging safely before migrations run.
 */
final class SystemEventLogger
{
    public const CATEGORIES = [
        'audit' => 'User action',
        'request' => 'HTTP request',
        'auth' => 'Auth/session',
        'api' => 'External API',
        'automation' => 'Automation',
        'queue' => 'Job queue',
        'system' => 'System',
        'webhook' => 'Webhook',
        'error' => 'Error',
    ];

    public const STATUSES = ['success', 'info', 'warning', 'failed'];

    private static ?array $columns = null;

    public static function audit(string $action, ?string $entityType = null, ?int $entityId = null, array|string|null $details = null): void
    {
        $prefix = strtolower((string) strtok($action, '.'));
        $category = array_key_exists($prefix, self::CATEGORIES) ? $prefix : 'audit';
        self::record($category, $action, 'success', [
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'details' => $details,
        ]);
    }

    /** Record a unified audit/event row. Never throws: logging must not break the action being logged. */
    public static function record(string $category, string $action, string $status = 'info', array $context = []): void
    {
        if (!Database::isConnected()) {
            return;
        }
        try {
            $columns = self::columns();
            if (!$columns) {
                return;
            }
            $category = mb_substr(strtolower($category), 0, 40);
            $action = mb_substr($action, 0, 120);
            $status = in_array($status, self::STATUSES, true) ? $status : 'info';
            $details = self::encodeDetails($context['details'] ?? null);

            $data = [
                'user_id' => array_key_exists('user_id', $context) ? $context['user_id'] : Auth::id(),
                'category' => $category,
                'action' => $action,
                'status' => $status,
                'session_hash' => array_key_exists('session_hash', $context) ? $context['session_hash'] : self::sessionHash(),
                'method' => isset($context['method']) ? mb_substr((string) $context['method'], 0, 10) : null,
                'path' => isset($context['path']) ? mb_substr((string) $context['path'], 0, 255) : null,
                'status_code' => isset($context['status_code']) ? (int) $context['status_code'] : null,
                'duration_ms' => isset($context['duration_ms']) ? max(0, (int) $context['duration_ms']) : null,
                'entity_type' => isset($context['entity_type']) ? mb_substr((string) $context['entity_type'], 0, 40) : null,
                'entity_id' => isset($context['entity_id']) ? (int) $context['entity_id'] : null,
                'details' => $details,
                'ip' => PHP_SAPI === 'cli' ? 'cli' : Request::ip(),
                'user_agent' => PHP_SAPI === 'cli' ? 'cli' : Request::userAgent(),
                'created_at' => now(),
            ];

            if (!in_array('category', $columns, true)) {
                // Pre-migration fallback: preserve the event metadata inside the legacy details column.
                $legacyDetails = array_filter([
                    'category' => $category,
                    'status' => $status,
                    'method' => $data['method'],
                    'path' => $data['path'],
                    'status_code' => $data['status_code'],
                    'duration_ms' => $data['duration_ms'],
                    'session_hash' => $data['session_hash'],
                    'user_agent' => $data['user_agent'],
                    'details' => $details,
                ], fn ($v) => $v !== null && $v !== '');
                $data['details'] = mb_substr((string) json_encode($legacyDetails, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR), 0, 5000);
            }

            $data = array_intersect_key($data, array_flip($columns));
            if (!isset($data['action'], $data['created_at'])) {
                return;
            }
            db()->insert('audit_logs', $data);
        } catch (\Throwable $e) {
            \App\Core\Logger::error('System event log failed: ' . $e->getMessage());
        }
    }

    /** Log one inbound HTTP request at shutdown (after redirects/exits have set their status). */
    public static function request(string $method, string $path, float $startedAt): void
    {
        if ($path === '' || str_starts_with($path, '/assets/')) {
            return;
        }
        $code = (int) (http_response_code() ?: 200);
        $flashTypes = array_keys($_SESSION['_flash'] ?? []);
        $status = $code >= 500 ? 'failed' : ($code >= 400 || in_array('error', $flashTypes, true) ? 'warning' : 'success');
        $category = str_starts_with($path, '/webhooks/') ? 'webhook' : 'request';
        self::record($category, 'http.request', $status, [
            'method' => $method,
            'path' => self::safeRequestPath($path),
            'status_code' => $code,
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'details' => ['host' => Request::hostname(), 'query' => $_GET ? self::sanitize($_GET) : null, 'flash' => $flashTypes ?: null],
        ]);
    }

    /** Log one outbound integration/API call without credentials, query strings or response bodies. */
    public static function api(string $provider, string $method, string $url, ?int $statusCode, ?string $error, float $startedAt, array $details = []): void
    {
        $parts = parse_url($url) ?: [];
        $endpoint = (string) ($parts['path'] ?? '/');
        $code = $statusCode !== null ? (int) $statusCode : null;
        $failed = ($error !== null && $error !== '') || $code === null || $code >= 500;
        $warning = !$failed && $code >= 300;
        self::record('api', strtolower($provider . '.' . $method), $failed ? 'failed' : ($warning ? 'warning' : 'success'), [
            'method' => strtoupper($method),
            'path' => $endpoint,
            'status_code' => $code,
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'details' => array_merge([
                'provider' => $provider,
                'host' => $parts['host'] ?? null,
                'error' => $error,
            ], $details),
        ]);
    }

    public static function schemaReady(): bool
    {
        if (!Database::isConnected()) {
            return false;
        }
        $columns = self::columns();
        foreach (['category', 'status', 'session_hash', 'method', 'path', 'status_code', 'duration_ms', 'user_agent'] as $required) {
            if (!in_array($required, $columns, true)) {
                return false;
            }
        }
        return true;
    }

    public static function columns(): array
    {
        if (self::$columns !== null) {
            return self::$columns;
        }
        try {
            self::$columns = array_map('strval', array_column(db()->fetchAll('SHOW COLUMNS FROM audit_logs'), 'Field'));
        } catch (\Throwable) {
            self::$columns = [];
        }
        return self::$columns;
    }

    public static function sanitize(mixed $value, int $depth = 0): mixed
    {
        if (is_array($value)) {
            if ($depth >= 4) {
                return '[truncated]';
            }
            $out = [];
            $count = 0;
            foreach ($value as $key => $item) {
                if (++$count > 40) {
                    $out['…'] = 'truncated';
                    break;
                }
                $name = strtolower((string) $key);
                $out[$key] = preg_match('/pass(word)?|token|secret|api[_-]?key|apikey|access[_-]?key|authorization|csrf|private[_-]?key|signature/i', $name)
                    ? '[redacted]'
                    : self::sanitize($item, $depth + 1);
            }
            return $out;
        }
        if (is_string($value)) {
            return mb_strlen($value) > 1000 ? mb_substr($value, 0, 1000) . '…' : $value;
        }
        if (is_scalar($value) || $value === null) {
            return $value;
        }
        return '[object]';
    }

    private static function encodeDetails(array|string|null $details): ?string
    {
        if ($details === null) {
            return null;
        }
        if (is_array($details)) {
            return mb_substr((string) json_encode(self::sanitize($details), JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR), 0, 5000);
        }
        return mb_substr($details, 0, 5000);
    }

    private static function safeRequestPath(string $path): string
    {
        if (preg_match('#^/reset-password/[a-f0-9]{64}$#i', $path)) {
            return '/reset-password/{token}';
        }
        return $path;
    }

    private static function sessionHash(): ?string
    {
        if (PHP_SAPI === 'cli' || session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }
        $id = session_id();
        return $id !== '' ? substr(hash('sha256', $id), 0, 32) : null;
    }
}
