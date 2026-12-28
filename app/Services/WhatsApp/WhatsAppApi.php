<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Services\Notifications\WhatsAppChannel;
use App\Services\Settings;

/**
 * Low-level WhatsApp Cloud API transport for the chatbot.
 * Sends text, interactive reply buttons and interactive lists, and logs every
 * message to whatsapp_messages. Reuses the same credentials as WhatsAppChannel.
 */
final class WhatsAppApi
{
    private const API_BASE = 'https://graph.facebook.com/v21.0';

    public static function enabled(): bool
    {
        return Settings::bool('whatsapp_enabled')
            && (string) Settings::get('whatsapp_phone_number_id') !== ''
            && (string) Settings::get('whatsapp_access_token') !== '';
    }

    public static function normalize(string $phone): ?string
    {
        return WhatsAppChannel::normalizePhone($phone);
    }

    /** Send a plain text message. Returns the WhatsApp message id or null on failure. */
    public static function text(string $to, string $body, string $sender = 'bot'): ?string
    {
        return self::send($to, [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'text',
            'text' => ['body' => mb_substr($body, 0, 4000), 'preview_url' => true],
        ], 'text', $body, $sender);
    }

    /**
     * Send an interactive message with up to 3 reply buttons.
     * $buttons = [['id' => 'menu', 'title' => 'Menu'], ...]
     */
    public static function buttons(string $to, string $body, array $buttons, string $sender = 'bot'): ?string
    {
        $rows = [];
        foreach (array_slice($buttons, 0, 3) as $b) {
            $rows[] = ['type' => 'reply', 'reply' => ['id' => (string) $b['id'], 'title' => mb_substr((string) $b['title'], 0, 20)]];
        }
        return self::send($to, [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'interactive',
            'interactive' => [
                'type' => 'button',
                'body' => ['text' => mb_substr($body, 0, 1024)],
                'action' => ['buttons' => $rows],
            ],
        ], 'buttons', $body, $sender);
    }

    /**
     * Send an interactive list message (up to 10 rows).
     * $rows = [['id' => 'svc_1', 'title' => 'example.com', 'description' => 'Web Hosting · active'], ...]
     */
    public static function list(string $to, string $body, string $buttonLabel, array $rows, string $sender = 'bot'): ?string
    {
        $items = [];
        foreach (array_slice($rows, 0, 10) as $r) {
            $items[] = [
                'id' => (string) $r['id'],
                'title' => mb_substr((string) $r['title'], 0, 24),
                'description' => mb_substr((string) ($r['description'] ?? ''), 0, 72),
            ];
        }
        return self::send($to, [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'interactive',
            'interactive' => [
                'type' => 'list',
                'body' => ['text' => mb_substr($body, 0, 1024)],
                'action' => [
                    'button' => mb_substr($buttonLabel, 0, 20),
                    'sections' => [['title' => 'Options', 'rows' => $items]],
                ],
            ],
        ], 'list', $body, $sender);
    }

    /** Log an inbound message (deduped by WhatsApp message id). */
    public static function logInbound(string $phone, string $waMessageId, string $type, string $body): void
    {
        if ($waMessageId !== '') {
            try {
                db()->insert('whatsapp_messages', [
                    'phone' => $phone,
                    'direction' => 'in',
                    'sender' => 'customer',
                    'wa_message_id' => $waMessageId,
                    'type' => $type,
                    'body' => mb_substr($body, 0, 4000),
                    'created_at' => now(),
                ]);
                return;
            } catch (\PDOException $e) {
                if ($e->getCode() === '23000') {
                    return; // duplicate webhook delivery
                }
                throw $e;
            }
        }
        db()->insert('whatsapp_messages', [
            'phone' => $phone,
            'direction' => 'in',
            'sender' => 'customer',
            'type' => $type,
            'body' => mb_substr($body, 0, 4000),
            'created_at' => now(),
        ]);
    }

    /** Log an outbound message. */
    public static function logOutbound(string $phone, string $type, string $body, string $sender = 'bot'): void
    {
        db()->insert('whatsapp_messages', [
            'phone' => $phone,
            'direction' => 'out',
            'sender' => $sender,
            'type' => $type,
            'body' => mb_substr($body, 0, 4000),
            'created_at' => now(),
        ]);
    }

    private static function send(string $to, array $payload, string $type, string $logBody, string $sender): ?string
    {
        if (!self::enabled()) {
            return null;
        }
        $phoneNumberId = (string) Settings::get('whatsapp_phone_number_id');
        $token = (string) Settings::get('whatsapp_access_token');
        $url = self::API_BASE . '/' . rawurlencode($phoneNumberId) . '/messages';

        $startedAt = microtime(true);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = $response === false ? curl_error($ch) : null;
        curl_close($ch);
        \App\Services\SystemEventLogger::api('whatsapp', 'POST', $url, $code, $error, $startedAt);

        $waId = null;
        if (is_string($response)) {
            $json = json_decode($response, true);
            $waId = $json['messages'][0]['id'] ?? null;
        }
        if ($code >= 300 || $response === false) {
            // Log the failure so staff can see it in the conversation view.
            self::logOutbound($to, $type . '_failed', 'SEND FAILED (HTTP ' . $code . '): ' . mb_substr((string) $response, 0, 500), $sender);
            return null;
        }
        self::logOutbound($to, $type, $logBody, $sender);
        return is_string($waId) ? $waId : null;
    }
}
