<?php

declare(strict_types=1);

namespace App\Services\AI;

/**
 * Anthropic (Claude) provider — BYOK. Uses the Messages API.
 * https://api.anthropic.com/v1/messages
 */
final class AnthropicProvider implements AiProviderInterface
{
    private const BASE = 'https://api.anthropic.com/v1';

    public function id(): string
    {
        return 'anthropic';
    }

    public function label(): string
    {
        return 'Anthropic (Claude)';
    }

    public function isPlatform(): bool
    {
        return false;
    }

    public function models(): array
    {
        return [
            'claude-sonnet-4-5' => 'Claude Sonnet 4.5 (balanced)',
            'claude-opus-4-1' => 'Claude Opus 4.1 (most capable)',
            'claude-haiku-4-5' => 'Claude Haiku 4.5 (fast)',
        ];
    }

    public function chat(array $messages, string $model, string $apiKey): array
    {
        // Anthropic: system prompt separate; messages must be user/assistant only.
        $system = '';
        $msgs = [];
        foreach ($messages as $m) {
            if ($m['role'] === 'system') {
                $system .= ($system ? "\n\n" : '') . $m['content'];
                continue;
            }
            $msgs[] = ['role' => $m['role'] === 'assistant' ? 'assistant' : 'user', 'content' => $m['content']];
        }
        $payload = [
            'model' => $model,
            'max_tokens' => 4096,
            'messages' => $msgs,
        ];
        if ($system !== '') {
            $payload['system'] = $system;
        }
        $data = AiHttp::postJson(self::BASE . '/messages', [
            'x-api-key: ' . $apiKey,
            'anthropic-version: 2023-06-01',
        ], $payload);
        $text = '';
        foreach ($data['content'] ?? [] as $block) {
            if (($block['type'] ?? '') === 'text') {
                $text .= $block['text'] ?? '';
            }
        }
        return [
            'content' => $text,
            'tokens_in' => (int) ($data['usage']['input_tokens'] ?? 0),
            'tokens_out' => (int) ($data['usage']['output_tokens'] ?? 0),
        ];
    }

    public function testConnection(string $apiKey): array
    {
        try {
            AiHttp::getJson(self::BASE . '/models', [
                'x-api-key: ' . $apiKey,
                'anthropic-version: 2023-06-01',
            ]);
            return ['ok' => true, 'message' => 'Anthropic key is valid.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}
