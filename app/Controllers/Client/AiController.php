<?php

declare(strict_types=1);

namespace App\Controllers\Client;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Request;
use App\Services\AI\AiService;

final class AiController extends Controller
{
    public function index(): string
    {
        $cid = (int) Auth::customerId();
        $conversationId = (int) Request::query('c', 0);
        $conversation = null;
        $messages = [];
        if ($conversationId) {
            $conversation = db()->fetch('SELECT * FROM ai_conversations WHERE id = ? AND customer_id = ?', [$conversationId, $cid]);
            if ($conversation) {
                $messages = db()->fetchAll('SELECT * FROM ai_messages WHERE conversation_id = ? ORDER BY id', [$conversationId]);
            } else {
                $conversationId = 0;
            }
        }
        $providers = AiService::availableFor($cid);
        $providerData = [];
        foreach ($providers as $p) {
            $providerData[] = ['id' => $p->id(), 'label' => $p->label(), 'platform' => $p->isPlatform(), 'models' => $p->models()];
        }
        return $this->view('client.ai.index', [
            'title' => 'VibeCoder',
            'conversations' => db()->fetchAll('SELECT * FROM ai_conversations WHERE customer_id = ? ORDER BY updated_at DESC LIMIT 30', [$cid]),
            'conversation' => $conversation,
            'messages' => $messages,
            'providers' => $providerData,
            'keys' => db()->fetchAll('SELECT id, provider, label, status, last_tested_at, last_error, created_at FROM customer_ai_keys WHERE customer_id = ? ORDER BY created_at DESC', [$cid]),
            'presets' => AiService::BYOK_PRESETS,
            'usageToday' => db()->fetchAll(
                "SELECT provider, model, requests, tokens_in, tokens_out FROM ai_usage WHERE customer_id = ? AND usage_date = CURDATE() ORDER BY requests DESC",
                [$cid]
            ),
        ]);
    }

    /** Chat endpoint (JSON). */
    public function chat(): never
    {
        header('Content-Type: application/json');
        $cid = (int) Auth::customerId();
        $message = trim((string) Request::input('message', ''));
        $providerId = (string) Request::input('provider', 'groq');
        $model = (string) Request::input('model', '');
        $conversationId = (int) Request::input('conversation_id', 0) ?: null;
        if ($message === '' || mb_strlen($message) > 8000) {
            echo json_encode(['ok' => false, 'error' => 'Message is required (max 8000 chars).']);
            exit;
        }
        $provider = AiService::provider($providerId);
        if (!$provider) {
            echo json_encode(['ok' => false, 'error' => 'Unknown provider.']);
            exit;
        }
        if ($model === '') {
            $models = $provider->models();
            $model = (string) array_key_first($models);
        }
        try {
            $result = AiService::chat($cid, $conversationId, $message, $providerId, $model);
            echo json_encode(['ok' => true] + $result);
        } catch (\Throwable $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function saveKey(): never
    {
        $cid = (int) Auth::customerId();
        try {
            $test = AiService::saveKey(
                $cid,
                (string) Request::input('provider', ''),
                (string) Request::input('api_key', ''),
                Request::input('label') !== null ? (string) Request::input('label') : null,
                Request::input('base_url') !== null ? (string) Request::input('base_url') : null,
            );
            audit('ai.key_saved', 'customer', $cid, ['provider' => Request::input('provider')]);
            flash($test['ok'] ? 'success' : 'error', $test['ok'] ? 'API key saved and verified.' : 'Key saved but verification failed: ' . $test['message']);
        } catch (\Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect('/client/ai');
    }

    public function deleteKey(int $id): never
    {
        AiService::deleteKey((int) Auth::customerId(), $id);
        audit('ai.key_deleted', 'customer', (int) Auth::customerId(), ['key_id' => $id]);
        flash('success', 'API key removed.');
        redirect('/client/ai');
    }

    public function deleteConversation(int $id): never
    {
        db()->query('DELETE FROM ai_conversations WHERE id = ? AND customer_id = ?', [$id, (int) Auth::customerId()]);
        flash('success', 'Conversation deleted.');
        redirect('/client/ai');
    }
}
