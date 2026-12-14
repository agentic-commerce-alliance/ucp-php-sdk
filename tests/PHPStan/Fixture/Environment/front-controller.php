<?php

declare(strict_types=1);

$env = (string) ($_SERVER['APP_ENV'] ?? 'dev');
$debug = (bool) ($_SERVER['APP_DEBUG'] ?? false);
