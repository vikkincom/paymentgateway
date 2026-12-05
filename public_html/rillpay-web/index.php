<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));
$project = dirname(__DIR__, 2).'/rillpay';
require $project.'/vendor/autoload.php';
$app = require $project.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);
$app->handleRequest(Request::capture());
