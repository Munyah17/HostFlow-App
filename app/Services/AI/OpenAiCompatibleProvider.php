<?php

declare(strict_types=1);

namespace App\Services\AI;

/**
 * Generic OpenAI-compatible chat provider for BYOK keys.
 * Works with OpenAI, DeepSeek, Kimi (Moonshot), OpenRouter, Groq BYOK, etc.
 * The customer supplies base_url + api_key + model.
 */
final class OpenAiCompatibleProvider implements AiProviderInterface
{
    public function __construct(
        private string $providerId,
        private string $providerLabel,
        private string $defaultBaseUrl,
        private array $defaultModels = [],
    ) {
    }

    public function id(): string
    {
        return $this->providerId;
    }

    public function label(): string
    {
        return $this->providerLabel;
    }

    public function isPlatform(): bool
    {
        return false;
    }

    public function models(): array
    {
        return $this->defaultModels;
    }

    public function baseUrl(?string $custom = null): string
    {
        return rtrim($custom ?: $this->defaultBaseUrl, '/');
    }

    public function chat(array $messages, string $model, string $apiKey, ?string $baseUrl = null): array
    {
        $data = AiHttp::postJson($this->baseUrl($baseUrl) . '/chat/completions', ['Authorization: Bearer ' . $apiKey], [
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

    public function testConnection(string $apiKey, ?string $baseUrl = null): array
    {
        try {
            AiHttp::getJson($this->baseUrl($baseUrl) . '/models', ['Authorization: Bearer ' . $apiKey]);
            return ['ok' => true, 'message' => $this->providerLabel . ' key is valid.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}
