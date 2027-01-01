<?php

declare(strict_types=1);

use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Ucp\Sdk\Symfony\Routing\DynamicVersionRouteLoader;

return static function (RoutingConfigurator $routes): void {
    $routes->import('.', DynamicVersionRouteLoader::ROUTE_TYPE);
};
