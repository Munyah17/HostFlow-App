<?php

declare(strict_types=1);

namespace Tests\Hosting;

use App\Services\Hosting\CpanelWhmProvider;
use App\Services\Hosting\ServerCapabilities;
use PHPUnit\Framework\TestCase;

final class ServerCapabilitiesTest extends TestCase
{
    public function testScanMapsEasyApachePhpAndDetectsNodeSelector(): void
    {
        $provider = $this->provider(function (string $url): array {
            $fn = basename((string) parse_url($url, PHP_URL_PATH));
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
            $payload = match ($fn) {
                'php_get_installed_versions' => [
                    'metadata' => ['result' => 1, 'reason' => 'OK'],
                    'data' => ['versions' => ['ea-php81', 'ea-php83']],
                ],
                'servicestatus' => [
                    'metadata' => ['result' => 1, 'reason' => 'OK'],
                    'data' => ['service' => [
                        ['name' => 'httpd', 'running' => 1, 'installed' => 1],
                        ['name' => 'mysql', 'running' => 1, 'installed' => 1],
                    ]],
                ],
                'cpanel' => (string) ($q['cpanel_jsonapi_apiversion'] ?? '') === '2'
                    ? $this->api2Missing($q['cpanel_jsonapi_module'] ?? '', $q['cpanel_jsonapi_func'] ?? '')
                    : $this->uapiEnvelope($q['cpanel_jsonapi_module'] ?? '', $q['cpanel_jsonapi_func'] ?? ''),
                default => ['metadata' => ['result' => 0, 'reason' => 'Unknown function ' . $fn]],
            };
            return ['status' => 200, 'body' => json_encode($payload), 'error' => null];
        });

        $caps = ServerCapabilities::scan($provider);
        $this->assertSame('yes', $caps['php']['status']);
        $this->assertStringContainsString('8.1', $caps['php']['detail']);
        $this->assertStringContainsString('8.3', $caps['php']['detail']);
        $this->assertSame('yes', $caps['nodejs']['status']);
        $this->assertSame('no', $caps['python']['status']);
        $this->assertSame('no', $caps['nginx']['status']);

        $fit = ServerCapabilities::productFit($caps);
        $this->assertTrue($fit['web']['ok']);
        $this->assertTrue($fit['laravel']['ok']);
        $this->assertTrue($fit['nodejs']['ok']);
        $this->assertFalse($fit['python']['ok']);
    }

    public function testRootWhmUserUsesACpanelAccountForUapi(): void
    {
        $seenUser = null;
        $provider = $this->provider(function (string $url) use (&$seenUser): array {
            $fn = basename((string) parse_url($url, PHP_URL_PATH));
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
            if ($fn === 'listaccts') {
                return ['status' => 200, 'body' => json_encode([
                    'metadata' => ['result' => 1, 'reason' => 'OK'],
                    'data' => ['acct' => [['user' => 'client1', 'domain' => 'example.com', 'plan' => 'default', 'suspended' => 0]]],
                ]), 'error' => null];
            }
            if ($fn === 'uapi_cpanel') {
                $seenUser = $q['cpanel_user'] ?? $q['cpanel.user'] ?? $seenUser;
                return ['status' => 200, 'body' => json_encode([
                    'metadata' => ['result' => 0, 'reason' => 'Unknown function uapi_cpanel'],
                ]), 'error' => null];
            }
            if ($fn === 'cpanel') {
                $seenUser = $q['cpanel_jsonapi_user'] ?? $seenUser;
                $this->assertSame('3', (string) ($q['cpanel_jsonapi_apiversion'] ?? ''));
                return ['status' => 200, 'body' => json_encode($this->uapiEnvelope('Nodejs', 'nodejs_get_installed_versions')), 'error' => null];
            }
            return ['status' => 200, 'body' => json_encode([
                'metadata' => ['result' => 1, 'reason' => 'OK'],
                'data' => ['versions' => [], 'service' => []],
            ]), 'error' => null];
        }, 'root');

        ServerCapabilities::scan($provider);
        $this->assertSame('client1', $seenUser);
    }

    public function testResellerWhmUserUsesOwnedCpanelAccountForUapi(): void
    {
        $seenUser = null;
        $provider = $this->provider(function (string $url) use (&$seenUser): array {
            $fn = basename((string) parse_url($url, PHP_URL_PATH));
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
            if ($fn === 'listaccts') {
                return ['status' => 200, 'body' => json_encode([
                    'metadata' => ['result' => 1, 'reason' => 'OK'],
                    'data' => ['acct' => [['user' => 'mulholland', 'domain' => 'mulhollandtraders.co.zw', 'plan' => 'globalsp_Lite', 'suspended' => 0]]],
                ]), 'error' => null];
            }
            if ($fn === 'uapi_cpanel') {
                $seenUser = $q['cpanel_user'] ?? $q['cpanel.user'] ?? $seenUser;
                return ['status' => 200, 'body' => json_encode([
                    'metadata' => ['result' => 0, 'reason' => 'Unknown function uapi_cpanel'],
                ]), 'error' => null];
            }
            if ($fn === 'cpanel') {
                $seenUser = $q['cpanel_jsonapi_user'] ?? $seenUser;
                return ['status' => 200, 'body' => json_encode($this->uapiEnvelope('LangPHP', 'php_get_installed_versions')), 'error' => null];
            }
            return ['status' => 200, 'body' => json_encode([
                'metadata' => ['result' => 1, 'reason' => 'OK'],
                'data' => ['versions' => ['ea-php81'], 'service' => []],
            ]), 'error' => null];
        }, 'globalsp');

        ServerCapabilities::scan($provider);
        $this->assertSame('mulholland', $seenUser);
    }

    public function testScanFallsBackToCpanelApi2WhenUapiIsMissing(): void
    {
        $api2Called = false;
        $provider = $this->provider(function (string $url) use (&$api2Called): array {
            $fn = basename((string) parse_url($url, PHP_URL_PATH));
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
            if ($fn === 'php_get_installed_versions') {
                return ['status' => 200, 'body' => json_encode([
                    'metadata' => ['result' => 1, 'reason' => 'OK'],
                    'data' => ['versions' => ['ea-php82']],
                ]), 'error' => null];
            }
            if ($fn === 'servicestatus') {
                return ['status' => 200, 'body' => json_encode([
                    'metadata' => ['result' => 1, 'reason' => 'OK'],
                    'data' => ['service' => [['name' => 'httpd', 'running' => 1]]],
                ]), 'error' => null];
            }
            if ($fn === 'uapi_cpanel') {
                return ['status' => 200, 'body' => json_encode([
                    'metadata' => ['result' => 0, 'reason' => 'Unknown function uapi_cpanel'],
                ]), 'error' => null];
            }
            if ($fn === 'cpanel' && (string) ($q['cpanel_jsonapi_apiversion'] ?? '') === '3') {
                return ['status' => 200, 'body' => json_encode([
                    'metadata' => ['result' => 1, 'reason' => 'OK'],
                    'data' => [
                        'cpanelresult' => [
                            'result' => ['status' => 0, 'errors' => ['Unknown module ' . ($q['cpanel_jsonapi_module'] ?? '')]],
                        ],
                    ],
                ]), 'error' => null];
            }
            if ($fn === 'cpanel' && (string) ($q['cpanel_jsonapi_apiversion'] ?? '') === '2') {
                $this->assertSame('globalsp', $q['cpanel_jsonapi_user'] ?? null);
                $module = (string) ($q['cpanel_jsonapi_module'] ?? '');
                $ok = $module === 'LangPython' || $module === 'PythonSelector';
                if ($ok) {
                    $api2Called = true;
                    return ['status' => 200, 'body' => json_encode([
                        'metadata' => ['result' => 1, 'reason' => 'OK'],
                        'data' => [
                            'cpanelresult' => [
                                'apiversion' => 2,
                                'module' => $module,
                                'func' => $q['cpanel_jsonapi_func'] ?? '',
                                'event' => ['result' => 1],
                                'data' => [['version' => '3.11'], ['version' => '3.12']],
                            ],
                        ],
                    ]), 'error' => null];
                }
                $reason = 'Could not find function ' . $module . '::' . ($q['cpanel_jsonapi_func'] ?? '') . ' in the API';
                return ['status' => 200, 'body' => json_encode([
                    'metadata' => ['result' => 1, 'reason' => 'OK'],
                    'data' => [
                        'cpanelresult' => [
                            'apiversion' => 2,
                            'event' => ['result' => 0, 'reason' => $reason],
                            'error' => $reason,
                        ],
                    ],
                ]), 'error' => null];
            }
            return ['status' => 200, 'body' => json_encode([
                'metadata' => ['result' => 0, 'reason' => 'Unknown function ' . $fn],
            ]), 'error' => null];
        });

        $caps = ServerCapabilities::scan($provider);
        $this->assertTrue($api2Called);
        $this->assertSame('yes', $caps['python']['status']);
        $this->assertStringContainsString('3.11', $caps['python']['detail']);
        $this->assertStringContainsString('3.12', $caps['python']['detail']);
        $this->assertSame('no', $caps['nodejs']['status']);
    }

    private function provider(callable $http, string $username = 'globalsp'): CpanelWhmProvider
    {
        return new CpanelWhmProvider('whm.example.test', $username, 'token', 2087, true, $http);
    }

    /** @return array<string, mixed> */
    private function api2Missing(string $module, string $func): array
    {
        $reason = 'Could not find function ' . $module . '::' . $func . ' in the API';
        return [
            'metadata' => ['result' => 1, 'reason' => 'OK'],
            'data' => [
                'cpanelresult' => [
                    'apiversion' => 2,
                    'module' => $module,
                    'func' => $func,
                    'event' => ['result' => 0, 'reason' => $reason],
                    'error' => $reason,
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function uapiEnvelope(string $module, string $func): array
    {
        $ok = $module === 'Nodejs' && $func === 'nodejs_get_installed_versions';
        return [
            'metadata' => ['result' => 1, 'reason' => 'OK'],
            'data' => [
                'cpanelresult' => [
                    'result' => [
                        'status' => $ok ? 1 : 0,
                        'data' => $ok ? ['20.17.0', '22.11.0'] : [],
                        'errors' => $ok ? null : ['Unknown module ' . $module],
                    ],
                ],
            ],
        ];
    }
}
