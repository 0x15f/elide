# Configuration examples

Configuration only, with no application code or data. For installation and activation, follow [Getting started](../docs/getting-started.md).

Copy [elide.php](elide.php) to your application root. Paths are relative to that root.

## Default

```php
'passes' => ['container', 'facades'],
'intrinsics' => [],
```

Guarded facade dispatch. The `container` pass is on, but constructor injection only compiles once you add `framework.stock-helpers` (below). Anything unsupported stays native; check the diagnostics and run your tests. Overlays change visible source locations and stack frames.

## Stock helpers

```php
'passes' => ['container', 'facades', 'pipelines'],
'intrinsics' => ['framework.stock-helpers'],
```

Adds constructor injection and middleware dispatch. You promise that Laravel's SDK namespaces never gain helper-function overrides while the process runs. Existing overrides block compilation; adding one later breaks the contract. Read the [stock-helper contract](../docs/reference.md#sdk-helper-namespaces) first.

## Dependency graphs (experimental)

```php
'passes' => ['container', 'facades', 'graphs'],
'intrinsics' => [],
```

Generates guarded dependency factories. To also inline Laravel's factory stages:

```php
'intrinsics' => ['framework.stock-helpers', 'graphs.stages'],
```

Stage inlining extends the stock-helper contract to a few more helpers; see the [graph reference](../docs/reference.md#dependency-graphs). Bindings, instances, lifetimes and callbacks stay live, and generated factory frames show up in stack traces. None of these settings guarantees a speedup, so measure your own paths.

## Build and rebuild

```sh
vendor/bin/elide analyze --boot
vendor/bin/elide compile --boot
vendor/bin/elide verify
vendor/bin/elide explain --json
```

`--boot` runs your bootstrap and providers, so use release configuration. Keep `.elide/` and `.elide.lock` private and out of version control. Then [activate the build](../docs/getting-started.md#5-activate).

After changing settings, rebuild in a release directory that isn't serving traffic:

```sh
vendor/bin/elide clean
vendor/bin/elide compile --boot
vendor/bin/elide verify
```

Build in the final release path with the PHP version you deploy, run your parity tests, then start fresh workers and refresh OPcache.
