<?php

declare(strict_types=1);

namespace App\Services\Domains;

use App\Services\Hosting\ProviderResult;
use App\Services\Settings;

/**
 * Nivacity registrar API client (https://nivacity.com).
 *
 * NOTE: Nivacity's API documentation is pending — endpoint paths, auth scheme
 * and response shapes below follow the most common registrar-API conventions
 * and are isolated in this class so they can be adjusted in one place once
 * the official docs arrive. See docs/NIVACITY.md for the integration checklist.
 */
final class NivacityRegistrar implements DomainRegistrarInterface
{
    // TODO(nivacity-docs): confirm endpoint paths, auth headers and response envelope.
    private const ENDPOINTS = [
        'ping' => '/v1/ping',
        'check' => '/v1/domains/check',
        'register' => '/v1/domains/register',
        'domain' => '/v1/domains/{domain}',          // GET
        'renew' => '/v1/domains/{domain}/renew',     // POST
        'nameservers' => '/v1/domains/{domain}/nameservers', // PUT
    ];

    public function id(): string
    {
        return 'nivacity';
    }

    public function label(): string
    {
        return 'Nivacity';
    }

    private function baseUrl(): string
    {
        return rtrim((string) Settings::get('nivacity_api_url', 'https://api.nivacity.com'), '/');
    }

    private function apiKey(): string
    {
        // Settings decrypts SECRET_KEYS automatically.
        return (string) Settings::get('nivacity_api_key', '');
    }

    private function apiSecret(): string
    {
        return (string) Settings::get('nivacity_api_secret', '');
    }

    /** Registrant contact from settings (used for every registration). */
    public static function registrantContact(): array
    {
        return [
            'first_name' => (string) Settings::get('nivacity_reg_first', ''),
            'last_name' => (string) Settings::get('nivacity_reg_last', ''),
            'email' => (string) Settings::get('nivacity_reg_email', ''),
            'phone' => (string) Settings::get('nivacity_reg_phone', ''),
            'address' => (string) Settings::get('nivacity_reg_address', ''),
            'city' => (string) Settings::get('nivacity_reg_city', ''),
            'country' => (string) Settings::get('nivacity_reg_country', ''),
            'postal_code' => (string) Settings::get('nivacity_reg_postal', ''),
        ];
    }

    public function testConnection(): ProviderResult
    {
        if ($this->apiKey() === '') {
            return ProviderResult::fail('Nivacity API key is not configured (Settings → Domain registrar).');
        }
        $res = $this->request('GET', self::ENDPOINTS['ping']);
        if (!$res->success) {
            return $res;
        }
        return ProviderResult::ok('Connected to Nivacity API.');
    }

    public function checkAvailability(string $domain): ProviderResult
    {
        $res = $this->request('GET', self::ENDPOINTS['check'], ['domain' => strtolower(trim($domain))]);
        if (!$res->success) {
            return $res;
        }
        $d = $res->data;
        // Defensive parsing: accept several common response shapes.
        $available = $d['available'] ?? $d['status'] ?? null;
        if ($available === null) {
            return ProviderResult::fail('Nivacity availability response did not include an "available" flag — check API docs.');
        }
        return ProviderResult::ok('OK', [
            'available' => (bool) $available,
            'price' => isset($d['price']) ? (float) $d['price'] : (isset($d['register_price']) ? (float) $d['register_price'] : null),
            'premium' => (bool) ($d['premium'] ?? false),
            'reason' => $d['reason'] ?? null,
        ]);
    }

    public function register(string $domain, int $years, array $contact): ProviderResult
    {
        $contact = array_filter($contact, fn ($v) => $v !== '' && $v !== null);
        if (!$contact) {
            $contact = self::registrantContact();
        }
        $res = $this->request('POST', self::ENDPOINTS['register'], [
            'domain' => strtolower(trim($domain)),
            'years' => $years,
            'contact' => $contact,
        ]);
        if (!$res->success) {
            return $res;
        }
        $d = $res->data;
        return ProviderResult::ok('Registered', [
            'reference' => (string) ($d['reference'] ?? $d['order_id'] ?? $d['id'] ?? ''),
            'expiry_date' => self::dateOrNull($d['expiry_date'] ?? $d['expires'] ?? null),
            'nameservers' => isset($d['nameservers']) ? implode(',', (array) $d['nameservers']) : null,
        ]);
    }

    public function renew(string $domain, int $years): ProviderResult
    {
        $res = $this->request('POST', str_replace('{domain}', rawurlencode(strtolower(trim($domain))), self::ENDPOINTS['renew']), [
            'years' => $years,
        ]);
        if (!$res->success) {
            return $res;
        }
        $d = $res->data;
        return ProviderResult::ok('Renewed', [
            'expiry_date' => self::dateOrNull($d['expiry_date'] ?? $d['expires'] ?? null),
            'reference' => isset($d['reference']) ? (string) $d['reference'] : (isset($d['order_id']) ? (string) $d['order_id'] : null),
        ]);
    }

    public function getDomain(string $domain): ProviderResult
    {
        $res = $this->request('GET', str_replace('{domain}', rawurlencode(strtolower(trim($domain))), self::ENDPOINTS['domain']));
        if (!$res->success) {
            return $res;
        }
        $d = $res->data;
        return ProviderResult::ok('OK', [
            'status' => strtolower((string) ($d['status'] ?? 'unknown')),
            'expiry_date' => self::dateOrNull($d['expiry_date'] ?? $d['expires'] ?? null),
            'nameservers' => isset($d['nameservers']) ? implode(',', (array) $d['nameservers']) : (isset($d['nameserver']) ? (string) $d['nameserver'] : null),
            'reference' => isset($d['reference']) ? (string) $d['reference'] : (isset($d['id']) ? (string) $d['id'] : null),
        ]);
    }

    public function setNameservers(string $domain, array $nameservers): ProviderResult
    {
        $res = $this->request('PUT', str_replace('{domain}', rawurlencode(strtolower(trim($domain))), self::ENDPOINTS['nameservers']), [
            'nameservers' => array_values($nameservers),
        ]);
        if (!$res->success) {
            return $res;
        }
        return ProviderResult::ok('Nameservers updated', ['nameservers' => implode(',', $nameservers)]);
    }

    // ------------------------------------------------------------ transport

    /**
     * @return ProviderResult with ->data = decoded response body (array)
     */
    private function request(string $method, string $path, array $params = []): ProviderResult
    {
        $key = $this->apiKey();
        if ($key === '') {
            return ProviderResult::fail('Nivacity API key is not configured (Settings → Domain registrar).');
        }
        $url = $this->baseUrl() . $path;
        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
            // TODO(nivacity-docs): confirm auth scheme (Bearer vs X-API-Key vs signed requests).
            'Authorization: Bearer ' . $key,
            'X-API-Key: ' . $key,
        ];
        if ($this->apiSecret() !== '') {
            $headers[] = 'X-API-Secret: ' . $this->apiSecret();
        }
        $startedAt = microtime(true);
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT => 'HostFlow/' . app_version(),
        ];
        if ($method === 'GET') {
            if ($params) {
                $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
                curl_setopt($ch, CURLOPT_URL, $url);
            }
        } else {
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($params));
        }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = $body === false ? curl_error($ch) : null;
        curl_close($ch);
        \App\Services\SystemEventLogger::api('nivacity', $method, $url, $status, $error, $startedAt);

        if ($error) {
            return ProviderResult::fail('Could not reach Nivacity API: ' . $error, transient: true);
        }
        $json = json_decode((string) $body, true);
        if (!is_array($json)) {
            return ProviderResult::fail("Nivacity API returned an invalid response (HTTP {$status}).", transient: $status >= 500);
        }
        // TODO(nivacity-docs): confirm error envelope (e.g. {"error": {...}} vs {"success": false}).
        if (isset($json['error'])) {
            $msg = is_array($json['error']) ? (string) ($json['error']['message'] ?? json_encode($json['error'])) : (string) $json['error'];
            return ProviderResult::fail('Nivacity API error: ' . $msg, transient: $status >= 500);
        }
        if (isset($json['success']) && $json['success'] === false) {
            return ProviderResult::fail('Nivacity API error: ' . (string) ($json['message'] ?? 'unknown'), transient: $status >= 500);
        }
        if ($status >= 400) {
            return ProviderResult::fail("Nivacity API HTTP {$status}: " . mb_substr((string) $body, 0, 300), transient: $status >= 500);
        }
        // Unwrap common envelopes: {data: {...}} or {result: {...}}
        $data = $json['data'] ?? $json['result'] ?? $json;
        return ProviderResult::ok('OK', is_array($data) ? $data : ['value' => $data]);
    }

    private static function dateOrNull(mixed $value): ?string
    {
        if (!$value || !is_string($value)) {
            return null;
        }
        $ts = strtotime($value);
        return $ts ? date('Y-m-d', $ts) : null;
    }
}
