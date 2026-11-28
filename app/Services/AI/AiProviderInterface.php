<?php

declare(strict_types=1);

namespace App\Services\AI;

/**
 * An AI chat provider (Groq platform key or customer BYOK key).
 * Providers only talk to the AI API; HostFlow handles auth, rate limits, usage and storage.
 */
interface AiProviderInterface
{
    /** Unique id: 'groq', 'openai', 'deepseek', 'kimi', 'openrouter', 'anthropic'. */
    public function id(): string;

    public function label(): string;

    /** True when the platform (admin-configured) key is used; false for customer BYOK. */
    public function isPlatform(): bool;

    /** Available models: [model_id => display label]. */
    public function models(): array;

    /**
     * Send a chat. $messages: [['role'=>'user|assistant|system','content'=>...], ...]
     * Returns ['content' => string, 'tokens_in' => int, 'tokens_out' => int].
     * Throws on API errors.
     */
    public function chat(array $messages, string $model, string $apiKey): array;

    /** Verify a BYOK key works. Returns ['ok' => bool, 'message' => string]. */
    public function testConnection(string $apiKey): array;
}
