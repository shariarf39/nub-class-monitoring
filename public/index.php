<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// When Apache serves the project folder through the root .htaccess
// (http://localhost/My_Project/Class_Monitoring/...), make Laravel treat the
// project folder — not /public — as the base URL.
$script = $_SERVER['SCRIPT_NAME'] ?? '';
if (str_ends_with($script, '/public/index.php')) {
    $publicDir = substr($script, 0, -strlen('/index.php'));
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    if (! str_starts_with($uri, $publicDir.'/') && $uri !== $publicDir) {
        $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = substr($publicDir, 0, -strlen('/public')).'/index.php';
    }
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
