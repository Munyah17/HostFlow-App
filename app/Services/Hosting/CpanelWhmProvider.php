<?php

declare(strict_types=1);

namespace App\Services\Hosting;

use App\Core\Logger;

/**
 * cPanel & WHM integration using the official WHM API 1 (JSON API) with API-token auth.
 *
 *   https://{host}:2087/json-api/{function}?api.version=1&...
 *   Authorization: whm {username}:{api_token}
 *
 * HostFlow is a remote caller, so it does not use in-cPanel mechanisms:
 * deprecated `<?cp Module::function ?>` tags, LiveAPI PHP/Perl, Template Toolkit,
 * or cPanel frontend HTML / `$FORM` POST (e.g. /frontend/jupiter/.../create).
 * Account actions go through WHM `uapi_cpanel` then `cpanel` (UAPI v3, API 2).
 * SSO uses WHM `create_user_session` (a one-time login URL), never UI form posts.
 *
 * Every response is checked for metadata.result === 1. HTTP 200 alone is never
 * treated as success. State-changing operations are re-verified by reading the
 * account back from the server before success is reported.
 *
 * Reference: https://api.docs.cpanel.net/whm/introduction
 */
final class CpanelWhmProvider implements HostingProviderInterface
{
    /** @var callable(string $url, array $headers, int $timeout): array{status:int, body:string, error:?string} */
    private $http;

    /** Cached cPanel account used for UAPI / API 2 probes when the WHM user is root. */
    private ?string $cpanelUser = null;

    public function __construct(
        private string $hostname,
        private string $username,
        private string $apiToken,
        private int $port = 2087,
        private bool $verifySsl = true,
        ?callable $http = null,
    ) {
        $this->http = $http ?? [$this, 'curlRequest'];
    }

    public static function fromRow(array $provider, ?callable $http = null): self
    {
        $token = (string) ($provider['api_token'] ?? '');
        if ($token !== '') {
            $token = \App\Core\Crypto::decrypt($token);
        }
        return new self((string) $provider['hostname'], (string) $provider['username'], $token, (int) ($provider['port'] ?: 2087), (bool) $provider['verify_ssl'], $http);
    }

    // ---------------------------------------------------------------- API ops

    public function testConnection(): ProviderResult
    {
        $version = $this->call('version');
        if (!$version->success) {
            return $version;
        }
        $privs = $this->call('myprivs');
        $privileges = $privs->success ? (array) ($privs->data['privileges'] ?? []) : [];
        // WHM may return privileges as a list of maps — flatten to acl => granted.
        if (isset($privileges[0]) && is_array($privileges[0])) {
            $flat = [];
            foreach ($privileges as $p) {
                $flat += (array) $p;
            }
            $privileges = $flat;
        }
        $required = ['list-accts', 'acct-summary', 'create-acct', 'suspend-acct', 'upgrade-account', 'kill-acct', 'create-user-session', 'list-pkgs', 'add-pkg', 'edit-pkg', 'cpanel-api'];
        $missing = [];
        if (empty($privileges['all'])) {
            foreach ($required as $acl) {
                if (empty($privileges[$acl])) {
                    $missing[] = $acl;
                }
            }
        }
        $message = 'Connected to cPanel & WHM ' . ($version->data['version'] ?? '');
        if (!$privs->success) {
            $message .= '. Could not read privileges: ' . $privs->message;
        } elseif ($missing) {
            $message .= '. Missing reseller privileges: ' . implode(', ', $missing) . ' — related operations will fail until granted.';
        }
        return ProviderResult::ok($message, ['version' => $version->data['version'] ?? null, 'privileges' => $privileges, 'missing_privileges' => $missing]);
    }

    public function getResellerInfo(): ProviderResult
    {
        $counts = $this->call('acctcounts');
        if (!$counts->success) {
            return $counts;
        }
        $r = (array) ($counts->data['reseller'] ?? []);
        return ProviderResult::ok('OK', [
            'user' => $r['user'] ?? $this->username,
            'active' => (int) ($r['active'] ?? 0),
            'suspended' => (int) ($r['suspended'] ?? 0),
            'limit' => isset($r['limit']) ? (int) $r['limit'] : null,
        ]);
    }

    public function listPackages(): ProviderResult
    {
        $res = $this->call('listpkgs');
        if (!$res->success) {
            return $res;
        }
        $out = [];
        foreach ((array) ($res->data['pkg'] ?? []) as $pkg) {
            $out[] = [
                'name' => (string) ($pkg['name'] ?? ''),
                'disk_mb' => self::limit($pkg['QUOTA'] ?? null),
                'bandwidth_mb' => self::limit($pkg['BWLIMIT'] ?? null),
                'email_accounts' => self::limit($pkg['MAXPOP'] ?? null),
                'databases' => self::limit($pkg['MAXSQL'] ?? null),
                'domains' => self::limit($pkg['MAXADDON'] ?? null),
                'subdomains' => self::limit($pkg['MAXSUB'] ?? null),
                'parked_domains' => self::limit($pkg['MAXPARK'] ?? null),
                'ftp_accounts' => self::limit($pkg['MAXFTP'] ?? null),
                'mailing_lists' => self::limit($pkg['MAXLST'] ?? null),
                'api_tokens' => self::limit($pkg['MAXTOKENS'] ?? null),
            ];
        }
        return ProviderResult::ok('OK', $out);
    }

    public function createPackage(array $spec): ProviderResult
    {
        $name = trim((string) ($spec['name'] ?? ''));
        if ($name === '') {
            return ProviderResult::fail('Package name is required.');
        }
        $res = $this->call('addpkg', $this->packageParams($spec + ['name' => $name], fillDefaults: true), 60);
        if ($res->success) {
            // Verify it is really there before reporting success.
            $check = $this->call('listpkgs');
            $found = false;
            foreach ((array) ($check->data['pkg'] ?? []) as $pkg) {
                if (strcasecmp((string) ($pkg['name'] ?? ''), $name) === 0) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                return ProviderResult::fail('WHM reported success but the package was not found in listpkgs.', null, transient: true);
            }
        }
        return $res;
    }

    public function updatePackage(string $name, array $spec): ProviderResult
    {
        $name = trim($name);
        if ($name === '') {
            return ProviderResult::fail('Package name is required.');
        }
        // WHM editpkg identifies the package via 'pkgname'; only send fields the caller provided.
        $allowed = ['disk_mb', 'bandwidth_mb', 'email_accounts', 'databases', 'domains', 'parked_domains', 'subdomains', 'ftp_accounts', 'mailing_lists', 'api_tokens'];
        $partial = array_intersect_key($spec, array_flip($allowed));
        return $this->call('editpkg', $this->packageParams($partial, fillDefaults: false) + ['pkgname' => $name], 60);
    }

    public function deletePackage(string $name): ProviderResult
    {
        $name = trim($name);
        if ($name === '') {
            return ProviderResult::fail('Package name is required.');
        }
        // Refuse to delete a package still assigned to accounts on this server.
        $accts = $this->listAccounts();
        if ($accts->success) {
            $users = [];
            foreach ($accts->data as $a) {
                if (strcasecmp((string) ($a['package'] ?? ''), $name) === 0) {
                    $users[] = (string) $a['username'];
                }
            }
            if ($users) {
                return ProviderResult::fail("Cannot delete '{$name}' — still used by " . count($users) . ' account(s): ' . implode(', ', array_slice($users, 0, 10)) . (count($users) > 10 ? ', …' : ''));
            }
        }
        return $this->call('killpkg', ['pkgname' => $name], 60);
    }

    /**
     * Normalise a HostFlow package spec into WHM addpkg/editpkg params.
     * This WHM version expects QUOTA/BWLIMIT in bytes (verified on v11.138);
     * unlimited MAX* fields take the literal 'unlimited'.
     */
    private function packageParams(array $spec, bool $fillDefaults = true): array
    {
        $mb = fn ($v) => ($v === null || $v === '') ? 'unlimited' : (int) round(((float) $v) * 1048576);
        $max = fn ($v) => ($v === null || $v === '') ? 'unlimited' : max(0, (int) $v);
        $map = [
            'disk_mb' => 'QUOTA', 'bandwidth_mb' => 'BWLIMIT', 'ftp_accounts' => 'MAXFTP',
            'databases' => 'MAXSQL', 'email_accounts' => 'MAXPOP', 'mailing_lists' => 'MAXLST',
            'subdomains' => 'MAXSUB', 'parked_domains' => 'MAXPARK', 'domains' => 'MAXADDON',
            'api_tokens' => 'MAXTOKENS',
        ];
        $params = [];
        if (array_key_exists('name', $spec)) {
            $params['name'] = (string) $spec['name'];
        }
        foreach ($map as $key => $whm) {
            if (array_key_exists($key, $spec) || $fillDefaults) {
                $params[$whm] = in_array($whm, ['QUOTA', 'BWLIMIT'], true) ? $mb($spec[$key] ?? null) : $max($spec[$key] ?? null);
            }
        }
        return $params;
    }

    public function listAccounts(): ProviderResult
    {
        // Scope to accounts owned by this reseller via WHM API 1 output filtering
        // (api.filter.a.field=owner, eq). Reseller tokens are already scoped by WHM;
        // this mainly protects against a root-level token reconciling other
        // resellers' accounts. 'root' itself stays unfiltered so the sync report
        // can still surface every unmanaged account on the server.
        $params = [];
        if ($this->username !== '' && strtolower($this->username) !== 'root') {
            $params = [
                'api.filter.enable' => 1,
                'api.filter.a.field' => 'owner',
                'api.filter.a.arg0' => $this->username,
                'api.filter.a.type' => 'eq',
            ];
        }
        $res = $this->call('listaccts', $params);
        if (!$res->success) {
            return $res;
        }
        return ProviderResult::ok('OK', array_map([self::class, 'normaliseAccount'], (array) ($res->data['acct'] ?? [])));
    }

    public function getAccount(string $username): ProviderResult
    {
        if (!self::validUsername($username)) {
            return ProviderResult::fail('Invalid cPanel username.');
        }
        $res = $this->call('listaccts', ['search' => $username, 'searchtype' => 'user', 'searchmethod' => 'exact']);
        if (!$res->success) {
            return $res;
        }
        foreach ((array) ($res->data['acct'] ?? []) as $acct) {
            if (strtolower((string) ($acct['user'] ?? '')) === strtolower($username)) {
                return ProviderResult::ok('OK', self::normaliseAccount($acct));
            }
        }
        return ProviderResult::fail("Account '{$username}' does not exist on the server.", null, notFound: true);
    }

    public function createAccount(array $data): ProviderResult
    {
        $username = strtolower((string) ($data['username'] ?? ''));
        if (!self::validUsername($username)) {
            return ProviderResult::fail('Invalid cPanel username. Use 1-16 lowercase letters/digits, starting with a letter and not "test".');
        }
        if (empty($data['domain']) || empty($data['package'])) {
            return ProviderResult::fail('Domain and hosting package are required to create an account.');
        }
        $params = [
            'username' => $username,
            'domain' => strtolower((string) $data['domain']),
            'plan' => (string) $data['package'],
            'contactemail' => (string) ($data['email'] ?? ''),
        ];
        if (!empty($data['password'])) {
            $params['password'] = (string) $data['password'];
        }
        $res = $this->call('createacct', $params, 120);
        if (!$res->success) {
            return $res;
        }
        // Confirm the account really exists before reporting success.
        $verify = $this->getAccount($username);
        if (!$verify->success) {
            return ProviderResult::fail('WHM reported success but the account could not be verified: ' . $verify->message, transient: true);
        }
        return ProviderResult::ok('Account created', $verify->data);
    }

    public function suspendAccount(string $username, string $reason): ProviderResult
    {
        $res = $this->call('suspendacct', ['user' => $username, 'reason' => mb_substr($reason, 0, 250)]);
        if (!$res->success) {
            return $res;
        }
        $verify = $this->getAccount($username);
        if (!$verify->success || empty($verify->data['suspended'])) {
            return ProviderResult::fail('Suspension could not be verified on the server: ' . ($verify->success ? 'account is not suspended' : $verify->message), transient: true);
        }
        return ProviderResult::ok('Account suspended', $verify->data);
    }

    public function unsuspendAccount(string $username): ProviderResult
    {
        $res = $this->call('unsuspendacct', ['user' => $username]);
        if (!$res->success) {
            return $res;
        }
        $verify = $this->getAccount($username);
        if (!$verify->success || !empty($verify->data['suspended'])) {
            return ProviderResult::fail('Unsuspension could not be verified on the server: ' . ($verify->success ? 'account is still suspended' : $verify->message), transient: true);
        }
        return ProviderResult::ok('Account unsuspended', $verify->data);
    }

    public function changePackage(string $username, string $package): ProviderResult
    {
        $res = $this->call('changepackage', ['user' => $username, 'pkg' => $package], 90);
        if (!$res->success) {
            return $res;
        }
        $verify = $this->getAccount($username);
        if (!$verify->success || (string) $verify->data['package'] !== $package) {
            return ProviderResult::fail('Package change could not be verified on the server: ' . ($verify->success ? 'package is ' . $verify->data['package'] : $verify->message), transient: true);
        }
        return ProviderResult::ok('Package changed', $verify->data);
    }

    public function terminateAccount(string $username): ProviderResult
    {
        $res = $this->call('removeacct', ['username' => $username], 120);
        if (!$res->success) {
            return $res;
        }
        $verify = $this->getAccount($username);
        if (!$verify->notFound) {
            return ProviderResult::fail('Termination could not be verified: ' . ($verify->success ? 'the account still exists' : $verify->message), transient: true);
        }
        return ProviderResult::ok('Account terminated');
    }

    public function createLoginSession(string $username, string $service = 'cpanel', ?string $app = null): ProviderResult
    {
        $params = ['user' => $username, 'service' => $service === 'webmail' ? 'webmaild' : 'cpaneld'];
        if ($app) {
            $params['app'] = $app;
        }
        $res = $this->call('create_user_session', $params);
        if (!$res->success) {
            return $res;
        }
        $url = (string) ($res->data['url'] ?? '');
        if (!str_starts_with($url, 'https://') && !str_starts_with($url, 'http://')) {
            return ProviderResult::fail('WHM did not return a login URL.');
        }
        return ProviderResult::ok('Session created', ['url' => $url, 'expires' => $res->data['expires'] ?? null]);
    }

    // ------------------------------------------------- capability probes

    /** Installed PHP versions via WHM MultiPHP (`php_get_installed_versions`), then UAPI `LangPHP`. */
    public function phpVersions(): ProviderResult
    {
        $res = $this->call('php_get_installed_versions', [], 30);
        if ($res->success) {
            return $res;
        }
        $uapi = $this->cpanelUapi('LangPHP', 'php_get_installed_versions');
        return $uapi->success ? $uapi : $res;
    }

    /** Per-account bandwidth for the current period via WHM `showbw`. */
    public function bandwidthUsage(): ProviderResult
    {
        $res = $this->call('showbw', [], 60);
        if (!$res->success) {
            return $res;
        }
        $accounts = [];
        $totalUsed = 0;
        $totalLimit = 0;
        foreach ((array) ($res->data['acct'] ?? []) as $a) {
            $user = strtolower((string) ($a['user'] ?? ''));
            if ($user === '') {
                continue;
            }
            $used = (int) ($a['totalbytes'] ?? 0);
            $limit = isset($a['limit']) && is_numeric($a['limit']) ? (int) $a['limit'] : null;
            $accounts[$user] = [
                'used_bytes' => $used,
                'limit_bytes' => $limit,
                'domains' => count((array) ($a['bwusage'] ?? [])),
            ];
            $totalUsed += $used;
            $totalLimit += $limit ?? 0;
        }
        return ProviderResult::ok('OK', ['accounts' => $accounts, 'total_used' => $totalUsed, 'total_limit' => $totalLimit > 0 ? $totalLimit : null]);
    }

    /** Service statuses (httpd, mysql, ...) via WHM `servicestatus`. */
    public function serviceStatus(): ProviderResult
    {
        return $this->call('servicestatus', [], 30);
    }

    /**
     * Call a cPanel UAPI function through WHM (port 2087, API token auth — no cpsess).
     *
     * Prefers WHM API 1 `uapi_cpanel`, then the `cpanel` proxy with
     * `cpanel_jsonapi_apiversion=3`. Both require a cPanel account username
     * (root is invalid). See https://api.docs.cpanel.net/cpanel/introduction
     */
    public function cpanelUapi(string $module, string $func, array $params = [], ?string $asUser = null): ProviderResult
    {
        $user = $this->resolveCpanelUser($asUser);
        if ($user === null) {
            return ProviderResult::fail('A cPanel account is required to call UAPI (WHM user "' . $this->username . '" is not a cPanel user).');
        }

        $preferred = $this->call('uapi_cpanel', [
            'cpanel.user' => $user,
            'cpanel.module' => $module,
            'cpanel.function' => $func,
        ] + $params, 30);
        if ($preferred->success) {
            $unwrapped = $this->unwrapUapi($preferred->data, $module, $func);
            if ($unwrapped->success) {
                return $unwrapped;
            }
            // WHM accepted uapi_cpanel; a missing Cpanel::API module will not exist on the v3 proxy either.
            if (preg_match('/failed to load module|can\'t locate cpanel\/api/i', $unwrapped->message) === 1) {
                return $unwrapped;
            }
        }

        $legacy = $this->call('cpanel', [
            'cpanel_jsonapi_user' => $user,
            'cpanel_jsonapi_apiversion' => 3,
            'cpanel_jsonapi_module' => $module,
            'cpanel_jsonapi_func' => $func,
        ] + $params, 30);
        if ($legacy->success) {
            return $this->unwrapUapi($legacy->data, $module, $func);
        }

        return $preferred->success ? $this->unwrapUapi($preferred->data, $module, $func) : $legacy;
    }

    /**
     * Call a cPanel API 2 function through WHM `cpanel` (`cpanel_jsonapi_apiversion=2`).
     * API 2 is deprecated; use UAPI when the function exists. Kept as a fallback
     * for CloudLinux selectors that still only register API 2 modules.
     *
     * Filter/sort/columns/pagination use the official `api2_*` query params (booleans are 1/0).
     * Multiple filters share one `api2_filter=1` and suffix `_0`, `_1`, …
     * Columns use one `api2_columns=1` and `api2_columns_a`, `_b`, `_c`, …
     * Pagination uses `api2_paginate=1` plus start/size/page.
     *
     *   /json-api/cpanel?api.version=1&cpanel_jsonapi_user=…&cpanel_jsonapi_apiversion=2&…
     *
     * @param list<array{column:string,term?:string|int,type?:string}> $filters
     * @param array{column:string,method?:string,reverse?:bool|int}|null $sort
     * @param list<string> $columns
     * @param array{start?:int,size?:int,page?:int}|null $paginate
     */
    public function cpanelApi2(string $module, string $func, array $params = [], ?string $asUser = null, array $filters = [], ?array $sort = null, array $columns = [], ?array $paginate = null): ProviderResult
    {
        $user = $this->resolveCpanelUser($asUser);
        if ($user === null) {
            return ProviderResult::fail('A cPanel account is required to call API 2 (WHM user "' . $this->username . '" is not a cPanel user).');
        }

        $res = $this->call('cpanel', self::coerceApi2Flags([
            'cpanel_jsonapi_user' => $user,
            'cpanel_jsonapi_apiversion' => 2,
            'cpanel_jsonapi_module' => $module,
            'cpanel_jsonapi_func' => $func,
        ] + $params + self::api2FilterSortParams($filters, $sort, $columns, $paginate)), 30);
        if (!$res->success) {
            return $res;
        }

        $data = is_array($res->data) ? $res->data : [];
        $cpanel = (array) ($data['cpanelresult'] ?? $data);
        $error = $cpanel['error'] ?? null;
        $event = is_array($cpanel['event'] ?? null) ? $cpanel['event'] : [];
        $eventResult = $event['result'] ?? null;
        $reason = $error ?? ($event['reason'] ?? null);

        if ($error !== null && $error !== '') {
            return ProviderResult::fail('cPanel API 2 ' . $module . '::' . $func . ' failed: ' . (is_array($error) ? implode('; ', $error) : (string) $error));
        }
        if ($eventResult !== null) {
            if ((int) $eventResult !== 1) {
                return ProviderResult::fail('cPanel API 2 ' . $module . '::' . $func . ' failed: ' . (is_array($reason) ? implode('; ', $reason) : (string) ($reason ?: 'unknown error')));
            }
            return self::api2Success($cpanel);
        }
        // Official API 2 payloads include apiversion=2 and/or a data list. Do not
        // treat a UAPI-shaped cpanelresult (result.status) as API 2 success.
        if ((int) ($cpanel['apiversion'] ?? 0) === 2 || array_key_exists('data', $cpanel)) {
            return self::api2Success($cpanel);
        }
        return ProviderResult::fail('cPanel API 2 ' . $module . '::' . $func . ' failed: ' . (is_array($reason) ? implode('; ', $reason) : (string) ($reason ?: 'unknown error')));
    }

    /** @param array<string, mixed> $cpanel */
    private static function api2Success(array $cpanel): ProviderResult
    {
        $payload = $cpanel['data'] ?? [];
        if (isset($cpanel['paginate']) && is_array($cpanel['paginate'])) {
            return ProviderResult::ok('OK', ['data' => $payload, 'paginate' => $cpanel['paginate']]);
        }
        return ProviderResult::ok('OK', $payload);
    }

    /**
     * Official cPanel API 2 filter/sort/column query params.
     * One filter uses unnumbered keys; two or more use `_0`, `_1` and a single `api2_filter`.
     * Columns use one `api2_columns=1` and letter suffixes `_a`, `_b`, `_c`.
     *
     * @param list<array{column:string,term?:string|int,type?:string}> $filters
     * @param array{column:string,method?:string,reverse?:bool|int}|null $sort
     * @param list<string> $columns
     * @param array{start?:int,size?:int,page?:int}|null $paginate
     * @return array<string, int|string>
     */
    public static function api2FilterSortParams(array $filters, ?array $sort = null, array $columns = [], ?array $paginate = null): array
    {
        $out = [];
        $filters = array_values(array_filter($filters, static fn ($f) => is_array($f) && ($f['column'] ?? '') !== ''));
        if ($filters) {
            $out['api2_filter'] = 1;
            $numbered = count($filters) > 1;
            foreach ($filters as $i => $f) {
                $suffix = $numbered ? '_' . $i : '';
                $out['api2_filter_column' . $suffix] = (string) $f['column'];
                if (array_key_exists('term', $f) && $f['term'] !== null) {
                    $out['api2_filter_term' . $suffix] = (string) $f['term'];
                }
                if (($f['type'] ?? '') !== '') {
                    $out['api2_filter_type' . $suffix] = (string) $f['type'];
                }
            }
        }
        if (is_array($sort) && ($sort['column'] ?? '') !== '') {
            $out['api2_sort'] = 1;
            $out['api2_sort_column'] = (string) $sort['column'];
            if (($sort['method'] ?? '') !== '') {
                $out['api2_sort_method'] = (string) $sort['method'];
            }
            if (array_key_exists('reverse', $sort)) {
                $out['api2_sort_reverse'] = self::api2Bool($sort['reverse']);
            }
        }
        $columns = array_values(array_filter($columns, static fn ($c) => is_string($c) && $c !== ''));
        if ($columns) {
            $out['api2_columns'] = 1;
            foreach (array_slice($columns, 0, 26) as $i => $name) {
                $out['api2_columns_' . chr(ord('a') + $i)] = $name;
            }
        }
        if (is_array($paginate) && $paginate) {
            $out['api2_paginate'] = 1;
            if (isset($paginate['start'])) {
                $out['api2_paginate_start'] = (int) $paginate['start'];
            }
            if (isset($paginate['size'])) {
                $out['api2_paginate_size'] = (int) $paginate['size'];
            }
            if (isset($paginate['page'])) {
                $out['api2_paginate_page'] = (int) $paginate['page'];
            }
        }
        return $out;
    }

    /** cPanel & WHM APIs accept 1/0, not PHP true/false. */
    private static function coerceApi2Flags(array $params): array
    {
        foreach (['api2_filter', 'api2_sort', 'api2_sort_reverse', 'api2_columns', 'api2_paginate'] as $key) {
            if (array_key_exists($key, $params)) {
                $params[$key] = self::api2Bool($params[$key]);
            }
        }
        return $params;
    }

    private static function api2Bool(mixed $value): int
    {
        return ($value === true || $value === 1 || $value === '1') ? 1 : 0;
    }

    // ------------------------------------------------------------ transport

    /**
     * Resolve a cPanel account username for UAPI / API 2. Root and reseller
     * WHM logins are not cPanel users, so we pick the first owned account.
     */
    private function resolveCpanelUser(?string $asUser = null): ?string
    {
        if ($asUser !== null && trim($asUser) !== '') {
            return $this->cpanelUser = strtolower(trim($asUser));
        }
        if ($this->cpanelUser !== null) {
            return $this->cpanelUser;
        }
        $user = strtolower(trim($this->username));
        if ($user !== '' && $user !== 'root') {
            $accts = $this->listAccounts();
            if ($accts->success && is_array($accts->data) && $accts->data !== []) {
                foreach ($accts->data as $acct) {
                    $candidate = strtolower((string) ($acct['username'] ?? ''));
                    if ($candidate === $user) {
                        return $this->cpanelUser = $user;
                    }
                }
                foreach ($accts->data as $acct) {
                    $candidate = strtolower((string) ($acct['username'] ?? ''));
                    if ($candidate !== '' && $candidate !== 'root') {
                        return $this->cpanelUser = $candidate;
                    }
                }
            }
            return $this->cpanelUser = $user;
        }
        $accts = $this->listAccounts();
        if ($accts->success) {
            foreach ((array) $accts->data as $acct) {
                $candidate = strtolower((string) ($acct['username'] ?? ''));
                if ($candidate !== '' && $candidate !== 'root') {
                    return $this->cpanelUser = $candidate;
                }
            }
        }
        return null;
    }

    /** Unwrap UAPI output from `uapi_cpanel` (`data.uapi`) or `cpanel` (`data.cpanelresult.result`). */
    private function unwrapUapi(mixed $raw, string $module, string $func): ProviderResult
    {
        $data = is_array($raw) ? $raw : [];
        $uapi = $data['uapi'] ?? null;
        if (is_array($uapi) && (int) ($uapi['status'] ?? 0) === 1) {
            return ProviderResult::ok('OK', $uapi['data'] ?? []);
        }
        $cpanel = (array) ($data['cpanelresult'] ?? $data);
        $result = $cpanel['result'] ?? $uapi;
        if (is_array($result) && array_is_list($result) && isset($result[0]) && is_array($result[0])) {
            $result = $result[0];
        }
        if (is_array($result) && (int) ($result['status'] ?? 0) === 1) {
            return ProviderResult::ok('OK', $result['data'] ?? []);
        }
        $errors = is_array($result) ? ($result['errors'] ?? null) : null;
        $reason = $errors ?? ($cpanel['error'] ?? (is_array($uapi) ? ($uapi['errors'] ?? null) : null) ?? 'unknown error');
        return ProviderResult::fail('cPanel UAPI ' . $module . '::' . $func . ' failed: ' . (is_array($reason) ? implode('; ', $reason) : (string) $reason));
    }

    /**
     * Call a WHM API 1 function and validate the response envelope.
     * Token auth uses /json-api/{function}?api.version=1 on port 2087 (no cpsess).
     */
    public function call(string $function, array $params = [], int $timeout = 45): ProviderResult
    {
        if ($this->hostname === '' || $this->username === '' || $this->apiToken === '') {
            return ProviderResult::fail('Hosting provider credentials are incomplete (hostname, username and API token are required).');
        }
        $host = preg_replace('#^https?://#', '', rtrim($this->hostname, '/'));
        $url = sprintf('https://%s:%d/json-api/%s?%s', $host, $this->port, rawurlencode($function), http_build_query(['api.version' => 1] + $params, '', '&', PHP_QUERY_RFC3986));
        $headers = ['Authorization: whm ' . $this->username . ':' . $this->apiToken, 'Accept: application/json'];

        $response = ($this->http)($url, $headers, $timeout);
        $status = (int) ($response['status'] ?? 0);
        $body = (string) ($response['body'] ?? '');

        if (!empty($response['error'])) {
            Logger::error("WHM {$function} transport error", ['error' => $response['error']], 'hosting');
            return ProviderResult::fail('Could not connect to the hosting server: ' . $response['error'], transient: true);
        }
        if ($status === 401) {
            return ProviderResult::fail('Authentication failed (HTTP 401). Check the WHM username and API token.', permissionDenied: true);
        }
        if ($status === 403) {
            return ProviderResult::fail("Permission denied for '{$function}' (HTTP 403). Check the API token ACLs and that this HostFlow server’s public IP is on the token IP whitelist (WHM → Manage API Tokens).", permissionDenied: true);
        }
        if ($status >= 500 || $status === 0) {
            return ProviderResult::fail("Hosting server returned HTTP {$status} for '{$function}'.", transient: true);
        }
        $json = json_decode($body, true);
        if (!is_array($json) || !isset($json['metadata']) || !is_array($json['metadata'])) {
            Logger::error("WHM {$function} invalid response", ['status' => $status, 'body' => substr($body, 0, 500)], 'hosting');
            return ProviderResult::fail("Unexpected response from the hosting server for '{$function}' (HTTP {$status}).", transient: $status !== 200);
        }
        $meta = $json['metadata'];
        $reason = trim((string) ($meta['reason'] ?? ''));
        if ((int) ($meta['result'] ?? 0) !== 1) {
            $denied = (bool) preg_match('/permission|not allowed|access denied|privilege|acl/i', $reason);
            Logger::error("WHM {$function} failed", ['reason' => $reason, 'params' => self::redact($params)], 'hosting');
            return ProviderResult::fail(($denied ? 'Permission denied: ' : 'WHM error: ') . ($reason ?: 'unknown error') . " ({$function})", $json['data'] ?? null, permissionDenied: $denied);
        }
        return ProviderResult::ok($reason ?: 'OK', $json['data'] ?? []);
    }

    private function curlRequest(string $url, array $headers, int $timeout): array
    {
        $startedAt = microtime(true);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => $this->verifySsl,
            CURLOPT_SSL_VERIFYHOST => $this->verifySsl ? 2 : 0,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => 'HostFlow/' . app_version(),
        ]);
        $body = curl_exec($ch);
        $error = $body === false ? curl_error($ch) : null;
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        \App\Services\SystemEventLogger::api('whm', 'GET', $url, $status, $error, $startedAt);
        return ['status' => $status, 'body' => (string) $body, 'error' => $error];
    }

    // -------------------------------------------------------------- helpers

    public static function validUsername(string $u): bool
    {
        return (bool) preg_match('/^[a-z][a-z0-9]{0,15}$/', $u) && !str_starts_with($u, 'test');
    }

    public static function normaliseAccount(array $a): array
    {
        $start = isset($a['unix_startdate']) && is_numeric($a['unix_startdate']) ? date('Y-m-d H:i:s', (int) $a['unix_startdate']) : null;
        return [
            'username' => (string) ($a['user'] ?? ''),
            'domain' => strtolower((string) ($a['domain'] ?? '')),
            'package' => (string) ($a['plan'] ?? ''),
            'suspended' => (int) ($a['suspended'] ?? 0) === 1,
            'suspend_reason' => isset($a['suspendreason']) && $a['suspendreason'] !== 'not suspended' ? (string) $a['suspendreason'] : null,
            'email' => (string) ($a['email'] ?? ''),
            'disk_used_mb' => self::sizeToMb($a['diskused'] ?? null),
            'disk_limit_mb' => self::sizeToMb($a['disklimit'] ?? null),
            'created_at' => $start,
            'owner' => (string) ($a['owner'] ?? ''),
            'ip' => (string) ($a['ip'] ?? ''),
            'partition' => (string) ($a['partition'] ?? ''),
            'theme' => (string) ($a['theme'] ?? ''),
            'inodes_used' => isset($a['inodesused']) && is_numeric($a['inodesused']) ? (int) $a['inodesused'] : null,
            'max_subdomains' => self::limit($a['maxsub'] ?? null),
            'max_parked' => self::limit($a['maxparked'] ?? null),
            'max_addon_domains' => self::limit($a['maxaddons'] ?? null),
            'noshell' => (string) ($a['shell'] ?? '') === '/usr/local/cpanel/bin/noshell',
            'backup' => (int) ($a['backup'] ?? 0) === 1,
            'has_backup' => (int) ($a['has_backup'] ?? 0) === 1,
            'is_locked' => (int) ($a['is_locked'] ?? 0) === 1,
            'temporary' => (int) ($a['temporary'] ?? 0) === 1,
        ];
    }

    /** "14M" / "1.5G" / "unlimited" / 500 → MB (null = unlimited/unknown). */
    public static function sizeToMb(mixed $value): ?float
    {
        if ($value === null || $value === '' || strtolower((string) $value) === 'unlimited') {
            return null;
        }
        if (is_numeric($value)) {
            return (float) $value;
        }
        if (preg_match('/^([\d.]+)\s*([KMGT]?)/i', (string) $value, $m)) {
            $n = (float) $m[1];
            return match (strtoupper($m[2])) {
                'K' => round($n / 1024, 2),
                'G' => $n * 1024,
                'T' => $n * 1048576,
                default => $n,
            };
        }
        return null;
    }

    private static function limit(mixed $value): ?float
    {
        if ($value === null || $value === '' || strtolower((string) $value) === 'unlimited') {
            return null;
        }
        return is_numeric($value) ? (float) $value : null;
    }

    private static function redact(array $params): array
    {
        foreach (['password', 'pass'] as $k) {
            if (isset($params[$k])) {
                $params[$k] = '***';
            }
        }
        return $params;
    }
}
