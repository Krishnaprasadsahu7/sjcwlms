<?php

/*
 * Layout B: the web root is fixed to public_html and the app lives outside it.
 *
 * 1. Upload the app next to public_html (for example /home/<user>/college-lms).
 * 2. Copy everything in the app's public/ folder (index.php, .htaccess, build/, fonts/, favicon.ico,
 *    robots.txt) into public_html.
 * 3. Replace public_html/index.php with this file and, if the app folder has another name or place,
 *    edit the one $appBase line below.
 */

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// The app folder (the one that holds artisan, vendor/ and storage/). Edit this line only.
$appBase = dirname(__DIR__).'/college-lms';

if (! is_file($appBase.'/vendor/autoload.php')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "The app folder was not found. Edit the \$appBase line in public_html/index.php so it points at the folder that holds artisan and vendor/.\n";
    exit(1);
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = $appBase.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require $appBase.'/vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once $appBase.'/bootstrap/app.php';

// public_html is the public folder, so Vite finds build/manifest.json here.
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
