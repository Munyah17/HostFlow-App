<?php

declare(strict_types=1);

namespace App\Services\AI;

/**
 * Groq platform provider — free/fast open models, key configured by the admin.
 * OpenAI-compatible API: https://api.groq.com/openai/v1
 */
final class GroqProvider implements AiProviderInterface
{
    private const BASE = 'https://api.groq.com/openai/v1';

    public function id(): string
    {
        return 'groq';
    }

    public function label(): string
    {
        return 'Groq (free open models)';
    }

    public function isPlatform(): bool
    {
        return true;
    }

    public function models(): array
    {
        return [
            'llama-3.3-70b-versatile' => 'Llama 3.3 70B (best quality)',
            'openai/gpt-oss-120b' => 'GPT-OSS 120B',
            'openai/gpt-oss-20b' => 'GPT-OSS 20B (fast)',
            'llama-3.1-8b-instant' => 'Llama 3.1 8B (fastest)',
            'qwen-qwq-32b' => 'Qwen QwQ 32B (reasoning)',
            'deepseek-r1-distill-llama-70b' => 'DeepSeek R1 70B (reasoning)',
            'gemma2-9b-it' => 'Gemma 2 9B',
        ];
    }

    public function chat(array $messages, string $model, string $apiKey): array
    {
        $data = AiHttp::postJson(self::BASE . '/chat/completions', ['Authorization: Bearer ' . $apiKey], [
            'model' => $model,
            'messages' => $messages,
            'temperature' => 0.7,
            'max_tokens' => 4096,
        ]);
        return [
            'content' => (string) ($data['choices'][0]['message']['content'] ?? ''),
            'tokens_in' => (int) ($data['usage']['prompt_tokens'] ?? 0),
            'tokens_out' => (int) ($data['usage']['completion_tokens'] ?? 0),
        ];
    }

    public function testConnection(string $apiKey): array
    {
        try {
            AiHttp::getJson(self::BASE . '/models', ['Authorization: Bearer ' . $apiKey]);
            return ['ok' => true, 'message' => 'Groq key is valid.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}
