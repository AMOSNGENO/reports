<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

// The deployment keeps the web root outside the private app directory. cPanel calls it
// public_html; the deployment package names it public-html. Use whichever exists, or the
// app's own public/ folder (local development).
foreach ([dirname(__DIR__, 2).'/public_html/reports', dirname(__DIR__, 2).'/public-html/reports'] as $webRoot) {
    if (is_file($webRoot.'/index.php')) {
        $app->usePublicPath($webRoot);
        break;
    }
}

return $app;
