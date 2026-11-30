<?php

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request;
use Ucp\Example\Merchant\Env;
use Ucp\Example\Merchant\Kernel;

require \dirname(__DIR__, 3) . '/vendor/autoload.php';

$env = Env::string('APP_ENV', 'prod');
$debug = Env::bool('APP_DEBUG', false);

$kernel = new Kernel($env, $debug);
$request = Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
