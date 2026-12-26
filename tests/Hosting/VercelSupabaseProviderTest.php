<?php

declare(strict_types=1);

namespace Tests\Hosting;

use App\Services\Hosting\VercelSupabaseProvider;
use PHPUnit\Framework\TestCase;

final class VercelSupabaseProviderTest extends TestCase
{
    private function provider(callable $http): VercelSupabaseProvider
    {
        return new VercelSupabaseProvider([
            'vercel_token' => 'vt',
            'vercel_team_id' => 'team_1',
            'supabase_token' => 'st',
            'supabase_project_ref' => 'ref123',
            'max_slots' => 4,
        ], $http);
    }

    /** Mock transport keyed on "METHOD url-substring". */
    private function mock(array $routes): callable
    {
        return function (string $url, string $method, array $headers, ?string $body) use ($routes): array {
            foreach ($routes as [$needle, $status, $json]) {
                if (str_contains($url, $needle)) {
                    return ['status' => $status, 'json' => $json, 'error' => null];
                }
            }
            return ['status' => 404, 'json' => ['error' => 'unmocked ' . $method . ' ' . $url], 'error' => null];
        };
    }

    public function testConnectionChecksBothApis(): void
    {
        $p = $this->provider($this->mock([
            ['/v2/user', 200, ['user' => ['username' => 'gsw']]],
            ['/projects/ref123', 200, ['id' => 'ref123', 'name' => 'hostflow-db']],
        ]));
        $r = $p->testConnection();
        $this->assertTrue($r->success, $r->message);
        $this->assertSame(4, $r->data['max_slots']);
    }

    public function testConnectionFailsWhenSupabaseUnreachable(): void
    {
        $p = $this->provider($this->mock([
            ['/v2/user', 200, ['user' => ['username' => 'gsw']]],
            ['/projects/ref123', 403, ['message' => 'Forbidden']],
        ]));
        $this->assertFalse($p->testConnection()->success);
    }

    public function testCreateAccountProvisionsSchemaThenProject(): void
    {
        $calls = [];
        $http = function (string $url, string $method, array $headers, ?string $body) use (&$calls): array {
            $calls[] = $method . ' ' . $url;
            if (str_contains($url, 'database/query') && str_contains((string) $body, 'CREATE SCHEMA')) {
                return ['status' => 201, 'json' => [], 'error' => null];
            }
            if (str_contains($url, 'database/query')) {
                // schema verification SELECT returns one row
                return ['status' => 201, 'json' => [['schema_name' => 'clienta']], 'error' => null];
            }
            if (str_contains($url, '/v10/projects')) {
                return ['status' => 200, 'json' => ['id' => 'prj_1', 'name' => 'clienta', 'paused' => false], 'error' => null];
            }
            return ['status' => 404, 'json' => null, 'error' => null];
        };
        $r = $this->provider($http)->createAccount(['username' => 'clienta', 'domain' => 'app.clienta.com']);
        $this->assertTrue($r->success, $r->message);
        $this->assertSame('clienta', $r->data['username']);
        $this->assertSame('present', $r->data['schema']);
        $this->assertContains('POST https://api.vercel.com/v10/projects?teamId=team_1', $calls);
    }

    public function testCreateAccountDropsSchemaWhenVercelFails(): void
    {
        $drops = 0;
        $http = function (string $url, string $method, array $headers, ?string $body) use (&$drops): array {
            if (str_contains((string) $body, 'CREATE SCHEMA')) {
                return ['status' => 201, 'json' => [], 'error' => null];
            }
            if (str_contains((string) $body, 'DROP SCHEMA')) {
                $drops++;
                return ['status' => 201, 'json' => [], 'error' => null];
            }
            if (str_contains($url, 'database/query')) {
                return ['status' => 201, 'json' => [['schema_name' => 'clienta']], 'error' => null];
            }
            if (str_contains($url, '/v10/projects')) {
                return ['status' => 400, 'json' => ['error' => ['code' => 'invalid_name']], 'error' => null];
            }
            return ['status' => 404, 'json' => null, 'error' => null];
        };
        $r = $this->provider($http)->createAccount(['username' => 'clienta']);
        $this->assertFalse($r->success);
        $this->assertSame(1, $drops, 'orphan schema should be dropped on Vercel failure');
    }

    public function testSuspendPausesAndVerifies(): void
    {
        $paused = false;
        $http = function (string $url, string $method, array $headers, ?string $body) use (&$paused): array {
            if (str_contains($url, '/pause') && !str_contains($url, '/unpause')) {
                $paused = true;
                return ['status' => 200, 'json' => null, 'error' => null];
            }
            if (str_contains($url, '/v9/projects/')) {
                return ['status' => 200, 'json' => ['id' => 'prj_1', 'name' => 'clienta', 'paused' => $paused], 'error' => null];
            }
            return ['status' => 404, 'json' => null, 'error' => null];
        };
        $r = $this->provider($http)->suspendAccount('clienta', 'billing');
        $this->assertTrue($r->success, $r->message);
    }

    public function testGetAccountReportsNotFound(): void
    {
        $p = $this->provider($this->mock([['/v9/projects/', 404, null]]));
        $r = $p->getAccount('ghost');
        $this->assertFalse($r->success);
        $this->assertTrue($r->notFound);
    }

    public function testTerminateDeletesProjectAndDropsSchema(): void
    {
        $drops = 0;
        $http = function (string $url, string $method, array $headers, ?string $body) use (&$drops): array {
            if ($method === 'DELETE') {
                return ['status' => 200, 'json' => null, 'error' => null];
            }
            if (str_contains((string) $body, 'DROP SCHEMA')) {
                $drops++;
                return ['status' => 201, 'json' => [], 'error' => null];
            }
            if (str_contains($url, 'database/query')) {
                return ['status' => 201, 'json' => [], 'error' => null]; // schema gone
            }
            if (str_contains($url, '/v9/projects/')) {
                return ['status' => 200, 'json' => ['id' => 'prj_1', 'name' => 'clienta'], 'error' => null];
            }
            return ['status' => 404, 'json' => null, 'error' => null];
        };
        $r = $this->provider($http)->terminateAccount('clienta');
        $this->assertTrue($r->success, $r->message);
        $this->assertSame(1, $drops);
    }
}
