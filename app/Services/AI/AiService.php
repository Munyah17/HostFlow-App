<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Core\Crypto;
use App\Services\Settings;

/**
 * Orchestrates AI chat for customers: provider resolution (platform Groq or BYOK),
 * rate limiting, usage metering and conversation persistence.
 */
final class AiService
{
    /** BYOK provider presets (id => [label, base_url, models]). */
    public const BYOK_PRESETS = [
        'openai' => ['label' => 'OpenAI (ChatGPT)', 'base_url' => 'https://api.openai.com/v1', 'models' => ['gpt-4o' => 'GPT-4o', 'gpt-4o-mini' => 'GPT-4o mini', 'gpt-4.1' => 'GPT-4.1', 'o4-mini' => 'o4-mini']],
        'deepseek' => ['label' => 'DeepSeek', 'base_url' => 'https://api.deepseek.com/v1', 'models' => ['deepseek-chat' => 'DeepSeek Chat', 'deepseek-reasoner' => 'DeepSeek Reasoner']],
        'kimi' => ['label' => 'Kimi (Moonshot)', 'base_url' => 'https://api.moonshot.ai/v1', 'models' => ['kimi-k2-0905-preview' => 'Kimi K2', 'moonshot-v1-8k' => 'Moonshot v1 8K']],
        'openrouter' => ['label' => 'OpenRouter', 'base_url' => 'https://openrouter.ai/api/v1', 'models' => []], // any model id
        'anthropic' => ['label' => 'Anthropic (Claude)', 'base_url' => '', 'models' => []],
    ];

    /** All known provider instances (platform + BYOK presets). */
    public static function allProviders(): array
    {
        $providers = [new GroqProvider()];
        foreach (self::BYOK_PRESETS as $id => $preset) {
            if ($id === 'anthropic') {
                $providers[] = new AnthropicProvider();
            } else {
                $providers[] = new OpenAiCompatibleProvider($id, $preset['label'], $preset['base_url'], $preset['models']);
            }
        }
        return $providers;
    }

    public static function provider(string $id): ?AiProviderInterface
    {
        foreach (self::allProviders() as $p) {
            if ($p->id() === $id) {
                return $p;
            }
        }
        return null;
    }

    /** Providers available to a customer right now (platform enabled + their active BYOK keys). */
    public static function availableFor(int $customerId): array
    {
        $out = [];
        if (self::groqEnabled()) {
            $out[] = new GroqProvider();
        }
        foreach (db()->fetchAll("SELECT * FROM customer_ai_keys WHERE customer_id = ? AND status = 'active'", [$customerId]) as $key) {
            $p = self::provider((string) $key['provider']);
            if ($p) {
                $out[] = $p;
            }
        }
        return $out;
    }

    public static function groqEnabled(): bool
    {
        return Settings::bool('ai_enabled') && Settings::get('groq_api_key') !== '';
    }

    public static function platformKey(): string
    {
        return (string) Settings::get('groq_api_key', '');
    }

    /** Resolve credentials for a provider+customer. Returns ['key'=>..., 'base_url'=>...]. */
    public static function credentials(int $customerId, string $providerId): array
    {
        $provider = self::provider($providerId);
        if (!$provider) {
            throw new \RuntimeException('Unknown AI provider.');
        }
        if ($provider->isPlatform()) {
            if (!self::groqEnabled()) {
                throw new \RuntimeException('The free AI assistant is not available right now. Add your own API key below to use premium models.');
            }
            return ['key' => self::platformKey(), 'base_url' => null];
        }
        $row = db()->fetch("SELECT * FROM customer_ai_keys WHERE customer_id = ? AND provider = ? AND status = 'active'", [$customerId, $providerId]);
        if (!$row) {
            throw new \RuntimeException('Add your ' . $provider->label() . ' API key first (see "Your AI keys" below).');
        }
        return ['key' => Crypto::decrypt((string) $row['api_key']), 'base_url' => $row['base_url'] ?: null];
    }

    /** Daily message limit for platform (free) AI. BYOK is unlimited. */
    public static function dailyLimitReached(int $customerId, string $providerId): bool
    {
        $provider = self::provider($providerId);
        if (!$provider || !$provider->isPlatform()) {
            return false;
        }
        $limit = Settings::int('ai_free_daily_messages');
        if ($limit <= 0) {
            return false;
        }
        $used = (int) db()->fetchColumn(
            "SELECT COALESCE(SUM(requests),0) FROM ai_usage WHERE customer_id = ? AND provider = ? AND usage_date = CURDATE()",
            [$customerId, $providerId]
        );
        return $used >= $limit;
    }

    /**
     * Send a chat message. Returns ['content'=>..., 'conversation_id'=>..., 'tokens_in'=>..., 'tokens_out'=>...].
     */
    public static function chat(int $customerId, ?int $conversationId, string $message, string $providerId, string $model): array
    {
        $provider = self::provider($providerId);
        if (!$provider) {
            throw new \RuntimeException('Unknown AI provider.');
        }
        if (self::dailyLimitReached($customerId, $providerId)) {
            throw new \RuntimeException('Daily free AI limit reached (' . Settings::int('ai_free_daily_messages') . ' messages/day). Add your own API key for unlimited use, or try again tomorrow.');
        }
        $creds = self::credentials($customerId, $providerId);

        // Conversation + history
        if ($conversationId) {
            $conv = db()->fetch('SELECT * FROM ai_conversations WHERE id = ? AND customer_id = ?', [$conversationId, $customerId]);
            if (!$conv) {
                throw new \RuntimeException('Conversation not found.');
            }
        } else {
            $conversationId = db()->insert('ai_conversations', [
                'customer_id' => $customerId,
                'title' => mb_substr($message, 0, 80),
                'model' => $model,
                'provider' => $providerId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $history = db()->fetchAll('SELECT role, content FROM ai_messages WHERE conversation_id = ? ORDER BY id DESC LIMIT 20', [$conversationId]);
        $history = array_reverse($history);
        $messages = [['role' => 'system', 'content' => 'You are VibeCoder, a helpful coding assistant inside the HostFlow client portal. Help users build, debug and deploy their apps. Be concise and practical. Use markdown code blocks when showing code.']];
        foreach ($history as $h) {
            $messages[] = ['role' => $h['role'], 'content' => $h['content']];
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        db()->insert('ai_messages', ['conversation_id' => $conversationId, 'role' => 'user', 'content' => $message, 'created_at' => now()]);

        // Call provider (OpenAI-compatible providers accept a custom base_url)
        if ($provider instanceof OpenAiCompatibleProvider) {
            $result = $provider->chat($messages, $model, $creds['key'], $creds['base_url']);
        } else {
            $result = $provider->chat($messages, $model, $creds['key']);
        }

        db()->insert('ai_messages', [
            'conversation_id' => $conversationId,
            'role' => 'assistant',
            'content' => $result['content'],
            'tokens_in' => $result['tokens_in'],
            'tokens_out' => $result['tokens_out'],
            'created_at' => now(),
        ]);
        db()->update('ai_conversations', ['updated_at' => now(), 'model' => $model, 'provider' => $providerId], 'id = :id', ['id' => $conversationId]);
        db()->query(
            "INSERT INTO ai_usage (customer_id, provider, model, tokens_in, tokens_out, requests, usage_date, created_at)
             VALUES (?, ?, ?, ?, ?, 1, CURDATE(), NOW())
             ON DUPLICATE KEY UPDATE tokens_in = tokens_in + VALUES(tokens_in), tokens_out = tokens_out + VALUES(tokens_out), requests = requests + 1",
            [$customerId, $providerId, $model, $result['tokens_in'], $result['tokens_out']]
        );

        return ['content' => $result['content'], 'conversation_id' => $conversationId, 'tokens_in' => $result['tokens_in'], 'tokens_out' => $result['tokens_out']];
    }

    /** Save a BYOK key (encrypted). */
    public static function saveKey(int $customerId, string $providerId, string $apiKey, ?string $label = null, ?string $baseUrl = null): array
    {
        $provider = self::provider($providerId);
        if (!$provider || $provider->isPlatform()) {
            throw new \RuntimeException('Invalid provider.');
        }
        $apiKey = trim($apiKey);
        if ($apiKey === '') {
            throw new \RuntimeException('API key is required.');
        }
        // Test before saving
        if ($provider instanceof OpenAiCompatibleProvider) {
            $test = $provider->testConnection($apiKey, $baseUrl);
        } else {
            $test = $provider->testConnection($apiKey);
        }
        $status = $test['ok'] ? 'active' : 'invalid';
        $now = now();
        db()->query(
            "INSERT INTO customer_ai_keys (customer_id, provider, label, api_key, base_url, status, last_tested_at, last_error, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE label = VALUES(label), api_key = VALUES(api_key), base_url = VALUES(base_url), status = VALUES(status), last_tested_at = VALUES(last_tested_at), last_error = VALUES(last_error), updated_at = VALUES(updated_at)",
            [$customerId, $providerId, $label ?: null, Crypto::encrypt($apiKey), $baseUrl ?: null, $status, $now, $test['ok'] ? null : mb_substr($test['message'], 0, 500), $now, $now]
        );
        return $test;
    }

    public static function deleteKey(int $customerId, int $keyId): void
    {
        db()->query('DELETE FROM customer_ai_keys WHERE id = ? AND customer_id = ?', [$keyId, $customerId]);
    }
}
