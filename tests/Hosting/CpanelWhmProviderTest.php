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

    public function testCpanelApi2SingleFilterUsesUnnumberedKeysAndOneEnableFlag(): void
    {
        $q = $this->captureApi2Query(
            'Email',
            'listpopswithdisk',
            ['domain' => 'example.com'],
            [['column' => 'diskquota', 'term' => 350, 'type' => 'lt_handle_unlimited']],
        );
        $this->assertSame('example.com', $q['domain'] ?? null);
        $this->assertSame('1', (string) ($q['api2_filter'] ?? ''));
        $this->assertSame('diskquota', $q['api2_filter_column'] ?? null);
        $this->assertSame('350', (string) ($q['api2_filter_term'] ?? ''));
        $this->assertSame('lt_handle_unlimited', $q['api2_filter_type'] ?? null);
        $this->assertArrayNotHasKey('api2_filter_column_0', $q);
    }

    public function testCpanelApi2MultipleFiltersShareOneEnableFlag(): void
    {
        $q = $this->captureApi2Query(
            'Email',
            'listpopswithdisk',
            ['domain' => 'example.com'],
            [
                ['column' => 'diskquota', 'term' => 100, 'type' => 'gt_handle_unlimited'],
                ['column' => 'email', 'term' => 'com', 'type' => 'contains'],
            ],
        );
        $this->assertSame('1', (string) ($q['api2_filter'] ?? ''));
        $this->assertSame(1, substr_count(http_build_query($q), 'api2_filter='));
        $this->assertArrayNotHasKey('api2_filter_column', $q);
        $this->assertSame('diskquota', $q['api2_filter_column_0'] ?? null);
        $this->assertSame('100', (string) ($q['api2_filter_term_0'] ?? ''));
        $this->assertSame('gt_handle_unlimited', $q['api2_filter_type_0'] ?? null);
        $this->assertSame('email', $q['api2_filter_column_1'] ?? null);
        $this->assertSame('com', $q['api2_filter_term_1'] ?? null);
        $this->assertSame('contains', $q['api2_filter_type_1'] ?? null);
        $this->assertArrayNotHasKey('api_filter_column_0', $q);
    }

    public function testCpanelApi2SortUsesNumericOneZeroFlags(): void
    {
        $q = $this->captureApi2Query(
            'Stats',
            'lastvisitors',
            ['domain' => 'example.com'],
            [],
            ['column' => 'ip', 'method' => 'ipv4', 'reverse' => true],
        );
        $this->assertSame('1', (string) ($q['api2_sort'] ?? ''));
        $this->assertSame('ip', $q['api2_sort_column'] ?? null);
        $this->assertSame('ipv4', $q['api2_sort_method'] ?? null);
        $this->assertSame('1', (string) ($q['api2_sort_reverse'] ?? ''));
        $this->assertNotSame('true', (string) ($q['api2_sort_reverse'] ?? ''));
    }

    public function testApi2FilterSortParamsOmitsEmptySets(): void
    {
        $this->assertSame([], CpanelWhmProvider::api2FilterSortParams([], null));
        $this->assertSame([], CpanelWhmProvider::api2FilterSortParams([], null, []));
    }

    public function testCpanelApi2ColumnsUseLetterSuffixesAndJsonApiKeys(): void
    {
        $seenUrl = null;
        $provider = $this->provider(function (string $url) use (&$seenUrl): array {
            $seenUrl = $url;
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
            return ['status' => 200, 'body' => json_encode([
                'metadata' => ['result' => 1, 'reason' => 'OK'],
                'data' => [
                    'cpanelresult' => [
                        'apiversion' => 2,
                        'event' => ['result' => 1],
                        'data' => [['ip' => '1.2.3.4', 'timestamp' => '1700000000']],
                    ],
                ],
            ]), 'error' => null];
        });
        $res = $provider->cpanelApi2('Stats', 'lastvisitors', ['domain' => 'example.com'], null, [], null, ['ip', 'timestamp']);
        $this->assertTrue($res->success, $res->message);

        $this->assertIsString($seenUrl);
        $this->assertStringContainsString('cpanel_jsonapi_apiversion=2', $seenUrl);
        $this->assertStringContainsString('cpanel_jsonapi_module=Stats', $seenUrl);
        $this->assertStringContainsString('cpanel_jsonapi_func=lastvisitors', $seenUrl);
        $this->assertStringNotContainsString('cpanel_xmlapi_', $seenUrl);

        parse_str((string) parse_url($seenUrl, PHP_URL_QUERY), $q);
        $this->assertSame('1', (string) ($q['api2_columns'] ?? ''));
        $this->assertSame('ip', $q['api2_columns_a'] ?? null);
        $this->assertSame('timestamp', $q['api2_columns_b'] ?? null);
        $this->assertArrayNotHasKey('api2_columns_c', $q);
        $this->assertSame(1, substr_count(http_build_query($q), 'api2_columns='));
    }

    public function testCpanelApi2PaginationUsesStartSizePageAndReturnsMetadata(): void
    {
        $seenUrl = null;
        $provider = $this->provider(function (string $url) use (&$seenUrl): array {
            $seenUrl = $url;
            return ['status' => 200, 'body' => json_encode([
                'metadata' => ['result' => 1, 'reason' => 'OK'],
                'data' => [
                    'cpanelresult' => [
                        'apiversion' => 2,
                        'event' => ['result' => 1],
                        'data' => [['email' => 'a@example.com']],
                        'paginate' => [
                            'total_pages' => 3,
                            'total_results' => 24,
                            'current_page' => 2,
                            'results_per_page' => 10,
                            'start_result' => '15',
                        ],
                    ],
                ],
            ]), 'error' => null];
        });
        $res = $provider->cpanelApi2(
            'Email',
            'listpopswithdisk',
            ['domain' => 'example.com'],
            null,
            [],
            null,
            [],
            ['start' => 5, 'size' => 10, 'page' => 2],
        );
        $this->assertTrue($res->success, $res->message);
        $this->assertSame(3, $res->data['paginate']['total_pages'] ?? null);
        $this->assertSame('a@example.com', $res->data['data'][0]['email'] ?? null);

        parse_str((string) parse_url((string) $seenUrl, PHP_URL_QUERY), $q);
        $this->assertSame('1', (string) ($q['api2_paginate'] ?? ''));
        $this->assertSame('5', (string) ($q['api2_paginate_start'] ?? ''));
        $this->assertSame('10', (string) ($q['api2_paginate_size'] ?? ''));
        $this->assertSame('2', (string) ($q['api2_paginate_page'] ?? ''));
        $this->assertSame(1, substr_count(http_build_query($q), 'api2_paginate='));
    }

    public function testCpanelUapiPrefersUapiCpanelThenCpanelProxyVersion3(): void
    {
        $calls = [];
        $provider = $this->provider(function (string $url) use (&$calls): array {
            $fn = basename((string) parse_url($url, PHP_URL_PATH));
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
            $calls[] = ['fn' => $fn, 'q' => $q];
            if ($fn === 'listaccts') {
                return ['status' => 200, 'body' => json_encode([
                    'metadata' => ['result' => 1, 'reason' => 'OK'],
                    'data' => ['acct' => [['user' => 'globalsp', 'domain' => 'example.test', 'plan' => 'default', 'suspended' => 0]]],
                ]), 'error' => null];
            }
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
        $apiCalls = array_values(array_filter($calls, fn (array $c): bool => $c['fn'] !== 'listaccts'));
        $this->assertSame('uapi_cpanel', $apiCalls[0]['fn'] ?? null);
        $this->assertSame('globalsp', $apiCalls[0]['q']['cpanel_user'] ?? $apiCalls[0]['q']['cpanel.user'] ?? null);
        $this->assertSame('cpanel', $apiCalls[1]['fn'] ?? null);
        $this->assertSame('3', (string) ($apiCalls[1]['q']['cpanel_jsonapi_apiversion'] ?? ''));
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
            if ($fn === 'listaccts') {
                return ['status' => 200, 'body' => json_encode([
                    'metadata' => ['result' => 1, 'reason' => 'OK'],
                    'data' => ['acct' => [['user' => 'globalsp', 'domain' => 'example.test', 'plan' => 'default', 'suspended' => 0]]],
                ]), 'error' => null];
            }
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

    /** @return array<string, mixed> */
    private function captureApi2Query(string $module, string $func, array $params, array $filters = [], ?array $sort = null, array $columns = []): array
    {
        $seen = [];
        $provider = $this->provider(function (string $url) use (&$seen): array {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $seen);
            return ['status' => 200, 'body' => json_encode([
                'metadata' => ['result' => 1, 'reason' => 'OK'],
                'data' => [
                    'cpanelresult' => [
                        'apiversion' => 2,
                        'event' => ['result' => 1],
                        'data' => [],
                    ],
                ],
            ]), 'error' => null];
        });
        $res = $provider->cpanelApi2($module, $func, $params, null, $filters, $sort, $columns);
        $this->assertTrue($res->success, $res->message);
        return $seen;
    }

    private function provider(callable $http, string $username = 'globalsp'): CpanelWhmProvider
    {
        return new CpanelWhmProvider('whm.example.test', $username, 'token', 2087, true, $http);
    }
}
