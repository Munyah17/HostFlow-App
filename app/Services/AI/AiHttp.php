<?php

declare(strict_types=1);

namespace App\Services\AI;

/** Shared HTTP helper for AI providers (curl, JSON). */
final class AiHttp
{
    /** POST JSON, return decoded body. Throws on HTTP/transport errors. */
    public static function postJson(string $url, array $headers, array $payload, int $timeout = 60): array
    {
        $startedAt = microtime(true);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers),
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        $response = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        \App\Services\SystemEventLogger::api('ai', 'POST', $url, $code, $response === false ? $error : null, $startedAt);
        if ($response === false) {
            throw new \RuntimeException('AI API unreachable: ' . $error);
        }
        $data = json_decode((string) $response, true);
        if ($code >= 300) {
            $msg = $data['error']['message'] ?? $data['message'] ?? mb_substr((string) $response, 0, 300);
            throw new \RuntimeException("AI API error (HTTP {$code}): {$msg}");
        }
        if (!is_array($data)) {
            throw new \RuntimeException('AI API returned an invalid response.');
        }
        return $data;
    }

    /** GET JSON with auth headers. */
    public static function getJson(string $url, array $headers, int $timeout = 20): array
    {
        $startedAt = microtime(true);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        \App\Services\SystemEventLogger::api('ai', 'GET', $url, $code, $response === false ? $error : null, $startedAt);
        if ($response === false) {
            throw new \RuntimeException('AI API unreachable: ' . $error);
        }
        $data = json_decode((string) $response, true);
        if ($code >= 300) {
            $msg = $data['error']['message'] ?? $data['message'] ?? mb_substr((string) $response, 0, 300);
            throw new \RuntimeException("AI API error (HTTP {$code}): {$msg}");
        }
        return is_array($data) ? $data : [];
    }
}
