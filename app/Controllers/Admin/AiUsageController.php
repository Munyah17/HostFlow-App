<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;

final class AiUsageController extends Controller
{
    public function index(): string
    {
        $stats = db()->fetch(
            "SELECT COUNT(DISTINCT customer_id) AS customers,
                    COALESCE(SUM(requests),0) AS requests,
                    COALESCE(SUM(tokens_in),0) AS tokens_in,
                    COALESCE(SUM(tokens_out),0) AS tokens_out,
                    COUNT(DISTINCT provider) AS providers
             FROM ai_usage WHERE usage_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)"
        );
        $today = db()->fetch(
            "SELECT COALESCE(SUM(requests),0) AS requests, COALESCE(SUM(tokens_in + tokens_out),0) AS tokens
             FROM ai_usage WHERE usage_date = CURDATE()"
        );
        $byCustomer = db()->fetchAll(
            "SELECT c.id, c.full_name, c.business_name, c.email,
                    COALESCE(SUM(u.requests),0) AS requests,
                    COALESCE(SUM(u.tokens_in + u.tokens_out),0) AS tokens,
                    COUNT(DISTINCT u.provider) AS providers
             FROM customers c
             LEFT JOIN ai_usage u ON u.customer_id = c.id AND u.usage_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
             GROUP BY c.id
             HAVING requests > 0
             ORDER BY requests DESC
             LIMIT 50"
        );
        $byModel = db()->fetchAll(
            "SELECT provider, model, COALESCE(SUM(requests),0) AS requests, COALESCE(SUM(tokens_in + tokens_out),0) AS tokens
             FROM ai_usage WHERE usage_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
             GROUP BY provider, model ORDER BY requests DESC LIMIT 20"
        );
        $keys = db()->fetchAll(
            "SELECT k.provider, k.status, COUNT(*) AS n FROM customer_ai_keys k GROUP BY k.provider, k.status"
        );
        return $this->view('admin.ai.index', [
            'title' => 'AI usage',
            'stats' => $stats,
            'today' => $today,
            'byCustomer' => $byCustomer,
            'byModel' => $byModel,
            'keys' => $keys,
        ]);
    }
}
