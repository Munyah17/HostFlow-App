<?php

declare(strict_types=1);

namespace Tests\Hosting;

use App\Services\Hosting\CpanelWhmProvider;
use PHPUnit\Framework\TestCase;

final class CpanelWhmProviderTest extends TestCase
{
    public function testCpanelApi2UsesWhmJsonApiOnPort2087WithoutCpsess(): void
    {
        $seen = null;
        $provider = $this->provider(function (string $url, array $headers) use (&$seen): array {
            $seen = ['url' => $url, 'headers' => $headers];
            return ['status' => 200, 'body' => json_encode([
                'metadata' => ['result' => 1, 'reason' => 'OK'],
                'data' => [
                    'cpanelresult' => [
                        'apiversion' => 2,
                        'module' => 'Email',
                        'func' => 'listpops',
                        'event' => ['result' => 1],
                        'data' => [['email' => 'info@example.com']],
                    ],
                ],
            ]), 'error' => null];
        });

        $res = $provider->cpanelApi2('Email', 'listpops', ['regex' => 'info']);
        $this->assertTrue($res->success, $res->message);
        $this->assertSame('info@example.com', $res->data[0]['email'] ?? null);

        $this->assertNotNull($seen);
        $this->assertStringStartsWith('https://whm.example.test:2087/json-api/cpanel?', $seen['url']);
        $this->assertStringNotContainsString('cpsess', $seen['url']);
        parse_str((string) parse_url($seen['url'], PHP_URL_QUERY), $q);
        $this->assertSame('1', (string) ($q['api_version'] ?? $q['api.version'] ?? ''));
        $this->assertSame('globalsp', $q['cpanel_jsonapi_user'] ?? null);
        $this->assertSame('2', (string) ($q['cpanel_jsonapi_apiversion'] ?? ''));
        $this->assertSame('Email', $q['cpanel_jsonapi_module'] ?? null);
        $this->assertSame('listpops', $q['cpanel_jsonapi_func'] ?? null);
        $this->assertSame('info', $q['regex'] ?? null);
        $this->assertContains('Authorization: whm globalsp:token', $seen['headers']);
    }

    public function testCpanelApi2FailsWhenEventResultIsZero(): void
    {
        $provider = $this->provider(function (): array {
            return ['status' => 200, 'body' => json_encode([
                'metadata' => ['result' => 1, 'reason' => 'OK'],
                'data' => [
                    'cpanelresult' => [
                        'apiversion' => 2,
                        'event' => ['result' => 0, 'reason' => 'Could not find function PythonSelector::installed in the API'],
                        'error' => 'Could not find function PythonSelector::installed in the API',
                    ],
                ],
            ]), 'error' => null];
        });

        $res = $provider->cpanelApi2('PythonSelector', 'installed');
        $this->assertFalse($res->success);
        $this->assertStringContainsString('Could not find function', $res->message);
    }

    public function testCpanelUapiPrefersUapiCpanelThenCpanelProxyVersion3(): void
    {
        $calls = [];
        $provider = $this->provider(function (string $url) use (&$calls): array {
            $fn = basename((string) parse_url($url, PHP_URL_PATH));
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
            $calls[] = ['fn' => $fn, 'q' => $q];
            if ($fn === 'uapi_cpanel') {
                return ['status' => 200, 'body' => json_encode([
                    'metadata' => ['result' => 0, 'reason' => 'Unknown function uapi_cpanel'],
                ]), 'error' => null];
            }
            return ['status' => 200, 'body' => json_encode([
                'metadata' => ['result' => 1, 'reason' => 'OK'],
                'data' => [
                    'cpanelresult' => [
                        'result' => [
                            'status' => 1,
                            'data' => ['20.17.0'],
                        ],
                    ],
                ],
            ]), 'error' => null];
        });

        $res = $provider->cpanelUapi('Nodejs', 'nodejs_get_installed_versions');
        $this->assertTrue($res->success, $res->message);
        $this->assertSame(['20.17.0'], $res->data);
        $this->assertSame('uapi_cpanel', $calls[0]['fn'] ?? null);
        $this->assertSame('globalsp', $calls[0]['q']['cpanel_user'] ?? $calls[0]['q']['cpanel.user'] ?? null);
        $this->assertSame('cpanel', $calls[1]['fn'] ?? null);
        $this->assertSame('3', (string) ($calls[1]['q']['cpanel_jsonapi_apiversion'] ?? ''));
    }

    public function testCreateLoginSessionUsesWhmApiNotFrontendHtml(): void
    {
        $seen = null;
        $provider = $this->provider(function (string $url) use (&$seen): array {
            $seen = $url;
            return ['status' => 200, 'body' => json_encode([
                'metadata' => ['result' => 1, 'reason' => 'OK'],
                'data' => ['url' => 'https://c3.example.test:2083/cpsess1234/login', 'expires' => 1700000000],
            ]), 'error' => null];
        });

        $res = $provider->createLoginSession('client1', 'cpanel');
        $this->assertTrue($res->success, $res->message);
        $this->assertSame('https://c3.example.test:2083/cpsess1234/login', $res->data['url'] ?? null);

        $this->assertIsString($seen);
        $this->assertStringStartsWith('https://whm.example.test:2087/json-api/create_user_session?', $seen);
        $this->assertStringNotContainsString('/frontend/', $seen);
        $this->assertStringNotContainsString('addpop.html', $seen);
        parse_str((string) parse_url($seen, PHP_URL_QUERY), $q);
        $this->assertSame('1', (string) ($q['api_version'] ?? $q['api.version'] ?? ''));
        $this->assertSame('client1', $q['user'] ?? null);
        $this->assertSame('cpaneld', $q['service'] ?? null);
    }

    public function testCpanelUapiUnwrapsUapiCpanelEnvelope(): void
    {
        $provider = $this->provider(function (string $url): array {
            $fn = basename((string) parse_url($url, PHP_URL_PATH));
            $this->assertSame('uapi_cpanel', $fn);
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
            $this->assertSame('1', (string) ($q['api_version'] ?? $q['api.version'] ?? ''));
            $this->assertSame('globalsp', $q['cpanel_user'] ?? $q['cpanel.user'] ?? null);
            $this->assertSame('Nodejs', $q['cpanel_module'] ?? $q['cpanel.module'] ?? null);
            $this->assertSame('nodejs_get_installed_versions', $q['cpanel_function'] ?? $q['cpanel.function'] ?? null);
            return ['status' => 200, 'body' => json_encode([
                'metadata' => ['result' => 1, 'reason' => 'OK'],
                'data' => [
                    'uapi' => [
                        'status' => 1,
                        'data' => ['22.11.0'],
                    ],
                ],
            ]), 'error' => null];
        });

        $res = $provider->cpanelUapi('Nodejs', 'nodejs_get_installed_versions');
        $this->assertTrue($res->success, $res->message);
        $this->assertSame(['22.11.0'], $res->data);
    }

    private function provider(callable $http, string $username = 'globalsp'): CpanelWhmProvider
    {
        return new CpanelWhmProvider('whm.example.test', $username, 'token', 2087, true, $http);
    }
}
