<?php

declare(strict_types=1);

namespace App\Controllers\Webhook;

use App\Controllers\Controller;
use App\Core\Logger;
use App\Core\Request;
use App\Services\Settings;
use App\Services\WhatsApp\WhatsAppBot;

/**
 * Meta WhatsApp Cloud API webhook.
 *
 * GET  /webhooks/whatsapp — webhook verification (hub.challenge).
 * POST /webhooks/whatsapp — inbound messages (and status receipts).
 *
 * Configure in Meta for Developers → WhatsApp → Configuration:
 *   Callback URL: https://your-domain/webhooks/whatsapp
 *   Verify token: the value of Settings → Notifications → WhatsApp verify token.
 */
final class WhatsAppController extends Controller
{
    public function verify(): never
    {
        $mode = (string) Request::query('hub_mode', '');
        $token = (string) Request::query('hub_verify_token', '');
        $challenge = (string) Request::query('hub_challenge', '');
        $expected = (string) Settings::get('whatsapp_verify_token', '');
        if ($mode === 'subscribe' && $expected !== '' && hash_equals($expected, $token)) {
            header('Content-Type: text/plain');
            echo $challenge;
            exit;
        }
        http_response_code(403);
        echo 'Forbidden';
        exit;
    }

    public function receive(): never
    {
        if (!Settings::bool('whatsapp_bot_enabled')) {
            http_response_code(200);
            echo 'OK';
            exit;
        }
        $raw = (string) file_get_contents('php://input');
        if (!$this->signatureValid($raw)) {
            http_response_code(401);
            echo 'Invalid signature';
            exit;
        }
        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            http_response_code(200);
            echo 'OK';
            exit;
        }
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                // Status receipts (sent/delivered/read) — nothing to do.
                foreach ($value['messages'] ?? [] as $message) {
                    $this->handleMessage($message);
                }
            }
        }
        http_response_code(200);
        echo 'OK';
        exit;
    }

    private function handleMessage(array $message): void
    {
        $from = (string) ($message['from'] ?? '');
        $waId = (string) ($message['id'] ?? '');
        if ($from === '') {
            return;
        }
        [$text, $type] = $this->extractText($message);
        if ($text === '' && $type !== 'text') {
            // Non-text message (image, audio, ...): ask for text.
            $text = '[non-text message]';
        }
        try {
            WhatsAppBot::handle($from, $text, $waId, $type);
        } catch (\Throwable $e) {
            Logger::error('WhatsApp bot error: ' . $e->getMessage(), ['from' => $from, 'type' => $type], 'whatsapp');
        }
    }

    /** @return array{0: string, 1: string} [text, type] */
    private function extractText(array $message): array
    {
        $type = (string) ($message['type'] ?? 'text');
        return match ($type) {
            'text' => [(string) ($message['text']['body'] ?? ''), 'text'],
            'interactive' => $this->extractInteractive($message),
            'button' => [(string) ($message['button']['text'] ?? $message['button']['payload'] ?? ''), 'button'],
            default => ['', $type],
        };
    }

    /** @return array{0: string, 1: string} */
    private function extractInteractive(array $message): array
    {
        $interactive = $message['interactive'] ?? [];
        $kind = (string) ($interactive['type'] ?? '');
        if ($kind === 'button_reply') {
            $reply = $interactive['button_reply'] ?? [];
            return [(string) ($reply['id'] ?? ''), 'button'];
        }
        if ($kind === 'list_reply') {
            $reply = $interactive['list_reply'] ?? [];
            return [(string) ($reply['id'] ?? ''), 'list'];
        }
        return ['', 'interactive'];
    }

    /** Verify X-Hub-Signature-256 when an app secret is configured. */
    private function signatureValid(string $raw): bool
    {
        $secret = (string) Settings::get('whatsapp_app_secret', '');
        if ($secret === '') {
            return true; // not configured — rely on the verify token + obscurity
        }
        $header = (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
        if (!str_starts_with($header, 'sha256=')) {
            return false;
        }
        $expected = 'sha256=' . hash_hmac('sha256', $raw, $secret);
        return hash_equals($expected, $header);
    }
}
