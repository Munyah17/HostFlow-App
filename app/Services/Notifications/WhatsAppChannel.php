<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Services\Settings;

/**
 * WhatsApp delivery via the Meta WhatsApp Cloud API.
 *
 * Setup (Meta for Developers → WhatsApp → API Setup):
 *   1. Create a Meta app, add the WhatsApp product.
 *   2. Copy the Phone Number ID and a permanent access token (System User token).
 *   3. Settings → Notifications: enable WhatsApp, paste both, set the business number.
 *
 * Note: Meta only allows free-form text within a 24-hour customer-service window.
 * Business-initiated messages (invoices, reminders) must use pre-approved message
 * templates. This channel sends free-form text; if Meta rejects with error 131047
 * (outside window / template required), the notification is marked failed and can
 * be retried after adding template support.
 */
final class WhatsAppChannel implements NotificationChannelInterface
{
    private const API_BASE = 'https://graph.facebook.com/v21.0';

    public function id(): string
    {
        return 'whatsapp';
    }

    public function label(): string
    {
        return 'WhatsApp (Meta Cloud API)';
    }

    public function isEnabled(): bool
    {
        return Settings::bool('whatsapp_enabled')
            && (string) Settings::get('whatsapp_phone_number_id') !== ''
            && (string) Settings::get('whatsapp_access_token') !== '';
    }

    public function recipientFor(array $customer): ?string
    {
        return self::normalizePhone((string) ($customer['phone'] ?? ''));
    }

    /** Normalize to digits-only international format (no +). Zimbabwe defaults to +263. */
    public static function normalizePhone(string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return null;
        }
        // Local Zimbabwe format: 07XXXXXXXX -> 2637XXXXXXXX
        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            $digits = '263' . substr($digits, 1);
        }
        // 263XXXXXXXXX already international
        if (strlen($digits) < 10 || strlen($digits) > 15) {
            return null;
        }
        return $digits;
    }

    public function send(array $notification): void
    {
        if (!$this->isEnabled()) {
            throw new \RuntimeException('WhatsApp delivery is not configured (Settings → Notifications).');
        }
        $to = self::normalizePhone((string) $notification['recipient']);
        if (!$to) {
            throw new \RuntimeException('Invalid WhatsApp recipient number.');
        }
        $text = trim((string) ($notification['text'] ?? ''));
        if ($text === '') {
            $text = trim((string) ($notification['subject'] ?? ''));
        }
        if ($text === '') {
            throw new \RuntimeException('Nothing to send.');
        }
        // WhatsApp text messages are limited to 4096 chars.
        $text = mb_substr($text, 0, 4000);

        $phoneNumberId = (string) Settings::get('whatsapp_phone_number_id');
        $token = (string) Settings::get('whatsapp_access_token');
        $url = self::API_BASE . '/' . rawurlencode($phoneNumberId) . '/messages';

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'text',
            'text' => ['body' => $text, 'preview_url' => false],
        ];

        $startedAt = microtime(true);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        \App\Services\SystemEventLogger::api('whatsapp', 'POST', $url, $code, $response === false ? $error : null, $startedAt);

        if ($response === false || $code >= 300) {
            $detail = is_string($response) ? mb_substr($response, 0, 500) : $error;
            throw new \RuntimeException("WhatsApp API error (HTTP {$code}): {$detail}");
        }
    }
}
