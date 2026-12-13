<p align="center">
  <a href="https://github.com/0x15f/elide">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="site/public/brand/logo-dark.svg">
      <img src="site/public/brand/logo.svg" alt="Elide" height="64">
    </picture>
  </a>
</p>

<p align="center"><strong>Ahead-of-time transpilation for Laravel applications.</strong></p>

<p align="center">
  <a href="https://github.com/0x15f/elide/actions/workflows/tests.yml"><img src="https://github.com/0x15f/elide/actions/workflows/tests.yml/badge.svg?branch=main" alt="Tests"></a>
  <a href="https://packagist.org/packages/0x15f/elide"><img src="https://img.shields.io/packagist/v/0x15f/elide?include_prereleases" alt="Packagist version"></a>
  <a href="composer.json"><img src="https://img.shields.io/badge/PHP-8.5--8.6-777BB4?logo=php&logoColor=white" alt="PHP 8.5–8.6"></a>
  <a href=".github/workflows/tests.yml"><img src="https://img.shields.io/badge/Laravel-12%20%2F%2013-FF2D20?logo=laravel&logoColor=white" alt="Laravel 12 / 13"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="MIT license"></a>
</p>

<p align="center">
  <a href="https://0x15f.github.io/elide/"><strong>Docs site</strong></a> ·
  <a href="docs/getting-started.md">Getting started</a> ·
  <a href="docs/reference.md">Reference</a> ·
  <a href="docs/coverage.md">Coverage</a> ·
  <a href="CHANGELOG.md">Changelog</a>
</p>

Elide inspects a Laravel application and generates PHP for supported dependency injection, dispatch, validation and framework paths. The output runs on plain PHP and OPcache. Your application and vendor source stay untouched; generated code lives in a separate build directory.

> [!WARNING]
> Elide is an **experimental preview**. Every transformation has eligibility checks and a native fallback, but arbitrary dynamic PHP and every Laravel extension are not covered. Read the diagnostics and test your application before deploying.

The [release checklist](compatibility/release-gates.md) tracks installed behavior, worker reloads, upgrades and rollback. The [option matrix](compatibility/options/) covers all 19 passes and 14 intrinsics. Only the two default passes are candidates for the initial stable profile.

## Requirements

| Laravel | PHP |
| --- | --- |
| 12 | 8.5 |
| 13 | 8.5, 8.6 |

Elide targets PHP and Laravel releases that still receive upstream active or security support. See the [support policy](docs/experiments/compatibility-expansion.md).

## Install

```sh
composer require '0x15f/elide:^0.1@alpha'
vendor/bin/elide help
```

Install Elide as a production dependency, not with `--dev`: generated bootstraps use its runtime loader. Commit your Composer lock file and rebuild artifacts after upgrading.

> [!WARNING]
> The [published alpha.4](https://packagist.org/packages/0x15f/elide#v0.1.0-alpha.4) can resolve the wrong warm service when a trait alias shares source lines with an unrelated facade accessor. The [proposed alpha.5 build](tools/upgrade-rehearsal/alpha5/) passed both alias checks on Laravel 12 and 13. It is unreleased. On alpha.4, remove `facades` and `managers` from `passes`, rebuild in a clean release directory and restart workers. Use the same precaution when rolling back.

## Quick start

Run from your application's root:

```sh
vendor/bin/elide init             # create elide.php
# On alpha.4, edit elide.php to use the container-only example below before compiling.
vendor/bin/elide analyze --boot   # report what can be compiled
vendor/bin/elide compile --boot   # write the build to .elide/
vendor/bin/elide verify           # check the build against its inputs
vendor/bin/elide explain --json   # per-pass diagnostics
```

For alpha.4, change the configuration written by `init` to use only the container pass.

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

Constructor and method-injection specialization also needs the explicit `'intrinsics' => ['framework.stock-helpers']` contract, which promises that the relevant SDK namespace helpers stay stock for the process lifetime. Without it, those operations run natively. Bindings, services and callbacks stay live either way.

`--boot` runs your application's bootstrap and service providers, so build in a controlled environment with the release configuration. Composer autoloading also executes PHP: analysis is not a sandbox.

Keep build output out of version control:

```gitignore
/.elide/
/.elide.lock
```

Builds contain application source and metadata, so keep them private. Elide sends no telemetry, source, configuration or traces anywhere.

## Activate the build

In `bootstrap/app.php`, after Composer's autoloader has loaded, let Elide choose the application class. Keep your existing builder chain:

```php
$application = \Elide\Laravel\Bootstrap::application(dirname(__DIR__));

return $application::configure(basePath: dirname(__DIR__))
    // Keep your existing routing, middleware and exception configuration here.
    ->create();
```

The helper uses native Laravel when no build exists or while Elide is compiling, the profiling application while profiling, and the generated application otherwise.

Activation must happen in a **fresh PHP execution context**, before affected application or framework classes load. The loader checks source, dependency, Composer and artifact fingerprints and rejects stale builds. Traditional per-request boot and long-lived application workers have different [activation costs](docs/architecture.md#publishing-and-activating). Build with the deployment PHP version in the final release path, then restart workers and refresh OPcache.

Existing output is never overwritten. To rebuild:

```sh
vendor/bin/elide clean
vendor/bin/elide compile --boot
vendor/bin/elide verify
```

Custom `Application` subclasses and controller dispatchers need explicit integration; see the [activation reference](docs/reference.md#activate-in-a-fresh-process).

## What gets compiled

The default configuration enables `container` and `facades`. Everything else is opt-in.

| Area | Passes | Scope |
| --- | --- | --- |
| Dependency injection | `container`, `methods`, `controllers` | Supported constructor and callable wiring with live resolution policies |
| Dependency graphs | `graphs`, `resolution` | Experimental factories and proved native resolution stages |
| Framework dispatch | `facades`, `managers`, `routes`, `pipelines`, `events`, `jobs` | Supported installed SDK protocols with runtime guards |
| Validation | `validators` | Literal builtin dispatch, eligible success paths and plain-rule setup |
| Models and data | `eloquent`, `models`, `serializers` | Selected forwarding, casts and accessors, and explicit Data contracts |
| Other | `config`, `helpers`, `macros`, `raw` | Literal paths and calls, and documented specialization contracts |

Live bindings, callbacks, configuration, request values and service lifetimes stay with Laravel. Build plans hold code and declaration metadata, never captured services or request data.

Reports separate compiled behavior, retained declarations, deliberate fallbacks and unresolved dynamic candidates. `--strict` refuses to build while any fallback or unresolved candidate remains.

See the [pass reference](docs/reference.md#compiler-passes), [coverage and roadmap](docs/coverage.md) and [architecture](docs/architecture.md).

## Performance

With the unreleased [`rawdog.inline` pass](benchmarks/rawdog-import/), imported calls with literal arguments compile to direct Laravel expressions. The checked loop measured **84.48 ns/op** with OPcache and **47.47 ns/op** with tracing JIT on PHP 8.5.13. For remaining calls, [register the optional implementation](docs/reference.md#removing-the-separate-package) or keep the package. Variable calls [matched Rawdog within 5%](benchmarks/rawdog-import/fallback.md) in both configurations. The [live replacement check](benchmarks/octane/bridge/) passed on both Octane extensions.

**CLI defaults** showed [no measurable Octane throughput improvement](benchmarks/octane/default-http/) on the SQLite fixture. With Rawdog installed in both arms, the proposed alpha.5 build measured **−0.71% on Swoole** and **−0.45% on OpenSwoole**. Both conservative 95% lower bounds (−1.38% and −0.95%) cleared the preset 5% noninferiority margin. The default passes leave constructor resolution native.

With the [**opt-in Octane profile**](docs/experiments/octane-0a7cbc8.md), unreleased commit `0a7cbc8` delivered **12.22% higher throughput on Swoole** and **13.40% on OpenSwoole** than native Laravel with rawdog. The conservative 95% lower bounds were 11.52% and 12.45%. All 420,480 responses passed. The comparison covers all enabled passes on a synthetic SQLite workload. Each compiled worker ran without rawdog.

The [format 93 Linux confirmation](docs/experiments/linux-confirmation-3eb78bb.md) at `3eb78bb` measured **63.58% higher TCP HTTP throughput** over native Laravel on the original synthetic persistent-worker workload. Both conservative 95% lower bounds cleared 60% with **62.94% for HTTP** and **73.28% for the kernel**. All 1.52 million measured responses and cycles passed verification. This workload excludes database queries and Octane.

The [previous Linux confirmation](docs/experiments/linux-confirmation-4fb6ba9.md) at `4fb6ba9` measured **52.35% higher socket HTTP throughput** than native Laravel. Its 50.92% lower bound missed the 60% target. The kernel lower bound of 59.90% also missed.

The earlier [alpha.3 confirmation](docs/experiments/elide-60-alpha3-77ff46c.md) **failed the preregistered 60% socket target**: paired gain **+63.84%**, conservative lower bound **+54.55%** against the required +60%. All 1.52 million measured responses/cycles passed correctness checks. Complete samples and the earlier infrastructure-failed attempt remain published separately. A subsequent [isolation correction](docs/experiments/elide-60-alpha3-77ff46c.md#isolation-correction) found that an older owned benchmark app and database remained running, so the alpha.3 attempt was also protocol-nonconforming; original samples and audits remain preserved.

The historical [alpha.2 PHP 8.5 confirmation](docs/experiments/elide-60-attempt3.md) measured **+69.93% real HTTP throughput**, with a conservative 95% lower bound of **+64.40%**, passing its preregistered 60% target. That result applies to its recorded source/profile and is not an alpha.3 performance claim. All 800,000 HTTP responses and 720,000 kernel cycles passed verification. The fixed run used PHP 8.5.13, Laravel 13.46, OPcache and tracing JIT; raw samples and independent audits are published with the report.

The earlier alpha.1 was measured on the same public synthetic Laravel application with PHP 8.4.7, Laravel 13.46, OPcache and tracing JIT, using 20 fixed fresh-process pairs per measurement:

| Measurement | Throughput gain | One-sided 95% lower bound | 30% target |
| --- | --- | --- | --- |
| In-process HTTP kernel | +50.2% | +49.0% | Passed |
| Loopback socket HTTP | +44.5% | +42.8% | Passed |

Two earlier locked attempts at a 60% socket lower bound came close and both **failed**: lower bounds of +59.80% ([attempt 1](docs/experiments/elide-60-attempt1.md)) and +59.39% ([attempt 2](docs/experiments/elide-60-attempt2.md)). Both remain published and contribute no samples to the passing PHP 8.5 run.

The synthetic confirmations above use a custom single persistent PHP worker. They don't establish FPM, Octane or general application speedups. The alpha.1 and first two attempts predate the PHP 8.5 minimum. Measure your own workload. The [historical HTTP report](docs/experiments/http-throughput.md) retains the earlier methodology, raw samples and failed runs.

The official Laravel database workload was also tested on local Octane: the [fixed-rate run](docs/experiments/official-laravel-steady-alpha2.md) completed without failures but had higher Elide latency, and the [overloaded ramp](docs/experiments/official-laravel-ramp-alpha2.md) established no overall throughput gain. Those results remain separate from the synthetic confirmation above.

## Documentation

- [Compatibility map](compatibility/README.md): tracked coverage, native fallbacks, upstream Laravel results and unverified surfaces.
- [Getting started](docs/getting-started.md): install, configure, activate and rebuild.
- [Technical reference](docs/reference.md): every pass, contract and integration detail.
- [Coverage and roadmap](docs/coverage.md): what's supported and what's next.
- [Architecture](docs/architecture.md): how analysis, generated code and runtime guards fit together.
- [Documentation index](docs/README.md): everything else, including experiments and evidence.
- [Security](SECURITY.md): private artifacts and reporting vulnerabilities.

## Contributing

```sh
git clone https://github.com/0x15f/elide.git
cd elide
composer install
composer verify
composer test:distribution
```

Tests use independently written synthetic applications and public SDKs, with no private application code, credentials or production traces. See [Contributing](CONTRIBUTING.md) for the workflow and changesets.

## License

MIT, copyright Jake Casto. See [LICENSE](LICENSE) and [third-party notices](THIRD_PARTY_NOTICES.md).
