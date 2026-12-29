<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

// Forward the original local preview when it lacks the SQLite driver.
if (PHP_SAPI === 'cli-server' && ($_SERVER['SERVER_PORT'] ?? 0) == 8167 && !extension_loaded('pdo_sqlite')) {
    header('Location: http://127.0.0.1:8170/', true, 302);
    exit;
}

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
