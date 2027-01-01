<?php

declare(strict_types=1);

namespace Happenv\LaravelTrueModular\ModuleSystem;

use Illuminate\Routing\Route;
use Safe\Exceptions\FilesystemException;
use Safe\Exceptions\JsonException;

/**
 * Tells whether a route belongs to a module that is switched off.
 *
 * A disabled module registers no provider, and with that no routes — unless the application
 * serves them from a route cache. Laravel then loads the cached file whole, and one written
 * while the module was still enabled brings the module's routes back, without the
 * permissions, voters and bindings its provider would have registered.
 *
 * A route is attributed by the provider that loaded its route file ({@see PROVIDER}, which the
 * route cache preserves) and by its controller class, for routes registered any other way.
 */
final class DisabledModuleRoutes
{
    /** Route action key naming the module provider whose route file declared the route. */
    public const string PROVIDER = 'true_modular_provider';

    /** @var NamespaceMatcher<string>|null */
    private ?NamespaceMatcher $modules = null;

    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly ModuleActivation $activation,
    ) {}

    /**
     * @throws FilesystemException
     * @throws JsonException
     */
    public function contains(Route $route): bool
    {
        foreach ([$route->getAction(self::PROVIDER), $route->getControllerClass()] as $class) {
            if (! is_string($class)) {
                continue;
            }

            $module = $this->modules()->match(ltrim($class, '\\'));

            if ($module !== null && $this->activation->isDisabled($module)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return NamespaceMatcher<string>
     *
     * @throws FilesystemException
     * @throws JsonException
     */
    private function modules(): NamespaceMatcher
    {
        if ($this->modules instanceof NamespaceMatcher) {
            return $this->modules;
        }

        $namespaces = [];

        foreach ($this->registry->getModuleNames() as $module) {
            foreach ($this->registry->getModuleNamespaces($module) as $namespace) {
                $namespaces[$namespace] = $module;
            }
        }

        return $this->modules = NamespaceMatcher::for($namespaces);
    }
}
