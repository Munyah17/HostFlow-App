<?php

declare(strict_types=1);

// Bootstrap endpoint used while an older deployed copy is being upgraded.
// It intentionally runs the new DeploymentService directly so opcode-cached
// copies of the router/controller cannot block a release bootstrap.
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/bootstrap.php';

App\Services\DeploymentService::handleHook();
