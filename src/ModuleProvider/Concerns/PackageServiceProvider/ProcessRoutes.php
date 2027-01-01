<?php

declare(strict_types=1);

namespace Happenv\LaravelTrueModular\ModuleProvider\Concerns\PackageServiceProvider;

use Happenv\LaravelTrueModular\ModuleProvider\ModuleProvider;
use Happenv\LaravelTrueModular\ModuleSystem\DisabledModuleRoutes;
use Illuminate\Support\Facades\Route;
use RuntimeException;

/**
 * @mixin ModuleProvider
 */
trait ProcessRoutes
{
    /**
     * @throws RuntimeException
     */
    protected function processRoutes(): static
    {
        if (blank($this->module->routeFileNames)) {
            return $this;
        }

        // The group marks each route with its provider, so that a route cache still tells which
        // module a route came from. See {@see DisabledModuleRoutes}.
        Route::group([DisabledModuleRoutes::PROVIDER => static::class], function (): void {
            foreach ($this->module->routeFileNames as $routeFileName) {
                $this->loadRoutesFrom($this->module->vendorPath('routes/'.$routeFileName.'.php'));
            }
        });

        return $this;
    }
}
