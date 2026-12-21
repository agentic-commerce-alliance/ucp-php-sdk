<?php

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request;
use Ucp\Example\Bootstrap\Kernel;

require \dirname(__DIR__, 3) . '/vendor/autoload.php';

$env = Kernel::env('APP_ENV', 'prod');
$debug = Kernel::env('APP_DEBUG', '0') === '1';

$kernel = new Kernel($env, $debug);
$request = Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
