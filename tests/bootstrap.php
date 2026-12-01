<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

$_SESSION = [];

if (!function_exists('hostflow_installed')) {
    function hostflow_installed(): bool
    {
        return false;
    }
}
