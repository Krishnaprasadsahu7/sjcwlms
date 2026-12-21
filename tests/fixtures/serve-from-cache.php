<?php

/*
 * Test helper for OptimizeCacheTest only: boots the app the way public/index.php does (cache
 * paths come from the APP_*_CACHE environment variables), handles one GET request for the path
 * in argv[1] through the HTTP kernel and prints the response status code.
 */

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';

$kernel = $app->make(Kernel::class);
$request = Request::create($argv[1] ?? '/', 'GET');
$response = $kernel->handle($request);

echo $response->getStatusCode();

$kernel->terminate($request, $response);
