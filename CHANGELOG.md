# Changelog

All notable changes to Elide. Elide is experimental: an implemented transformation can still fall back to native behavior or regress on a particular workload. See [coverage](docs/coverage.md) and the [release process](docs/RELEASING.md).

## Unreleased

## 0.1.0-alpha.4

### Patch

- Preserve native resolution for direct container getter overrides in ordinary graph factories.
- Preserve native graph helper frames for attribute and scope hooks and reject opaque live instance storage before graph cache lookup.

## 0.1.0-alpha.3

### Patch

- Add default-off controllers.lazy opt-in to defer generated controller declarations and ownership checks until first use while retaining full artifact verification; artifact format 83 requires rebuilding generated artifacts.

## 0.1.0-alpha.2

### Minor

- Require PHP 8.5+, expand guarded Laravel compilation and document reproducible HTTP performance evidence.

### Changed

- **Breaking:** Elide now requires PHP 8.5 or later. Supported combinations are Laravel 12 on PHP 8.5 and Laravel 13 on PHP 8.5–8.6 ([support policy](docs/experiments/compatibility-expansion.md)).
- **Breaking:** constructor and method injection, and the graph factories built on them, now only compile under the `framework.stock-helpers` intrinsic. Without it they run Laravel's own code, so namespaced helper overrides and PHP's first-call helper binding behave natively. Add the intrinsic to keep the previous behavior.
- The parser dependency is now `nikic/php-parser:^5.9`.

### Added

- Router middleware lists that are flat and unaliased skip collection transformations (requires `framework.stock-helpers`).
- FormRequest attribute locations, validation placeholder replacement and empty route-signature lists are compiled behind definition guards.
- Model primitive casts read live cast policies with less checking (requires `framework.stock-helpers`).
- Facade calls read the warm resolved root directly.
- Middleware string parsing is cached (at most 64 entries of 4 KB each).
- Event dispatch caches interface lists for loaded classes.
- DI guards cache their yes/no decisions for immutable classes.
- Container callback bodies skip callback maps that can't apply.
- Method dispatch no longer expands inherited external methods nobody targets.
- Validation caches rule-path metadata, and builds and lowercases its 37 helper names at compile time. The helper checks themselves still run on every validation.
- PHP 8.6 partial-application syntax is preserved instead of being treated as ordinary arguments.

### Fixed

- Validation that skips Collection allocations now proves constructor, destructor, property-hook and helper behavior first, and falls back otherwise.
- Validation success paths keep MessageBag construction and replacement side effects.
- FormRequest overlays and validation recipes reject lexical execution hooks such as `declare(ticks=...)`, including in SDK traits and files, so tick callbacks still fire.
- Method-injection guards still check method bindings on every call while caching per-class acceptance.
- Model plans fall back for private storage shadows and uninitialized properties, keeping magic, warnings and lazy objects intact.

### Status

Version `0.1.0-alpha.2` uses artifact format 82. The [PHP 8.5 confirmation](docs/experiments/elide-60-attempt3.md) passed the 60% target: +69.93% real socket HTTP throughput, with a conservative 95% lower bound of +64.40%, and all 1,520,000 measured responses/cycles correct. Two earlier locked confirmations failed narrowly on historical PHP 8.4.7: lower bounds of +59.80% ([attempt 1](docs/experiments/elide-60-attempt1.md), format 81) and +59.39% ([attempt 2](docs/experiments/elide-60-attempt2.md), format 82). All attempts remain separate. The published alpha.1 results below stay tied to their original source and configuration.

## 0.1.0-alpha.1 — 2026-12-12

### Added

- A standalone Composer package and CLI for ahead-of-time transpilation of Laravel applications, with `init`, `analyze`, `compile`, `verify`, `explain`, `profile`, and owned-artifact cleanup commands.
- Generated application/container integration and constructor/method dependency plans that keep current bindings, overrides, contextual values, attributes, callbacks, and scoped/shared lifetimes live.
- Dependency graph factories and opt-in flattening of proved storage-only constructors, including promoted/assigned properties, literal defaults, inherited and trait constructors, and mixed recursive cached/transient dependencies.
- Guarded specialization of typed method calls, facades/managers, configuration lookups, supported model magic/accessors/casts/relations, and opted-in Macroable recipes.
- Experimental SDK overlays for controller/route dispatch, middleware pipelines, events, sync jobs, validation, and optional Spatie Data serialization. These preserve supported native dispatch frames and retain native behavior at unsupported boundaries.
- A source-proved builtin validation success path, array-only input lookup, plain-rule setup/filtering plans, live SDK-definition/helper/cache guards, and native fallback for custom or unsupported validation behavior.
- Artifact integrity, source/dependency fingerprints, atomic publication, verified Composer-preloaded source ownership, and an explicit immutable-release activation contract.
- Differential tests for runtime rebinding, callbacks, attributes, references, exceptions, autoload order, substituted SDK declarations, constructor cleanup, validation state, and request scope reset. CI covers PHP 8.3–8.5 with Laravel 12 and 13.
- Fresh-process synthetic HTTP kernel and loopback socket harnesses, paired confirmation statistics, retained failed results, a client-loop regression test, and distribution-consumer checks without development dependencies.

### Changed

- Renamed the project and package from Anneal / `0x15f/anneal` to **Elide / `0x15f/elide`**, with the description “Ahead-of-time transpilation for Laravel applications.”
- Renamed the PHP namespace to `Elide\`, the executable to `bin/elide`, project configuration to `elide.php`, and generated output to `.elide`. Existing development integrations must update their imports, commands, configuration paths, and activation paths, then regenerate artifacts.
- Separated introductory documentation, advanced reference, experimental coverage, and release procedures.

### Fixed

- Preserved native policies for restricted property writes, constructor overrides and failure cleanup, lexical default-expression scope, facade execution scope, source ownership, and ambiguous declarations.
- Bounded adversarial child probes, recorded last-case diagnostics, and removed child stderr pipe deadlocks. PHP 8.5's expected native `NAN` coercion warnings are compared between native and compiled execution rather than dropping the test case.
- Declined nonfinite validation values before speculative checks and retained live helper, SDK-definition, and string-cache policies.
- Drove newly queued socket-client transfers before waiting and kept the client handle set separate from libcurl's last reported running count. This correction does not erase the retained failed socket confirmation.

### Performance evidence and limits

- The preregistered alpha confirmation on PHP 8.4.7 / Laravel 13.46.0 measured **+50.2%** synthetic in-process kernel throughput (one-sided 95% lower bound **+49.0%**) and **+44.5%** real loopback HTTP throughput (conservative lower bound **+42.8%**), with 20 fresh paired trials per harness. Both pass the fixed 30% acceptance threshold.
- The socket run verified **800,000 measured responses** in a custom single persistent PHP worker. These results cover the independently written synthetic workload with OPcache/JIT enabled; they do not establish FPM, Octane, database-bound, or universal application gains. The 60% stretch target remains unmet.
- The first kernel confirmation and earlier socket confirmation failed and remain published. The [HTTP report and raw results](docs/experiments/http-throughput.md) identify all measured sources, runtime flags, timing boundaries, trial order, and historical results. The alpha runs measured source-identical compiler and benchmark code at commit `658b6700357ace74d12f1ca773887c1ee5d02701`; subsequent release edits contain documentation and evidence only.
- Activation must follow the documented loading order and use the deployment PHP version and final build location. Unsupported SDK revisions and dynamic behavior retain fallback; explicit intrinsics carry additional contracts. Some isolated experimental passes are slower than native Laravel.

Published tags and assets are listed on [GitHub Releases](https://github.com/0x15f/elide/releases).
