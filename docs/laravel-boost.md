# Laravel Boost integration

This package ships [Laravel Boost](https://laravel.com/docs/boost) resources so AI coding agents
understand the modular-monolith architecture and generate correct code for it. When a project that
depends on this package runs `php artisan boost:install` (or `boost:update --discover`), Boost
detects and installs them automatically — no configuration required.

## What ships

| Resource | Path in this package | Boost type |
| --- | --- | --- |
| Architecture overview | `resources/boost/guidelines/core.blade.php` | **AI guideline** — loaded upfront |
| Detailed development patterns | `resources/boost/skills/modular-monolith-development/SKILL.md` | **Agent skill** — loaded on demand |

- The **guideline** is always present in the agent's context. It anchors the agent: this is a modular
  monolith, modules live under `app-modules/`, providers extend `ModuleProvider`, declare features via
  the `Module` builder, and respect the register → initialize → boot lifecycle.
- The **skill** (`modular-monolith-development`) is activated on demand when the agent works on module
  code. It contains the detailed patterns: module anatomy and scaffolding, the declarative builder API
  and what it does not do for you (the module name as a prefix, morph aliases, migrations, route
  middleware, seeders), lifecycle phase placement, `bootstrap/app.php`, model extensions, config
  merging, dependency analysis, switching modules off, the module cache on deploy, and the do/don't list.

The companion packages ship their own skills, offered only when they are installed:
`true-modular-phpstan-development` (happenv-com/laravel-true-modular-phpstan) and
`true-modular-health-development` (happenv-com/laravel-true-modular-health).

Both point agents at the full docs under `vendor/happenv-com/laravel-true-modular/docs/`.

## Packages your modules require

Boost offers the guidelines and skills of **direct** dependencies only: the packages in the root
`composer.json`'s `require` and `require-dev`. That keeps a package deep in the dependency tree from
injecting instructions for the agent. In a modular monolith the root requires the modules, and each
module requires its own packages, so to Boost every one of those looks transitive and is never
offered.

When [Laravel Roster](https://github.com/laravel/roster) is installed (Boost depends on it), this
package replaces Roster's `ProjectManager` with `Happenv\LaravelTrueModular\Boost\ModuleDependenciesProjectManager`.
It counts what a module declares in `require` or `require-dev` as declared by the application:

- the package becomes direct, with its resolved version and the module's constraint;
- it counts as a dev dependency only when every module that requires it does so in `require-dev`;
- a package the root already requires is left as Roster read it;
- nothing further down the tree is promoted, so Boost's protection still holds.

`boost:install`, `boost:update --discover` and `boost:list-skills` then offer those packages like
any root dependency. Which of them reach the agent is still decided by `boost.json` (`packages` and
`skills`), as for every third-party package.

A project or test harness that binds a `ProjectManager` of its own keeps it: only Roster's own class
is replaced.

## Keeping them in sync

The Boost resources intentionally summarize the same rules documented in this `docs/` directory —
[builders.md](builders.md), [schema-hooks.md](schema-hooks.md),
[architecture-runtime.md](architecture-runtime.md), [model-extensions.md](model-extensions.md),
[config-merging.md](config-merging.md), [best-practices.md](best-practices.md), and
[anti-patterns.md](anti-patterns.md). When you change a convention in the package, update the matching
section of `core.blade.php` and `SKILL.md` so agents stay accurate.

> The guideline is a Blade file: wrap code examples in `@verbatim … @endverbatim` and avoid stray
> `{{ }}` / `@directive` syntax in prose, or Boost will try to compile them.
