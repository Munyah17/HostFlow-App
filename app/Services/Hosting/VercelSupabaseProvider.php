<?php

declare(strict_types=1);

namespace App\Services\Hosting;

use App\Core\Crypto;
use App\Core\Logger;

/**
 * "App hosting" provider: each HostFlow service maps to one client app made of
 *
 *   - a Vercel project (frontend/serverless hosting), and
 *   - a dedicated Postgres schema inside ONE shared Supabase Pro project
 *     (the $25/mo project is sublet as up to `max_slots` isolated schemas).
 *
 * Credentials are stored as an encrypted JSON blob in hosting_providers.api_token:
 *   {
 *     "vercel_token":        "Vercel access token (team-scoped)",
 *     "vercel_team_id":      "team_... (optional, for team accounts)",
 *     "supabase_token":      "Supabase Management API personal access token",
 *     "supabase_project_ref":"project ref of the shared Pro project",
 *     "supabase_org_id":     "org id (optional, used for project lookups)",
 *     "max_slots":           4
 *   }
 *
 * The "account" username is the schema/project slug. Schemas are created on
 * demand — there is no pre-provisioned pool. The 2 GB-per-client figure is a
 * logical allotment (enforced by monitoring, not a hard Postgres limit).
 *
 * References:
 *   Vercel:    https://api.vercel.com  (projects, pause/unpause, delete)
 *   Supabase:  https://api.supabase.com/v1  (management API database/query)
 */
final class VercelSupabaseProvider implements HostingProviderInterface
{
    private const VERCEL = 'https://api.vercel.com';
    private const SUPABASE = 'https://api.supabase.com/v1';

    /** @var callable(string $url, string $method, array $headers, ?string $body): array{status:int, json:mixed, error:?string} */
    private $http;

    /** @param array{vercel_token:string, vercel_team_id?:string, supabase_token:string, supabase_project_ref:string, supabase_org_id?:string, max_slots?:int} $cfg */
    public function __construct(private array $cfg, ?callable $http = null)
    {
        $this->http = $http ?? [$this, 'curlJson'];
    }

    public static function fromRow(array $provider, ?callable $http = null): self
    {
        $raw = (string) ($provider['api_token'] ?? '');
        $cfg = [];
        if ($raw !== '') {
            $raw = Crypto::decrypt($raw);
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $cfg = $decoded;
            }
        }
        foreach (['vercel_token', 'supabase_token', 'supabase_project_ref'] as $key) {
            if (trim((string) ($cfg[$key] ?? '')) === '') {
                throw new \RuntimeException("Provider '{$provider['name']}' is missing credential '{$key}' (edit the server and paste the credentials JSON).");
            }
        }
        return new self($cfg, $http);
    }

    // ------------------------------------------------------------ helpers

    private function vercelQuery(): string
    {
        $team = trim((string) ($this->cfg['vercel_team_id'] ?? ''));
        return $team !== '' ? '?teamId=' . rawurlencode($team) : '';
    }

    /** @return array{status:int, json:mixed, error:?string} */
    private function call(string $url, string $method = 'GET', ?array $body = null, array $headers = []): array
    {
        $payload = $body === null ? null : json_encode($body);
        $res = ($this->http)($url, $method, $headers, $payload);
        return $res;
    }

    private function vercel(string $path, string $method = 'GET', ?array $body = null): array
    {
        $sep = str_contains($path, '?') ? '&' : '?';
        return $this->call(self::VERCEL . $path . $sep . ltrim($this->vercelQuery(), '?'), $method, $body, [
            'Authorization: Bearer ' . $this->cfg['vercel_token'],
            'Content-Type: application/json',
        ]);
    }

    private function supabase(string $path, string $method = 'GET', ?array $body = null): array
    {
        return $this->call(self::SUPABASE . $path, $method, $body, [
            'Authorization: Bearer ' . $this->cfg['supabase_token'],
            'Content-Type: application/json',
        ]);
    }

    /** Run SQL against the shared Supabase project via the Management API. */
    private function sql(string $query): array
    {
        $ref = rawurlencode((string) $this->cfg['supabase_project_ref']);
        return $this->supabase("/projects/{$ref}/database/query", 'POST', ['query' => $query]);
    }

    private static function validSlug(string $slug): bool
    {
        return (bool) preg_match('/^[a-z][a-z0-9_]{0,62}$/', $slug);
    }

    private function schemaExists(string $slug): bool
    {
        $r = $this->sql("SELECT schema_name FROM information_schema.schemata WHERE schema_name = '" . str_replace("'", "''", $slug) . "'");
        if (($r['status'] ?? 0) !== 201 && ($r['status'] ?? 0) !== 200) {
            throw new \RuntimeException('Supabase query failed (' . ($r['status'] ?? 'no response') . '): ' . json_encode($r['json'] ?? $r['error']));
        }
        return is_array($r['json']) && count($r['json']) > 0;
    }

    private function projectId(string $name): ?string
    {
        $r = $this->vercel('/v9/projects/' . rawurlencode($name));
        if (($r['status'] ?? 0) === 404) {
            return null;
        }
        if (($r['status'] ?? 0) !== 200 || !is_array($r['json'])) {
            throw new \RuntimeException('Vercel project lookup failed (' . ($r['status'] ?? 'no response') . '): ' . json_encode($r['json'] ?? $r['error']));
        }
        return (string) ($r['json']['id'] ?? $name);
    }

    private function normalise(array $project, bool $schemaExists): array
    {
        $name = (string) ($project['name'] ?? '');
        $alias = $project['targets']['production']['alias'] ?? $project['alias'] ?? [];
        $domain = is_array($alias) && $alias ? (string) $alias[0] : $name . '.vercel.app';
        return [
            'username' => $name,
            'domain' => $domain,
            'package' => 'app-slot',
            'suspended' => !empty($project['paused']),
            'suspend_reason' => null,
            'email' => '',
            'disk_used_mb' => null,
            'disk_limit_mb' => 2048.0,
            'created_at' => isset($project['createdAt']) ? date('Y-m-d H:i:s', (int) $project['createdAt'] / 1000) : null,
            'owner' => 'vercel+supabase',
            'schema' => $schemaExists ? 'present' : 'missing',
            'vercel_project_id' => $project['id'] ?? null,
        ];
    }

    // ------------------------------------------------------------- checks

    public function testConnection(): ProviderResult
    {
        $u = $this->vercel('/v2/user');
        if (($u['status'] ?? 0) !== 200) {
            return ProviderResult::fail('Vercel auth failed (' . ($u['status'] ?? 'no response') . '): ' . json_encode($u['json'] ?? $u['error']));
        }
        $user = is_array($u['json']) ? ($u['json']['user']['username'] ?? $u['json']['username'] ?? '?') : '?';
        $p = $this->supabase('/projects/' . rawurlencode((string) $this->cfg['supabase_project_ref']));
        if (($p['status'] ?? 0) !== 200) {
            return ProviderResult::fail("Vercel OK ({$user}) but Supabase project lookup failed (" . ($p['status'] ?? 'no response') . '): ' . json_encode($p['json'] ?? $p['error']));
        }
        $slots = $this->maxSlots();
        return ProviderResult::ok("Connected. Vercel user: {$user}. Supabase project: {$this->cfg['supabase_project_ref']}. Max app slots: {$slots}.", [
            'vercel_user' => $user,
            'supabase_project' => $this->cfg['supabase_project_ref'],
            'max_slots' => $slots,
        ]);
    }

    public function getResellerInfo(): ProviderResult
    {
        return ProviderResult::ok('OK', ['type' => 'vercel_supabase', 'max_slots' => $this->maxSlots()]);
    }

    /** Slot limit from a provider DB row without constructing the provider (tolerant of bad/missing creds). */
    public static function slotLimitFromRow(array $provider): int
    {
        $raw = (string) ($provider['api_token'] ?? '');
        if ($raw === '') {
            return 4;
        }
        try {
            $cfg = json_decode(Crypto::decrypt($raw), true);
        } catch (\Throwable) {
            return 4;
        }
        return max(1, (int) (is_array($cfg) ? ($cfg['max_slots'] ?? 4) : 4));
    }

    private function maxSlots(): int
    {
        return max(1, (int) ($this->cfg['max_slots'] ?? 4));
    }

    public function listPackages(): ProviderResult
    {
        // Slot assignment is automatic (first free schema). The package value is
        // informational only; plans may map any non-empty provider_package.
        return ProviderResult::ok('OK', [[
            'name' => 'app-slot',
            'disk_mb' => 2048,
            'bandwidth_mb' => null,
            'email_accounts' => 0,
            'databases' => 1,
            'domains' => null,
            'subdomains' => null,
            'parked_domains' => null,
            'ftp_accounts' => null,
            'mailing_lists' => null,
            'api_tokens' => null,
        ]]);
    }

    // ------------------------------------------------------------ accounts

    public function listAccounts(): ProviderResult
    {
        $r = $this->vercel('/v9/projects?' . http_build_query(['limit' => 100]));
        if (($r['status'] ?? 0) !== 200 || !is_array($r['json']['projects'] ?? null)) {
            return ProviderResult::fail('Could not list Vercel projects (' . ($r['status'] ?? 'no response') . ').');
        }
        $out = [];
        foreach ($r['json']['projects'] as $p) {
            $exists = $this->schemaExists((string) $p['name']);
            $out[] = $this->normalise($p, $exists);
        }
        return ProviderResult::ok('OK', $out);
    }

    public function getAccount(string $username): ProviderResult
    {
        if (!self::validSlug($username)) {
            return ProviderResult::fail("Invalid app slug '{$username}'.");
        }
        $r = $this->vercel('/v9/projects/' . rawurlencode($username));
        $status = (int) ($r['status'] ?? 0);
        if ($status === 404) {
            return ProviderResult::fail('App not found.', null, true);
        }
        if ($status !== 200 || !is_array($r['json'])) {
            return ProviderResult::fail('Vercel lookup failed (' . $status . '): ' . json_encode($r['json'] ?? $r['error']));
        }
        $schema = $this->schemaExists($username);
        $account = $this->normalise($r['json'], $schema);
        if (!$schema) {
            return ProviderResult::fail("Vercel project '{$username}' exists but its Supabase schema is missing.", $account);
        }
        return ProviderResult::ok('OK', $account);
    }

    public function createAccount(array $data): ProviderResult
    {
        $username = (string) ($data['username'] ?? '');
        if (!self::validSlug($username)) {
            return ProviderResult::fail("Invalid app slug '{$username}' (lowercase letters, digits, underscores; must start with a letter).");
        }
        // Capacity: the shared Supabase project is sublet as max_slots schemas.
        // The caller (ProvisioningService) passes provider_id through $data.
        $providerId = isset($data['provider_id']) ? (int) $data['provider_id'] : null;
        if ($providerId) {
            $slots = $this->maxSlots();
            $used = (int) db()->fetchColumn(
                "SELECT COUNT(*) FROM services WHERE provider_id = ? AND status NOT IN ('terminated','cancelled')",
                [$providerId]
            );
            if ($used >= $slots) {
                return ProviderResult::fail("All {$slots} app slots on this provider are in use. Upgrade the Supabase plan or add another provider.");
            }
        }

        // 1) Supabase schema (the isolated "sub-database").
        $quoted = '"' . $username . '"';
        $r = $this->sql("CREATE SCHEMA IF NOT EXISTS {$quoted}");
        $status = (int) ($r['status'] ?? 0);
        if ($status !== 200 && $status !== 201) {
            return ProviderResult::fail('Supabase schema creation failed (' . $status . '): ' . json_encode($r['json'] ?? $r['error']));
        }
        if (!$this->schemaExists($username)) {
            $this->sql("DROP SCHEMA IF EXISTS {$quoted} CASCADE");
            return ProviderResult::fail("Supabase schema '{$username}' could not be verified after creation.");
        }

        // 2) Vercel project.
        $create = $this->vercel('/v10/projects', 'POST', ['name' => $username]);
        $cStatus = (int) ($create['status'] ?? 0);
        if ($cStatus !== 200 && $cStatus !== 201) {
            // Compensate: don't leave an orphan schema behind.
            $this->sql("DROP SCHEMA IF EXISTS {$quoted} CASCADE");
            return ProviderResult::fail('Vercel project creation failed (' . $cStatus . '): ' . json_encode($create['json'] ?? $create['error']));
        }
        $project = is_array($create['json']) ? $create['json'] : [];

        return ProviderResult::ok("App '{$username}' provisioned (Vercel project + Supabase schema).", $this->normalise($project, true));
    }

    public function suspendAccount(string $username, string $reason): ProviderResult
    {
        $id = $this->projectId($username);
        if ($id === null) {
            return ProviderResult::fail("App '{$username}' not found on Vercel.", null, true);
        }
        $r = $this->vercel('/v1/projects/' . rawurlencode($id) . '/pause', 'POST');
        if (($r['status'] ?? 0) !== 200) {
            return ProviderResult::fail('Vercel pause failed (' . ($r['status'] ?? 'no response') . '): ' . json_encode($r['json'] ?? $r['error']));
        }
        // Verify — HTTP 200 alone is not proof.
        $check = $this->vercel('/v9/projects/' . rawurlencode($username));
        if (($check['status'] ?? 0) === 200 && is_array($check['json']) && empty($check['json']['paused'])) {
            return ProviderResult::fail("Vercel accepted the pause for '{$username}' but the project is not reporting as paused.");
        }
        return ProviderResult::ok("App '{$username}' paused on Vercel ({$reason}). Supabase schema retained.");
    }

    public function unsuspendAccount(string $username): ProviderResult
    {
        $id = $this->projectId($username);
        if ($id === null) {
            return ProviderResult::fail("App '{$username}' not found on Vercel.", null, true);
        }
        $r = $this->vercel('/v1/projects/' . rawurlencode($id) . '/unpause', 'POST');
        if (($r['status'] ?? 0) !== 200) {
            return ProviderResult::fail('Vercel unpause failed (' . ($r['status'] ?? 'no response') . '): ' . json_encode($r['json'] ?? $r['error']));
        }
        $check = $this->vercel('/v9/projects/' . rawurlencode($username));
        if (($check['status'] ?? 0) === 200 && is_array($check['json']) && !empty($check['json']['paused'])) {
            return ProviderResult::fail("Vercel accepted the unpause for '{$username}' but the project is still paused.");
        }
        return ProviderResult::ok("App '{$username}' resumed on Vercel.");
    }

    public function changePackage(string $username, string $package): ProviderResult
    {
        // Package is informational for this provider (slot size is fixed per plan tier).
        return ProviderResult::ok("App '{$username}' package label set to '{$package}'.");
    }

    public function terminateAccount(string $username): ProviderResult
    {
        if (!self::validSlug($username)) {
            return ProviderResult::fail("Invalid app slug '{$username}'.");
        }
        $errors = [];

        // 1) Delete the Vercel project.
        $id = $this->projectId($username);
        if ($id !== null) {
            $r = $this->vercel('/v10/projects/' . rawurlencode($id), 'DELETE');
            if (($r['status'] ?? 0) !== 200 && ($r['status'] ?? 0) !== 204) {
                $errors[] = 'Vercel delete failed (' . ($r['status'] ?? 'no response') . ')';
            }
        }

        // 2) Drop the Supabase schema (client data is destroyed — this is termination).
        $quoted = '"' . $username . '"';
        $r = $this->sql("DROP SCHEMA IF EXISTS {$quoted} CASCADE");
        $status = (int) ($r['status'] ?? 0);
        if ($status !== 200 && $status !== 201) {
            $errors[] = 'Supabase schema drop failed (' . $status . ')';
        } elseif ($this->schemaExists($username)) {
            $errors[] = 'Supabase schema still exists after drop';
        }

        if ($errors) {
            return ProviderResult::fail('Termination incomplete: ' . implode('; ', $errors));
        }
        return ProviderResult::ok("App '{$username}' terminated (Vercel project deleted, Supabase schema dropped).");
    }

    public function createLoginSession(string $username, string $service = 'cpanel', ?string $app = null): ProviderResult
    {
        // No SSO available — send the client to the Vercel dashboard for their project.
        $team = trim((string) ($this->cfg['vercel_team_id'] ?? ''));
        $url = 'https://vercel.com/dashboard' . ($team !== '' ? '?teamId=' . rawurlencode($team) : '');
        return ProviderResult::ok('OK', ['url' => $url]);
    }

    // --------------------------------------------------- package management

    public function createPackage(array $spec): ProviderResult
    {
        return ProviderResult::fail('Package management is not supported by the Vercel + Supabase provider (slots are automatic).');
    }

    public function updatePackage(string $name, array $spec): ProviderResult
    {
        return ProviderResult::fail('Package management is not supported by the Vercel + Supabase provider (slots are automatic).');
    }

    public function deletePackage(string $name): ProviderResult
    {
        return ProviderResult::fail('Package management is not supported by the Vercel + Supabase provider (slots are automatic).');
    }

    // --------------------------------------------------- app-level extras
    // Not part of HostingProviderInterface — used by the app-hosting admin
    // dashboard and the client domain manager. All take the project slug
    // (services.provider_username).

    /** Attach a custom domain to the client's Vercel project. */
    public function attachDomain(string $project, string $domain): ProviderResult
    {
        $id = $this->projectId($project);
        if ($id === null) {
            return ProviderResult::fail("App '{$project}' not found on Vercel.", null, true);
        }
        $r = $this->vercel('/v10/projects/' . rawurlencode($id) . '/domains', 'POST', ['name' => strtolower(trim($domain))]);
        $status = (int) ($r['status'] ?? 0);
        if ($status === 200 || $status === 201 || $status === 409) {
            // 409 = already attached; treat as success-ish but report it.
            return ProviderResult::ok($status === 409 ? "Domain '{$domain}' is already attached." : "Domain '{$domain}' attached. Point its DNS at Vercel to verify.", $r['json']);
        }
        return ProviderResult::fail('Domain attach failed (' . $status . '): ' . json_encode($r['json'] ?? $r['error']));
    }

    /** Remove a custom domain from the client's Vercel project. */
    public function removeDomain(string $project, string $domain): ProviderResult
    {
        $id = $this->projectId($project);
        if ($id === null) {
            return ProviderResult::fail("App '{$project}' not found on Vercel.", null, true);
        }
        $r = $this->vercel('/v9/projects/' . rawurlencode($id) . '/domains/' . rawurlencode(strtolower(trim($domain))), 'DELETE');
        $status = (int) ($r['status'] ?? 0);
        if ($status === 200 || $status === 204 || $status === 404) {
            return ProviderResult::ok("Domain '{$domain}' removed.");
        }
        return ProviderResult::fail('Domain removal failed (' . $status . '): ' . json_encode($r['json'] ?? $r['error']));
    }

    /** List domains attached to the client's Vercel project. data: list of domain names. */
    public function listDomains(string $project): ProviderResult
    {
        $id = $this->projectId($project);
        if ($id === null) {
            return ProviderResult::fail("App '{$project}' not found on Vercel.", null, true);
        }
        $r = $this->vercel('/v9/projects/' . rawurlencode($id) . '/domains');
        if (($r['status'] ?? 0) !== 200 || !is_array($r['json']['domains'] ?? null)) {
            return ProviderResult::fail('Could not list domains (' . ($r['status'] ?? 'no response') . ').');
        }
        return ProviderResult::ok('OK', array_values(array_map(
            fn ($d) => is_array($d) ? (string) ($d['name'] ?? '') : (string) $d,
            $r['json']['domains']
        )));
    }

    /** Total on-disk size of the client's schema in MB (all tables + indexes). */
    public function schemaSizeMb(string $slug): ?float
    {
        if (!self::validSlug($slug)) {
            return null;
        }
        try {
            $r = $this->sql(
                "SELECT COALESCE(SUM(pg_total_relation_size(c.oid)), 0) AS bytes
                 FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
                 WHERE n.nspname = '" . $slug . "' AND c.relkind IN ('r','i')"
            );
            if (($r['status'] ?? 0) !== 200 && ($r['status'] ?? 0) !== 201) {
                return null;
            }
            $bytes = (float) ($r['json'][0]['bytes'] ?? 0);
            return round($bytes / 1048576, 1);
        } catch (\Throwable) {
            return null;
        }
    }

    // ------------------------------------------------------------- transport

    /** @return array{status:int, json:mixed, error:?string} */
    public function curlJson(string $url, string $method, array $headers, ?string $body): array
    {
        $startedAt = microtime(true);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch) ?: null;
        curl_close($ch);
        $provider = str_contains($url, 'supabase') ? 'supabase' : 'vercel';
        \App\Services\SystemEventLogger::api($provider, $method, $url, $status, $error, $startedAt);
        $json = $raw === false ? null : json_decode((string) $raw, true);
        if ($json === null && $raw !== false && $raw !== '') {
            $json = ['_raw' => mb_substr((string) $raw, 0, 500)];
        }
        return ['status' => $status, 'json' => $json, 'error' => $error];
    }
}
