<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$appLink = dirname(__DIR__).'/app';
clearstatcache(true, $appLink);
$appDirectory = realpath($appLink);

if ($appDirectory === false) {
    http_response_code(503);

    return;
}

if (is_file($maintenance = $appDirectory.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $appDirectory.'/vendor/autoload.php';

/** @var Application $app */
$app = require $appDirectory.'/bootstrap/app.php';
$app->handleRequest(Request::capture());
