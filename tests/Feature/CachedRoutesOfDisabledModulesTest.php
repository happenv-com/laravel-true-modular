<?php

declare(strict_types=1);

use Happenv\LaravelTrueModular\KernelServiceProvider;
use Happenv\LaravelTrueModular\ModuleSystem\ModuleActivation;
use Illuminate\Support\Facades\Route;
use Myapp\Kernel\KernelController;
use Myapp\Kernel\RoutedKernelModuleProvider;

/**
 * Serve the routes from a route cache written while every module was enabled, in an
 * application booted with the given list of disabled modules.
 */
function serveCachedRoutesWithDisabled(string $disabled): void
{
    app()->register(RoutedKernelModuleProvider::class);
    Route::get('/kernel-panel', KernelController::class);
    Route::get('/application', static fn (): string => 'application');

    $routes = Route::getRoutes();

    foreach ($routes->getRoutes() as $route) {
        $route->prepareForSerialization();
    }

    $compiled = $routes->compile();

    $_ENV[ModuleActivation::ENV_KEY] = $disabled;
    app()->forgetInstance(ModuleActivation::class);
    app()->instance('routes.cached', true);

    (new KernelServiceProvider(app()))->boot();
    Route::setCompiledRoutes($compiled);
}

afterEach(function (): void {
    unset($_ENV[ModuleActivation::ENV_KEY], $_SERVER[ModuleActivation::ENV_KEY]);
});

it('does not serve the cached routes of a disabled module', function (string $uri): void {
    serveCachedRoutesWithDisabled('myapp/kernel');

    $this->get($uri)->assertNotFound();
    $this->get('/application')->assertOk();
})->with([
    'a controller from the route file' => '/kernel/controller',
    'a closure from the route file' => '/kernel/closure',
    'a controller registered outside the route file' => '/kernel-panel',
]);

it('serves the cached routes of modules that are not disabled', function (string $disabled): void {
    serveCachedRoutesWithDisabled($disabled);

    $this->get('/kernel/controller')->assertOk();
    $this->get('/kernel/closure')->assertOk();
    $this->get('/application')->assertOk();
})->with(['nothing disabled' => '', 'another module disabled' => 'myapp/amazon']);
