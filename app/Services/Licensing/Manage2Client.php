<?php

declare(strict_types=1);

namespace App\Services\Licensing;

use App\Core\Logger;
use App\Services\Hosting\ProviderResult;
use App\Services\Settings;

/**
 * cPanel Manage2 license API (https://manage2.cpanel.net).
 *
 *   GET/POST https://manage2.cpanel.net/{Function}.cgi
 *   Always pass output=json in the same place as the other parameters
 *   (query for GET, body for POST). Mixing query + POST body drops the query.
 *
 * Auth: HTTP Basic (Manage2 email + password), or `apikey` after key registration.
 * The calling IP must be on Manage2 → Dashboard → Security → Add an Access IP.
 *
 * Success is status === 1. HTTP 200 is never enough.
 *
 * Reference: https://docs.cpanel.net/manage2/knowledge-base/guide-to-the-manage2-api/
 */
final class Manage2Client
{
    private const DEFAULT_URL = 'https://manage2.cpanel.net';

    /** @var callable(string $url, array $headers, int $timeout, ?string $body): array{status:int, body:string, error:?string} */
    private $http;

    public function __construct(
        private string $username,
        private string $password,
        private string $apiKey = '',
        private string $baseUrl = self::DEFAULT_URL,
        private bool $verifySsl = true,
        ?callable $http = null,
    ) {
        $this->http = $http ?? [$this, 'curlRequest'];
    }

    public static function fromSettings(?callable $http = null): self
    {
        return new self(
            (string) Settings::get('manage2_user', ''),
            (string) Settings::get('manage2_password', ''),
            (string) Settings::get('manage2_apikey', ''),
            (string) Settings::get('manage2_url', self::DEFAULT_URL),
            true,
            $http,
        );
    }

    public function configured(): bool
    {
        return $this->apiKey !== '' || ($this->username !== '' && $this->password !== '');
    }

    public function testConnection(): ProviderResult
    {
        $res = $this->listPackages(expand: false);
        if (!$res->success) {
            return $res;
        }
        $n = is_array($res->data) ? count($res->data) : 0;
        return ProviderResult::ok('Connected to Manage2 (' . $n . ' license package' . ($n === 1 ? '' : 's') . ').', $res->data);
    }

    /** List Package Information (`XMLpackageInfo`). */
    public function listPackages(bool $expand = true): ProviderResult
    {
        $params = $expand ? ['expand' => 1] : [];
        $res = $this->call('XMLpackageInfo', $params);
        if (!$res->success) {
            return $res;
        }
        return ProviderResult::ok($res->message, self::normalizePackages($res->data));
    }

    /**
     * List License Information (`XMLlicenseInfo`).
     *
     * @param array{expired?:bool|int,liscid?:string,ip?:string,groupid?:string,packageid?:string,maxage?:int,els?:bool|int} $filters
     */
    public function listLicenses(array $filters = []): ProviderResult
    {
        $params = [];
        if (array_key_exists('expired', $filters)) {
            $params['expired'] = self::flag($filters['expired']);
        }
        foreach (['liscid', 'ip', 'groupid', 'group', 'packageid', 'package'] as $k) {
            if (($filters[$k] ?? '') !== '') {
                $params[$k] = (string) $filters[$k];
            }
        }
        if (isset($filters['maxage'])) {
            $params['maxage'] = (int) $filters['maxage'];
        }
        if (array_key_exists('els', $filters)) {
            $params['els'] = self::flag($filters['els']);
        }
        $res = $this->call('XMLlicenseInfo', $params);
        if (!$res->success) {
            return $res;
        }
        return ProviderResult::ok($res->message, self::normalizeLicenses($res->data));
    }

    /** Raw Lookup (`XMLRawlookup`) by IP. */
    public function lookupByIp(string $ip): ProviderResult
    {
        $ip = trim($ip);
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return ProviderResult::fail('A valid IP address is required.');
        }
        $res = $this->call('XMLRawlookup', ['ip' => $ip, 'all' => 1]);
        if (!$res->success) {
            return $res;
        }
        $licenses = $res->data['license'] ?? $res->data['licenses'] ?? [];
        if (isset($licenses['ip']) || isset($licenses['licenseid'])) {
            $licenses = [$licenses];
        }
        return ProviderResult::ok($res->message, is_array($licenses) ? array_values($licenses) : []);
    }

    /** Add Licenses (`XMLlicenseAdd`). dryrun defaults to 0 (activate). */
    public function addLicense(array $params): ProviderResult
    {
        if (($params['packageid'] ?? '') === '') {
            return ProviderResult::fail('packageid is required.');
        }
        $params['dryrun'] = self::flag($params['dryrun'] ?? 0);
        $params['force'] = self::flag($params['force'] ?? 1);
        return $this->call('XMLlicenseAdd', $params, 'POST');
    }

    /** Reactivate Expired Licenses (`XMLlicenseReActivate`). */
    public function reactivateLicense(string $liscid, bool $force = false, bool $dryrun = false): ProviderResult
    {
        $liscid = trim($liscid);
        if ($liscid === '') {
            return ProviderResult::fail('liscid is required.');
        }
        return $this->call('XMLlicenseReActivate', [
            'liscid' => $liscid,
            'force' => self::flag($force),
            'dryrun' => self::flag($dryrun),
        ], 'POST');
    }

    /** Expire Licenses (`XMLlicenseExpire`). */
    public function expireLicense(string $liscid, string $reason = 'Normal Cancellation - No Security Risk', string $expcode = 'normal'): ProviderResult
    {
        $liscid = trim($liscid);
        if ($liscid === '') {
            return ProviderResult::fail('liscid is required.');
        }
        return $this->call('XMLlicenseExpire', [
            'liscid' => $liscid,
            'reason' => $reason !== '' ? $reason : 'Normal Cancellation - No Security Risk',
            'expcode' => $expcode !== '' ? $expcode : 'normal',
        ], 'POST');
    }

    /** Change a License IP Address (`XMLtransfer`). */
    public function changeLicenseIp(string $oldIp, string $newIp, ?string $packageid = null, bool $force = false, bool $dryrun = false): ProviderResult
    {
        if (filter_var($oldIp, FILTER_VALIDATE_IP) === false || filter_var($newIp, FILTER_VALIDATE_IP) === false) {
            return ProviderResult::fail('oldip and newip must be valid IP addresses.');
        }
        $params = [
            'oldip' => $oldIp,
            'newip' => $newIp,
            'force' => self::flag($force),
            'dryrun' => self::flag($dryrun),
        ];
        if ($packageid) {
            $params['packageid'] = $packageid;
        }
        return $this->call('XMLtransfer', $params, 'POST');
    }

    /**
     * Call a Manage2 CGI function. $function is the script name without `.cgi`.
     *
     * @param array<string, scalar> $params
     */
    public function call(string $function, array $params = [], string $method = 'GET', int $timeout = 30): ProviderResult
    {
        $function = preg_replace('/\.cgi$/i', '', $function) ?? $function;
        if (!preg_match('/^XML[A-Za-z0-9]+$/', $function)) {
            return ProviderResult::fail('Invalid Manage2 function name.');
        }
        if (!$this->configured()) {
            return ProviderResult::fail('Manage2 credentials are incomplete. Set the account email and password, or an API key (Settings → cPanel licenses).');
        }

        $base = rtrim($this->baseUrl !== '' ? $this->baseUrl : self::DEFAULT_URL, '/');
        if (!str_starts_with($base, 'https://')) {
            return ProviderResult::fail('Manage2 URL must be https://manage2.cpanel.net (or your Manage2 host).');
        }

        $query = ['output' => 'json'] + $params;
        if ($this->apiKey !== '') {
            $query['apikey'] = $this->apiKey;
        }
        $encoded = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $method = strtoupper($method) === 'POST' ? 'POST' : 'GET';
        $url = $base . '/' . $function . '.cgi';
        $body = null;
        if ($method === 'GET') {
            $url .= '?' . $encoded;
        } else {
            $body = $encoded;
        }

        $headers = ['Accept: application/json'];
        if ($this->username !== '' && $this->password !== '') {
            $headers[] = 'Authorization: Basic ' . base64_encode($this->username . ':' . $this->password);
        }
        if ($method === 'POST') {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }

        $response = ($this->http)($url, $headers, $timeout, $body);
        $status = (int) ($response['status'] ?? 0);
        $raw = (string) ($response['body'] ?? '');

        if (!empty($response['error'])) {
            Logger::error("Manage2 {$function} transport error", ['error' => $response['error']], 'licensing');
            return ProviderResult::fail('Could not connect to Manage2: ' . $response['error'], transient: true);
        }
        if ($status === 401) {
            return ProviderResult::fail('Authentication failed (HTTP 401). Check the Manage2 email/password or API key.', permissionDenied: true);
        }
        if ($status === 403) {
            return ProviderResult::fail('Permission denied (HTTP 403). Add this HostFlow server’s public IP in Manage2 → Dashboard → Security → Add an Access IP.', permissionDenied: true);
        }
        if ($status >= 500 || $status === 0) {
            return ProviderResult::fail("Manage2 returned HTTP {$status} for {$function}.", transient: true);
        }
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            Logger::error("Manage2 {$function} invalid response", ['status' => $status, 'body' => substr($raw, 0, 500)], 'licensing');
            return ProviderResult::fail("Unexpected Manage2 response for {$function} (HTTP {$status}).", transient: $status !== 200);
        }
        $reason = trim((string) ($json['reason'] ?? ''));
        if ((int) ($json['status'] ?? 0) !== 1) {
            $denied = (bool) preg_match('/permission|not allowed|access denied|access ip|authenticate/i', $reason);
            Logger::error("Manage2 {$function} failed", ['reason' => $reason], 'licensing');
            return ProviderResult::fail(($denied ? 'Permission denied: ' : 'Manage2 error: ') . ($reason !== '' ? $reason : 'unknown error') . " ({$function})", $json, permissionDenied: $denied);
        }
        return ProviderResult::ok($reason !== '' ? $reason : 'OK', $json);
    }

    /** @return list<array{id:string,name:string}>|list<array<string,mixed>> */
    private static function normalizePackages(mixed $data): array
    {
        $data = is_array($data) ? $data : [];
        if (isset($data['package']) && is_array($data['package'])) {
            return array_values($data['package']);
        }
        $packages = $data['packages'] ?? [];
        if (!is_array($packages)) {
            return [];
        }
        $out = [];
        $maps = array_is_list($packages) ? $packages : [$packages];
        foreach ($maps as $map) {
            if (!is_array($map)) {
                continue;
            }
            foreach ($map as $id => $name) {
                if (is_array($name)) {
                    $out[] = $name;
                    continue;
                }
                $out[] = ['id' => (string) $id, 'name' => (string) $name];
            }
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private static function normalizeLicenses(mixed $data): array
    {
        $data = is_array($data) ? $data : [];
        $licenses = $data['licenses'] ?? $data['license'] ?? [];
        if (!is_array($licenses)) {
            return [];
        }
        if (isset($licenses['licenseid']) || isset($licenses['ip'])) {
            return [$licenses];
        }
        $out = [];
        foreach ($licenses as $row) {
            if (is_array($row)) {
                $out[] = $row;
            }
        }
        return $out;
    }

    private static function flag(mixed $value): int
    {
        return ($value === true || $value === 1 || $value === '1') ? 1 : 0;
    }

    /** @return array{status:int, body:string, error:?string} */
    private function curlRequest(string $url, array $headers, int $timeout, ?string $body = null): array
    {
        $startedAt = microtime(true);
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => $this->verifySsl,
            CURLOPT_SSL_VERIFYHOST => $this->verifySsl ? 2 : 0,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => 'HostFlow/' . app_version(),
        ];
        if ($body !== null) {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $error = $raw === false ? curl_error($ch) : null;
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        \App\Services\SystemEventLogger::api('manage2', $body === null ? 'GET' : 'POST', $url, $status, $error, $startedAt);
        return ['status' => $status, 'body' => (string) $raw, 'error' => $error];
    }
}
