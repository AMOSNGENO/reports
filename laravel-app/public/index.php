<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// On cPanel this entry point lives in public_html/reports and Laravel stays private in
// ~/tricom-reports. Elsewhere (local development) the app is this file's parent folder.
$privateApp = is_file(dirname(__DIR__, 2).'/tricom-reports/vendor/autoload.php')
    ? dirname(__DIR__, 2).'/tricom-reports'
    : dirname(__DIR__);

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = $privateApp.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require $privateApp.'/vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once $privateApp.'/bootstrap/app.php';

$app->handleRequest(Request::capture());
