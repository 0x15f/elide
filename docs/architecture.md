# Architecture

Elide moves discovery and dispatch work that Laravel normally repeats on every request into generated PHP, decided once at build time. It doesn't compile all of Laravel, produce machine code or serialize a booted application.

## From source to execution

```mermaid
flowchart TD
    A[Your source, Composer metadata, installed Laravel] --> C[Analyze or compile]
    B[Optional app boot: registrations] --> C
    C --> D[Parse, check SDK code, plan]
    D --> E[Diagnostics]
    D --> F[Generated PHP and manifest]
    F --> G[Verify in a private staging dir]
    G --> H[Publish atomically]
    H --> I[Fresh worker activates the build]
    I --> J{Build still matches?}
    J -->|No| K[Refuse to start: rebuild]
    J -->|Yes| L{Runtime guards pass?}
    L -->|Yes| M[Generated code, live app state]
    L -->|No| N[Laravel's original code]
```

`analyze` and `compile` run the same pipeline. `analyze` stops at diagnostics; `compile` also writes the build.

Elide parses your source with nikic/php-parser to resolve declarations, imports, inheritance, traits and the classes a variable might hold. It reads the installed Laravel source and only specializes method bodies it recognizes. With `--boot`, it also records how classes are registered. Laravel's own class-binding closures are decoded; any other closure stays opaque. Elide doesn't resolve services itself, though your providers run their own code during boot.

Passes turn plans into rewritten source files, generated container traits, dispatch helpers and owned copies of selected framework classes. Everything Elide observed at boot is a candidate for optimization, never proof that it'll hold at runtime.

## What's fixed and what stays live

| Phase | Reads | Produces |
| --- | --- | --- |
| Build | Source roots, installed SDK, Composer metadata, boot metadata | Plans, diagnostics, generated PHP |
| Publish | Input and output fingerprints | A private, locked, atomically renamed build |
| Activate | Build compatibility and fingerprints | Generated declarations for this process |
| Run | Current bindings, instances, contexts, callbacks, facade roots, configuration | Normal application state; guards cache only yes/no decisions about immutable classes |

Nothing from your running application is frozen into a build: no services, closure captures, attribute objects, callback results or configuration values. Default parameter values stay runtime expressions, because evaluating them at build time could run code or capture stale state.

Generated construction runs inside Laravel's build pipeline, so consumer context, parameter overrides, callback order and lifetimes (transient, singleton, scoped, deferred) behave as before. A generated graph never turns a request-scoped dependency into a process-wide one.

Framework overlays and injected methods have to load before the original declarations. Guards never autoload a parent, trait or interface just to decide eligibility. If the original is already loaded or has been substituted, Elide keeps the native path or refuses the overlay.

## Two kinds of checks

**Build verification** answers "is this the right build?". It checks the compiler, PHP version, release path and every input fingerprint. A mismatch stops activation with an error. Elide never falls back to an older build. A missing build means native Laravel; an incomplete one is an error.

**Runtime guards** answer "does this plan still apply?". They check the loaded class definitions and current container policy before each specialized path. If anything changed, that call runs Laravel's original code. Generated wiring keeps Laravel's separate constructor, method and controller parameter policies, including evaluation order and exception cleanup. Eloquent and macro call sites check the exact receiver class before evaluating arguments.

Dynamic names, opaque factories, unsupported signatures, conditional declarations, custom resolvers and unrecognized framework code are never treated as fixed. They show up in diagnostics and stay native. `eval`, unsafe includes and anonymous-class identity can turn off source overlays entirely. Reflection and exception locations can show generated files, though `__FILE__`, `__DIR__` and `__LINE__` keep their original values.

## Publishing and activating

Builds are staged privately, fully verified, then renamed into place under a lock. Existing output is never overwritten, and `clean` only removes directories with Elide's ownership marker. The manifest records hashes, compiler and PHP compatibility, the contracts you opted into and the diagnostics. There's no daemon, telemetry or upload.

Activation happens in a fresh PHP execution context, before the application is constructed. `Elide\Laravel\Bootstrap` picks the generated, stock or profiling application; it never swaps a booted container. A running application can't swap loaded classes for a new build, so deploy a new verified build and restart workers.

Activation frequency depends on the server. In the traditional [Laravel request lifecycle](https://laravel.com/php/docs/13.x/lifecycle), each request enters the front controller and boots an application; a reused PHP-FPM operating-system process does not make that application persistent. [Octane](https://laravel.com/php/docs/13.x/octane#dependency-injection-and-octane) retains the application across requests within a worker generation. [OPcache](https://www.php.net/manual/en/book.opcache.php) caches script bytecode; Elide's normal activation still reads the manifest and checks fingerprints each time it runs. Account for that startup work separately from warm request execution. Neither the synthetic worker results nor the Octane benchmark establishes PHP-FPM performance.

`release.immutable` trades startup fingerprint scans for a small header check, after a full `verify` at deploy time. You then guarantee the release never changes. Calling `Artifact::activate` directly always does full verification. See [activation](reference.md#activate-in-a-fresh-process) and the [immutable release contract](reference.md#immutable-release-contract).
