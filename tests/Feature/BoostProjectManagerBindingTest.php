<?php

declare(strict_types=1);

use Happenv\LaravelTrueModular\Boost\ModuleDependenciesProjectManager;
use Laravel\Roster\ProjectManager;

it("replaces Roster's project manager so Boost sees what the modules require", function (): void {
    app()->singleton(ProjectManager::class, static fn (): ProjectManager => new ProjectManager);

    expect(app(ProjectManager::class))->toBeInstanceOf(ModuleDependenciesProjectManager::class);
});

it('keeps a project manager a project or harness bound of its own', function (): void {
    $own = new class extends ProjectManager {};

    // A binding, not instance(): the container applies extenders only to what it builds.
    app()->singleton(ProjectManager::class, static fn (): ProjectManager => $own);

    expect(app(ProjectManager::class))->toBe($own);
});
