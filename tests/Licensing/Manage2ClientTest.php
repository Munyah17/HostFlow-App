<?php

declare(strict_types=1);

namespace Tests\Licensing;

use App\Services\Licensing\Manage2Client;
use PHPUnit\Framework\TestCase;

final class Manage2ClientTest extends TestCase
{
    public function testListPackagesUsesHttpsJsonQueryAndBasicAuth(): void
    {
        $seen = null;
        $client = $this->client(function (string $url, array $headers, int $timeout = 30, ?string $body = null) use (&$seen): array {
            $seen = ['url' => $url, 'headers' => $headers, 'body' => $body];
            return ['status' => 200, 'body' => json_encode([
                'status' => 1,
                'reason' => 'OK',
                'packages' => [['P2' => '2-HOUR-DEPLOYMENT', 'P3' => '2-DAY-TEST']],
            ]), 'error' => null];
        });

        $res = $client->listPackages(expand: false);
        $this->assertTrue($res->success, $res->message);
        $this->assertSame('P2', $res->data[0]['id'] ?? null);
        $this->assertSame('2-HOUR-DEPLOYMENT', $res->data[0]['name'] ?? null);

        $this->assertNotNull($seen);
        $this->assertStringStartsWith('https://manage2.cpanel.net/XMLpackageInfo.cgi?', $seen['url']);
        $this->assertStringContainsString('output=json', $seen['url']);
        $this->assertStringNotContainsString('output=xml', $seen['url']);
        $this->assertContains('Authorization: Basic ' . base64_encode('user@example.com:secret'), $seen['headers']);
    }

    public function testPostReactivatePutsOutputJsonInBodyNotQuery(): void
    {
        $seen = null;
        $client = $this->client(function (string $url, array $headers, int $timeout, ?string $body) use (&$seen): array {
            $seen = ['url' => $url, 'headers' => $headers, 'body' => $body];
            return ['status' => 200, 'body' => json_encode([
                'status' => 1,
                'reason' => 'Reactivated license',
                'licenseid' => '12345',
            ]), 'error' => null];
        });

        $res = $client->reactivateLicense('12345', force: false, dryrun: false);
        $this->assertTrue($res->success, $res->message);
        $this->assertSame('https://manage2.cpanel.net/XMLlicenseReActivate.cgi', $seen['url']);
        $this->assertStringNotContainsString('?', $seen['url']);
        parse_str((string) $seen['body'], $q);
        $this->assertSame('json', $q['output'] ?? null);
        $this->assertSame('12345', $q['liscid'] ?? null);
        $this->assertSame('0', (string) ($q['dryrun'] ?? ''));
        $this->assertSame('0', (string) ($q['force'] ?? ''));
        $this->assertContains('Content-Type: application/x-www-form-urlencoded', $seen['headers']);
    }

    public function testApiKeyIsSentAsNamedParameter(): void
    {
        $seen = null;
        $client = new Manage2Client('', '', 'aFj1fKnYzW5lbD5KXFeVtLsM', 'https://manage2.cpanel.net', true, function (string $url, array $headers = [], int $timeout = 30, ?string $body = null) use (&$seen): array {
            $seen = $url;
            return ['status' => 200, 'body' => json_encode(['status' => 1, 'reason' => 'OK', 'packages' => []]), 'error' => null];
        });
        $res = $client->listPackages(expand: false);
        $this->assertTrue($res->success, $res->message);
        parse_str((string) parse_url((string) $seen, PHP_URL_QUERY), $q);
        $this->assertSame('aFj1fKnYzW5lbD5KXFeVtLsM', $q['apikey'] ?? null);
        $this->assertSame('json', $q['output'] ?? null);
    }

    public function testStatusZeroIsFailure(): void
    {
        $client = $this->client(function (string $url, array $headers = [], int $timeout = 30, ?string $body = null): array {
            return ['status' => 200, 'body' => json_encode([
                'status' => 0,
                'reason' => 'Access denied for this IP',
            ]), 'error' => null];
        });
        $res = $client->listPackages(expand: false);
        $this->assertFalse($res->success);
        $this->assertTrue($res->permissionDenied);
        $this->assertStringContainsString('Access denied', $res->message);
    }

    public function testHttp403MentionsAccessIp(): void
    {
        $client = $this->client(function (string $url, array $headers = [], int $timeout = 30, ?string $body = null): array {
            return ['status' => 403, 'body' => 'Forbidden', 'error' => null];
        });
        $res = $client->testConnection();
        $this->assertFalse($res->success);
        $this->assertTrue($res->permissionDenied);
        $this->assertStringContainsString('Add an Access IP', $res->message);
    }

    public function testRejectsNonHttpsBaseUrl(): void
    {
        $client = new Manage2Client('user@example.com', 'secret', '', 'http://manage2.cpanel.net', true, function (): array {
            $this->fail('HTTP must not be called');
        });
        $res = $client->listPackages();
        $this->assertFalse($res->success);
        $this->assertStringContainsString('https://', $res->message);
    }

    private function client(callable $http): Manage2Client
    {
        return new Manage2Client('user@example.com', 'secret', '', 'https://manage2.cpanel.net', true, $http);
    }
}
