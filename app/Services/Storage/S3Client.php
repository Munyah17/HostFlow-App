<?php

declare(strict_types=1);

namespace App\Services\Storage;

use App\Services\Settings;

/**
 * Minimal S3-compatible object storage client (AWS Signature V4).
 * Supports any S3-compatible endpoint: AWS S3, Backblaze B2, Cloudflare R2,
 * Wasabi, MinIO, etc. Only implements what backups need: PUT + DELETE + HEAD.
 * No SDK dependency.
 */
final class S3Client
{
    private string $endpoint;
    private string $bucket;
    private string $region;
    private string $keyId;
    private string $secret;
    private string $prefix;

    public function __construct()
    {
        $this->endpoint = rtrim((string) Settings::get('backup_s3_endpoint', ''), '/');
        $this->bucket = (string) Settings::get('backup_s3_bucket', '');
        $this->region = (string) Settings::get('backup_s3_region', 'us-east-1');
        $this->keyId = (string) Settings::get('backup_s3_key', '');
        $this->secret = (string) Settings::get('backup_s3_secret', '');
        $this->prefix = trim((string) Settings::get('backup_s3_prefix', 'hostflow-backups'), '/');
        if ($this->endpoint === '' || $this->bucket === '' || $this->keyId === '' || $this->secret === '') {
            throw new \RuntimeException('S3 backup storage is not configured.');
        }
    }

    public static function isConfigured(): bool
    {
        return Settings::bool('backup_remote_enabled')
            && (string) Settings::get('backup_s3_endpoint', '') !== ''
            && (string) Settings::get('backup_s3_bucket', '') !== ''
            && (string) Settings::get('backup_s3_key', '') !== ''
            && (string) Settings::get('backup_s3_secret', '') !== '';
    }

    /** Upload a local file. Returns the object key. */
    public function putFile(string $localPath, string $objectKey): string
    {
        $key = $this->prefix . '/' . ltrim($objectKey, '/');
        $body = file_get_contents($localPath);
        if ($body === false) {
            throw new \RuntimeException('Cannot read backup file for upload.');
        }
        $this->request('PUT', $key, $body, 'application/octet-stream');
        return $key;
    }

    public function delete(string $objectKey): void
    {
        $this->request('DELETE', $this->prefix . '/' . ltrim($objectKey, '/'), '');
    }

    /**
     * Signed request. Path-style URL: {endpoint}/{bucket}/{key}.
     * Works with AWS, R2, B2, Wasabi, MinIO (set endpoint accordingly).
     */
    private function request(string $method, string $key, string $body, string $contentType = ''): void
    {
        $host = parse_url($this->endpoint, PHP_URL_HOST);
        $port = parse_url($this->endpoint, PHP_URL_PORT);
        $hostHeader = $host . ($port ? ":{$port}" : '');
        $path = '/' . $this->bucket . '/' . implode('/', array_map('rawurlencode', explode('/', $key)));
        // S3 canonical URI keeps slashes; each segment encoded.
        $canonicalUri = '/' . $this->bucket . '/' . $key;
        $url = $this->endpoint . $canonicalUri;

        $now = gmdate('Ymd\THis\Z');
        $dateStamp = substr($now, 0, 8);
        $payloadHash = hash('sha256', $body);
        $headers = [
            'host' => $hostHeader,
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date' => $now,
        ];
        if ($contentType !== '') {
            $headers['content-type'] = $contentType;
        }
        ksort($headers);
        $canonicalHeaders = '';
        $signedHeaders = [];
        foreach ($headers as $k => $v) {
            $canonicalHeaders .= $k . ':' . trim($v) . "\n";
            $signedHeaders[] = $k;
        }
        $signedHeadersStr = implode(';', $signedHeaders);
        $canonicalRequest = $method . "\n{$canonicalUri}\n\n{$canonicalHeaders}\n{$signedHeadersStr}\n{$payloadHash}";
        $scope = "{$dateStamp}/{$this->region}/s3/aws4_request";
        $stringToSign = "AWS4-HMAC-SHA256\n{$now}\n{$scope}\n" . hash('sha256', $canonicalRequest);
        $kDate = hash_hmac('sha256', $dateStamp, 'AWS4' . $this->secret, true);
        $kRegion = hash_hmac('sha256', $this->region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);
        $authorization = "AWS4-HMAC-SHA256 Credential={$this->keyId}/{$scope}, SignedHeaders={$signedHeadersStr}, Signature={$signature}";

        $startedAt = microtime(true);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: ' . $authorization,
                'x-amz-date: ' . $now,
                'x-amz-content-sha256: ' . $payloadHash,
                $contentType !== '' ? 'Content-Type: ' . $contentType : 'Content-Type:',
                'Host: ' . $hostHeader,
            ],
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        $response = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        \App\Services\SystemEventLogger::api('s3', $method, $url, $code, $response === false ? $error : null, $startedAt);
        if ($code >= 300 || $response === false) {
            throw new \RuntimeException("S3 {$method} failed (HTTP {$code}): " . mb_substr((string) $response . ' ' . $error, 0, 500));
        }
    }
}
