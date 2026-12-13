# Getting started

This guide adds Elide to an existing Laravel application. Elide is an experimental preview, so pin a version and keep your Composer lock file in version control.

## 1. Install

You need Laravel 12 on PHP 8.5, or Laravel 13 on PHP 8.5 or 8.6 (see the [support policy](experiments/compatibility-expansion.md)). Build and deploy with the same PHP version.

```sh
composer require '0x15f/elide:^0.1@alpha'
vendor/bin/elide help
```

Install Elide as a production dependency because generated code loads its runtime. To pin the tested preview, require `0x15f/elide:0.1.0-alpha.4`. Rebuild after every Elide upgrade.

## 2. Configure

```sh
vendor/bin/elide init
```

On alpha.4, edit the generated `elide.php` before compiling. Remove `facades` and `managers` from the enabled passes. A [trait alias regression](../compatibility/facade-alias/) can select the wrong warm service even when artifact verification passes. Use the following configuration, rebuild in a fresh release directory and restart long-lived workers.

```php
<?php

return [
    'sources' => ['app'],
    'output' => '.elide',
    'passes' => ['container'],
    'classes' => [],
    'intrinsics' => [],
];
```

Paths are relative to the project root, and the output must live outside your source directories. The [pass reference](reference.md#compiler-passes) covers each one.

Constructor and method injection only compile with `'intrinsics' => ['framework.stock-helpers']`. That's a promise that nothing defines namespaced substitutes for Laravel's helper functions while the process runs. Without it, injection runs natively. Bindings and callbacks stay live either way.

Keep the build out of version control. It contains your source:

```gitignore
/.elide/
/.elide.lock
```

## 3. Analyze

```sh
vendor/bin/elide analyze
vendor/bin/elide analyze --boot --json
```

Without `--boot`, Elide reads your source after loading Composer. With `--boot`, it also boots the application and its service providers. Both run your PHP, so use a controlled environment with release configuration. Add `--project=/path/to/app` to analyze another directory.

The report sorts every candidate into compiled, retained, fallback or unresolved. An unresolved call site isn't necessarily hot, or even reached. Use your tests and [profiling](#profile-before-you-tune) to find the paths that matter.

## 4. Compile

```sh
vendor/bin/elide compile --boot
vendor/bin/elide verify
vendor/bin/elide explain
```

The build goes to `.elide/`. Your application and vendor files aren't edited, but after activation, reflection and stack traces show generated files where Elide replaced a class.

`compile` won't overwrite an existing build. To rebuild, prepare a new release rather than deleting files under a running worker:

```sh
vendor/bin/elide clean
vendor/bin/elide compile --boot
vendor/bin/elide verify
```

Add `--strict` to refuse a build while anything still falls back. It's deliberately conservative.

## 5. Activate

In `bootstrap/app.php`, after Composer's autoloader loads, let Elide choose the application class. Keep the rest of your builder chain:

```php
$application = \Elide\Laravel\Bootstrap::application(dirname(__DIR__));

return $application::configure(basePath: dirname(__DIR__))
    // Keep your withRouting, withMiddleware, withExceptions and the rest here.
    ->create();
```

| When | Elide uses |
| --- | --- |
| No build exists | Native Laravel |
| Elide is analyzing or compiling | Native Laravel |
| Elide is profiling | The profiling application |
| Anything else | The generated application |

If your `output` isn't `.elide`, pass it as the second argument.

Activation has to happen before the affected classes load. A class that's already loaded keeps its original code. For manual loading, custom `Application` subclasses or a custom controller dispatcher, see the [activation reference](reference.md#activate-in-a-fresh-process).

## 6. Deploy

The loader checks source, SDK, Composer and build fingerprints at startup and refuses a stale build. So:

- Build in the final release path, with the PHP version you deploy.
- Rebuild after any source, dependency, configuration or Elide change.
- Start fresh workers and refresh OPcache for each release.

Test your own HTTP routes, queues, callbacks and service lifetimes in both native and compiled mode. Compare responses, side effects and errors, not just latency. Elide's test suite proves the compiler's checks, not your integration.

`vendor/bin/elide verify --no-autoload` checks fingerprints without loading framework classes. Once your deploys are immutable, the [`release.immutable` contract](reference.md#immutable-release-contract) replaces the startup scan with a cheap header check.

## Profile before you tune

Write a runner that exercises representative requests or jobs, and save it as `tools/profile.php`:

```php
<?php

return static function ($app): void {
    // Exercise representative entrypoints here.
};
```

```sh
vendor/bin/elide profile --boot --runner=tools/profile.php
```

The report ranks which services and callbacks your workload actually resolves. See the [profiling reference](reference.md#profile-actual-resolutions). Don't profile in production, and measure gains without the profiler running.

Results depend heavily on your passes, workload and deployment. The project's own numbers and their limits are in the [performance summary](README.md#performance-evidence).

## Next

- [Technical reference](reference.md): every pass and contract.
- [Coverage and roadmap](coverage.md): what's supported and what's planned.
- [Architecture](architecture.md): how the pieces fit.
- [Security](../SECURITY.md): keeping builds private and reporting issues.
