<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use Ucp\Sdk\Symfony\DependencyInjection\RegisterCapabilityModulesPass;

final class UcpSdkBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new RegisterCapabilityModulesPass());
    }
}
