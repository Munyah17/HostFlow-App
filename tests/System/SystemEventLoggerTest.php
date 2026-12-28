<?php

declare(strict_types=1);

namespace Tests\System;

use App\Controllers\Admin\AuditController;
use App\Services\SystemEventLogger;
use PHPUnit\Framework\TestCase;

final class SystemEventLoggerTest extends TestCase
{
    public function testSanitizeRedactsSecrets(): void
    {
        $clean = SystemEventLogger::sanitize([
            'host' => 'api.example.com',
            'api_token' => 'secret-value',
            'signature' => 'secret-value',
            'nested' => ['password' => 'secret-value', 'access_key' => 'secret-value', 'status' => 200],
        ]);

        $this->assertSame('api.example.com', $clean['host']);
        $this->assertSame('[redacted]', $clean['api_token']);
        $this->assertSame('[redacted]', $clean['signature']);
        $this->assertSame('[redacted]', $clean['nested']['password']);
        $this->assertSame('[redacted]', $clean['nested']['access_key']);
        $this->assertSame(200, $clean['nested']['status']);
    }

    public function testDateTimeFiltersNormalizeHtmlDatetimeLocalValues(): void
    {
        $parse = new \ReflectionMethod(AuditController::class, 'parseDateTimeInput');
        $parse->setAccessible(true);

        $this->assertSame('2026-12-28 09:30:00', $parse->invoke(null, '2026-12-28T09:30', false));
        $this->assertSame('2026-12-28 23:59:59', $parse->invoke(null, '2026-12-28', true));
        $this->assertNull($parse->invoke(null, 'not-a-date', false));
    }
}
