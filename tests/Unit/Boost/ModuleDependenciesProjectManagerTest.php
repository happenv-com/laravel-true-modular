<?php

declare(strict_types=1);

use Happenv\LaravelTrueModular\Boost\ModuleDependenciesProjectManager;
use Happenv\LaravelTrueModular\ModuleSystem\ModuleRegistry;
use Laravel\Roster\Package;
use Laravel\Roster\ProjectManager;
use Laravel\Roster\ProjectScan;

covers(ModuleDependenciesProjectManager::class);

/**
 * The fixture project requires one module (`acme/billing`) and one package of its own
 * (`vendor/root-direct`). The module requires `vendor/module-runtime`, `vendor/module-dev` for its
 * tests, and `vendor/mixed` for its tests while a second module needs it at runtime.
 * `vendor/deep` is only a dependency of a dependency.
 */
function moduleDependenciesManager(): ModuleDependenciesProjectManager
{
    $registry = new ModuleRegistry('/unused', modules: [
        'acme/billing' => [
            'name' => 'acme/billing',
            'path' => '/unused/billing',
            'composer' => [
                'require' => ['php' => '^8.3', 'ext-json' => '*', 'vendor/module-runtime' => '^2.0'],
                'require-dev' => ['vendor/module-dev' => '^3.0', 'vendor/mixed' => '^1.0'],
            ],
        ],
        'acme/shipping' => [
            'name' => 'acme/shipping',
            'path' => '/unused/shipping',
            'composer' => [
                'require' => ['vendor/mixed' => '^1.1', 'vendor/root-direct' => '^1.2'],
            ],
        ],
    ]);

    // Parenthesised: member access on `new class` without them needs PHP 8.4, the package supports 8.3.
    return (new class($registry) extends ModuleDependenciesProjectManager
    {
        public function useScan(ProjectScan $scan): static
        {
            $this->cached = $scan;

            return $this;
        }
    })->useScan(ProjectScan::scan(dirname(__DIR__, 2).'/fixtures/roster'));
}

function rosterPackage(ProjectManager $manager, string $name): Package
{
    $package = $manager->php()->package($name);

    expect($package)->toBeInstanceOf(Package::class);

    return $package;
}

it('counts the packages the modules require as direct dependencies', function (): void {
    $manager = moduleDependenciesManager();

    $runtime = rosterPackage($manager, 'vendor/module-runtime');
    $dev = rosterPackage($manager, 'vendor/module-dev');

    expect($runtime->isDirect())->toBeTrue()
        ->and($runtime->isDev())->toBeFalse()
        ->and($runtime->constraint())->toBe('^2.0')
        ->and($runtime->version())->toBe('2.3.1')
        ->and($dev->isDirect())->toBeTrue()
        ->and($dev->isDev())->toBeTrue()
        ->and($manager->php()->usesDirect('vendor/module-runtime'))->toBeTrue();
});

it('treats a package as runtime once any module requires it outside require-dev', function (): void {
    expect(rosterPackage(moduleDependenciesManager(), 'vendor/mixed')->isDev())->toBeFalse();
});

it('promotes nothing further down the tree', function (): void {
    expect(rosterPackage(moduleDependenciesManager(), 'vendor/deep')->isDirect())->toBeFalse();
});

it('leaves a package the root requires as Roster read it', function (): void {
    $package = rosterPackage(moduleDependenciesManager(), 'vendor/root-direct');

    expect($package->isDirect())->toBeTrue()
        ->and($package->constraint())->toBe('^1.0');
});

it('answers the same ecosystem until the project is scanned again', function (): void {
    $manager = moduleDependenciesManager();

    expect($manager->php())->toBe($manager->php());
});
