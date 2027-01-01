<?php

declare(strict_types=1);

namespace Myapp\Kernel;

use Happenv\LaravelTrueModular\ModuleProvider\Module;
use Happenv\LaravelTrueModular\ModuleProvider\ModuleProvider;

/**
 * Fixture provider for the `myapp/kernel` module that declares a route file.
 */
final class RoutedKernelModuleProvider extends ModuleProvider
{
    public function configureModule(Module $module): void
    {
        $module->name('kernel')->hasRoutes('web');
    }
}
