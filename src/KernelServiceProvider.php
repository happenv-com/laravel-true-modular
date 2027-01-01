<?php

declare(strict_types=1);

namespace Happenv\LaravelTrueModular;

use Happenv\LaravelTrueModular\Architecture\Index\ArchitectureIndexBuilder;
use Happenv\LaravelTrueModular\Architecture\Module\AppModulesLocator;
use Happenv\LaravelTrueModular\Architecture\Module\ModuleLocator;
use Happenv\LaravelTrueModular\Architecture\Renderer\DotRenderer;
use Happenv\LaravelTrueModular\Architecture\Renderer\GraphTextRenderer;
use Happenv\LaravelTrueModular\Architecture\Renderer\ImpactTextRenderer;
use Happenv\LaravelTrueModular\Architecture\Renderer\JsonRenderer;
use Happenv\LaravelTrueModular\Architecture\Renderer\MermaidRenderer;
use Happenv\LaravelTrueModular\Architecture\Renderer\ModulesTextRenderer;
use Happenv\LaravelTrueModular\Architecture\Renderer\RendererRegistry;
use Happenv\LaravelTrueModular\Architecture\Renderer\TreeRenderer;
use Happenv\LaravelTrueModular\Architecture\Renderer\WhyTextRenderer;
use Happenv\LaravelTrueModular\Architecture\Source\ComposerArchitectureSource;
use Happenv\LaravelTrueModular\Boost\ModuleDependenciesProjectManager;
use Happenv\LaravelTrueModular\Commands\CacheModulesCommand;
use Happenv\LaravelTrueModular\Commands\ClearModulesCacheCommand;
use Happenv\LaravelTrueModular\Commands\ListModulesCommand;
use Happenv\LaravelTrueModular\Commands\MakeMigrationCommand;
use Happenv\LaravelTrueModular\Commands\MakeModuleCommand;
use Happenv\LaravelTrueModular\Commands\ModuleCheckCommand;
use Happenv\LaravelTrueModular\Commands\ModuleGraphCommand;
use Happenv\LaravelTrueModular\Commands\ModuleImpactCommand;
use Happenv\LaravelTrueModular\Commands\ModuleWhyCommand;
use Happenv\LaravelTrueModular\Commands\SeedModulesCommand;
use Happenv\LaravelTrueModular\Commands\SetupCommand;
use Happenv\LaravelTrueModular\Generators\ModuleGenerator;
use Happenv\LaravelTrueModular\ModuleSystem\DisabledModuleRoutes;
use Happenv\LaravelTrueModular\ModuleSystem\ModuleActivation;
use Happenv\LaravelTrueModular\ModuleSystem\ModuleActivationAudit;
use Happenv\LaravelTrueModular\ModuleSystem\ModuleFileFinder;
use Happenv\LaravelTrueModular\ModuleSystem\ModuleManifestRepository;
use Happenv\LaravelTrueModular\ModuleSystem\ModuleRegistry;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Laravel\Roster\ProjectManager;
use Override;
use RuntimeException;
use Safe\Exceptions\FilesystemException;
use Safe\Exceptions\JsonException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class KernelServiceProvider extends ServiceProvider
{
    /**
     * Register the console commands in boot() — the standard lifecycle phase run
     * by every Application — rather than our custom initialize() phase, which
     * only fires under {@see Application}. Otherwise the commands (including
     * `true-modular:setup`, which swaps the app over) would be undiscoverable on
     * a fresh install still running the stock Illuminate Application.
     *
     * @throws FilesystemException
     * @throws JsonException
     * @throws RuntimeException
     */
    public function boot(): void
    {
        $this->refuseCachedRoutesOfDisabledModules();

        if ($this->app->runningInConsole()) {
            $this->commands([
                SetupCommand::class,
                MakeModuleCommand::class,
                ListModulesCommand::class,
                ModuleCheckCommand::class,
                SeedModulesCommand::class,
                MakeMigrationCommand::class,
                ModuleImpactCommand::class,
                ModuleWhyCommand::class,
                ModuleGraphCommand::class,
                CacheModulesCommand::class,
                ClearModulesCacheCommand::class,
            ]);

            // The module registry cache is written by `optimize` and removed by `optimize:clear`
            // alongside Laravel's own caches, so deploying it takes no step of its own.
            $this->optimizes(
                optimize: 'true-modular:cache',
                clear: 'true-modular:clear',
                key: 'true-modular',
            );

            // Publishing the module stubs is how an application states its own
            // module convention: `module:make` reads the published directory
            // instead of the package's, and the stub SET decides which files a
            // new module gets. See {@see ModuleGenerator}.
            $this->publishes([
                ModuleGenerator::packageStubDirectory() => $this->app->basePath(ModuleGenerator::PUBLISHED_STUB_PATH),
            ], 'true-modular-stubs');
        }
    }

    #[Override]
    public function register(): void
    {
        $this->app->singletonIf(ModuleManifestRepository::class);

        $this->app->bind(ModuleGenerator::class, static fn (Application $app): ModuleGenerator => new ModuleGenerator(
            $app->make(Filesystem::class),
            $app->basePath(),
        ));

        // singletonIf, not singleton: under our own Application the registry is already
        // bound in registerBaseBindings(), and rebinding would discard its memoized
        // module scan. Under the stock Illuminate Application this still binds.
        $this->app->singletonIf(ModuleRegistry::class, static fn (): ModuleRegistry => ModuleRegistry::make());

        $this->app->singleton(ModuleFileFinder::class, static fn ($app): ModuleFileFinder => new ModuleFileFinder(
            $app->make(ModuleRegistry::class)
        ));

        $this->app->singletonIf(ModuleActivation::class, static fn (): ModuleActivation => ModuleActivation::make());

        $this->countModuleDependenciesAsDirectForBoost();

        $this->app->singleton(
            ModuleActivationAudit::class,
            static fn (Application $app): ModuleActivationAudit => new ModuleActivationAudit(
                $app->make(ModuleRegistry::class),
                $app->make(ModuleActivation::class),
                $app->basePath(),
            ),
        );

        $this->app->singleton(
            ModuleLocator::class,
            static fn (Application $app): AppModulesLocator => new AppModulesLocator(
                $app->make(ModuleRegistry::class),
                \Happenv\LaravelTrueModular\Application::getModulesVendor(),
            ),
        );

        $this->app->tag([ComposerArchitectureSource::class], 'architecture.sources');

        $this->app->bind(
            ArchitectureIndexBuilder::class,
            static fn (Application $app): ArchitectureIndexBuilder => new ArchitectureIndexBuilder(
                $app->tagged('architecture.sources'),
            ),
        );

        $this->app->tag([
            GraphTextRenderer::class,
            ImpactTextRenderer::class,
            WhyTextRenderer::class,
            ModulesTextRenderer::class,
            JsonRenderer::class,
            TreeRenderer::class,
            MermaidRenderer::class,
            DotRenderer::class,
        ], 'architecture.renderers');

        $this->app->singleton(
            RendererRegistry::class,
            static fn (Application $app): RendererRegistry => new RendererRegistry(
                $app->tagged('architecture.renderers'),
            ),
        );
    }

    /**
     * Answer 404 for a cached route of a module that is switched off, as if the route cache had
     * been written without it. Costs nothing unless routes are cached and a module is disabled.
     *
     * @throws FilesystemException
     * @throws JsonException
     * @throws RuntimeException
     */
    private function refuseCachedRoutesOfDisabledModules(): void
    {
        if (! $this->app instanceof CachesRoutes || ! $this->app->routesAreCached()) {
            return;
        }

        $activation = $this->app->make(ModuleActivation::class);

        if ($activation->disabled() === []) {
            return;
        }

        $disabledRoutes = new DisabledModuleRoutes($this->app->make(ModuleRegistry::class), $activation);

        Event::listen(static function (RouteMatched $event) use ($disabledRoutes): void {
            if ($disabledRoutes->contains($event->route)) {
                throw new NotFoundHttpException(sprintf('The route %s could not be found.', $event->request->path()));
            }
        });
    }

    /**
     * Let Laravel Boost offer the guidelines and skills of the packages the modules require.
     *
     * Boost reads them only from direct dependencies of the root `composer.json`, and in a modular
     * monolith those are the modules, not the packages they bring in. Only Roster's own manager
     * is replaced: a project or a test harness that bound a manager of its own keeps it.
     */
    private function countModuleDependenciesAsDirectForBoost(): void
    {
        if (! class_exists(ProjectManager::class)) {
            return;
        }

        $this->app->extend(
            ProjectManager::class,
            static fn (ProjectManager $manager, Application $app): ProjectManager => $manager::class === ProjectManager::class
                ? new ModuleDependenciesProjectManager($app->make(ModuleRegistry::class))
                : $manager,
        );
    }
}
