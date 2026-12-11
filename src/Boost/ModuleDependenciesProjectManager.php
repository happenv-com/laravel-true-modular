<?php

declare(strict_types=1);

namespace Happenv\LaravelTrueModular\Boost;

use Happenv\LaravelTrueModular\ModuleSystem\ModuleRegistry;
use Laravel\Roster\Ecosystems\Ecosystem;
use Laravel\Roster\Package;
use Laravel\Roster\PackageCollection;
use Laravel\Roster\ProjectManager;
use Override;
use Safe\Exceptions\FilesystemException;
use Safe\Exceptions\JsonException;

/**
 * Roster's project scan, with the packages the application's modules require counted as the
 * application's own direct dependencies.
 *
 * Laravel Boost installs guidelines and skills only from DIRECT dependencies, read from the root
 * `composer.json`, so that a package deep in the tree cannot inject instructions for the agent. In
 * a modular monolith the root requires the modules and each module requires its own packages, so
 * every package a module brings in looks transitive and Boost never offers its skills. A module is
 * part of the application, not a third party: what it declares in `require` / `require-dev` is
 * declared by the application. Nothing further down the tree is promoted, so Boost's protection
 * against transitive packages still holds.
 *
 * A promoted package keeps its resolved version and path; its constraint is the module's, and it
 * counts as a dev dependency only when no module requires it outside `require-dev`. A package the
 * root already requires is left as Roster read it.
 *
 * Bound over Roster's {@see ProjectManager} by the kernel provider when Roster is installed. Boost
 * reads packages only through {@see self::php()}, which is all this overrides.
 */
class ModuleDependenciesProjectManager extends ProjectManager
{
    private ?Ecosystem $scanned = null;

    private ?Ecosystem $promoted = null;

    public function __construct(private readonly ModuleRegistry $modules) {}

    /**
     * @throws FilesystemException
     * @throws JsonException
     */
    #[Override]
    public function php(): Ecosystem
    {
        $ecosystem = parent::php();

        if ($ecosystem !== $this->scanned || ! $this->promoted instanceof Ecosystem) {
            $this->scanned = $ecosystem;
            $this->promoted = new Ecosystem(self::promote($ecosystem->packages(), $this->declaredByModules()));
        }

        return $this->promoted;
    }

    /**
     * The packages the modules declare, keyed by name: the first constraint seen, and whether every
     * module that declares it does so in `require-dev` only.
     *
     * @return array<string, array{constraint: string, dev: bool}>
     *
     * @throws FilesystemException
     * @throws JsonException
     */
    private function declaredByModules(): array
    {
        $declared = [];

        foreach ($this->modules->getAllModules() as $module) {
            foreach (['require' => false, 'require-dev' => true] as $section => $dev) {
                $requires = $module['composer'][$section] ?? [];

                if (! is_array($requires)) {
                    continue;
                }

                foreach ($requires as $name => $constraint) {
                    if (! is_string($name) || ! str_contains($name, '/')) {
                        continue; // php, ext-*, lib-*: platform requirements, not packages
                    }

                    $declared[$name] = [
                        'constraint' => $declared[$name]['constraint'] ?? (is_string($constraint) ? $constraint : ''),
                        'dev' => ($declared[$name]['dev'] ?? true) && $dev,
                    ];
                }
            }
        }

        return $declared;
    }

    /**
     * @param  array<string, array{constraint: string, dev: bool}>  $declared
     */
    private static function promote(PackageCollection $packages, array $declared): PackageCollection
    {
        return $packages->map(
            static function (Package $package) use ($declared): Package {
                $module = $declared[$package->name()] ?? null;

                if ($module === null || $package->isDirect()) {
                    return $package;
                }

                return new Package(
                    name: $package->name(),
                    version: $package->version(),
                    source: $package->source(),
                    dev: $module['dev'],
                    direct: true,
                    constraint: $module['constraint'],
                    path: $package->path(),
                );
            },
        );
    }
}
