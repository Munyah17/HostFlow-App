<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Services\SystemHealthService;

final class SystemHealthController extends Controller
{
    public function index(): string
    {
        return $this->view('admin.system.health', [
            'title' => 'System Health',
            'health' => SystemHealthService::collect(),
        ]);
    }
}
