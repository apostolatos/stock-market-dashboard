<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->import('../config/packages/framework.yaml');
        $container->import('../config/packages/doctrine.yaml');
        $container->import('../config/packages/doctrine_migrations.yaml');
        $container->import('../config/packages/twig.yaml');
        $container->import('../config/services.yaml');
        if ($this->environment === 'test') {
            $container->extension('framework', ['test' => true, 'cache' => ['app' => 'cache.adapter.array']]);
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('../src/Controller/', 'attribute');
    }
}
