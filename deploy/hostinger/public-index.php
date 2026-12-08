<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$appDirectory = dirname(__DIR__).'/app';

if (is_file($maintenance = $appDirectory.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $appDirectory.'/vendor/autoload.php';

/** @var Application $app */
$app = require $appDirectory.'/bootstrap/app.php';
$app->handleRequest(Request::capture());
