# Coverage and roadmap

The goal is to compile all of Laravel's wiring and magic ahead of time. Elide isn't there yet. This page lists what works today, what deliberately stays native, and what's next.

Constructor injection, method injection and dependency graphs only compile under the `framework.stock-helpers` contract. Without it they run Laravel's own code. See [SDK helper namespaces](reference.md#sdk-helper-namespaces).

## What works today

### Commands and diagnostics

- `init`, `analyze`, `compile`, `verify`, `explain`, `profile` and `clean`, with JSON output and a strict mode.
- An inventory of every dynamic call, property access, macro, serializer and magic method Elide found, with the reason it did or didn't compile.
- A profiler that times container resolutions and callbacks, split into boot and workload. It never autoloads targets early, captures values or keeps objects alive.

### Source analysis and loading

- Booting the app to record registrations without instantiating services.
- Parsing source, resolving imports, rewriting files as overlays and generating class maps.
- Loading cold classes in the same order Laravel would, including files with top-level side effects.
- Leaving files Composer already loaded untouched, while still applying DI plans to them.
- Resolving default expressions in the class or trait that declares them, including trait aliases.
- Staying native for ambiguous cases: duplicate declarations in one file, same-line helper declarations, unresolvable parent constants.

### Dependency injection

- Constructors with class dependencies, contextual primitives, union and intersection types, variadics, references and literal or conditional defaults.
- SelfBuilding services, attributed parameters with live attribute handlers, and the real `Application` constructor, including deferred providers.
- Method injection for object, static, string, `Class@method` and invokable callbacks, with defaults, named overrides and Laravel's method bindings.
- Inherited and trait methods with the right injection context and late static binding.
- Controller parameters with DNF types, variadics, references and `self`/`parent`, with live attributes and Laravel's route splicing.
- Proofs of the installed container code. A modified container protocol falls back.

### Dependency graphs

- Generated factories that skip repeated container dispatch while keeping bindings, lifetimes, callbacks and attributes live.
- Experimental flattening of warm structural graphs into one nested `new` expression, including inherited and trait constructors.
- Experimental reuse of cached instances inside flattened graphs.
- Per-class planning reports that say what flattened, what was skipped and why anything fell back.

### Receiver analysis, Eloquent and macros

- Inferring what a variable might hold through branches, `match`, `??`, try/catch/finally and loops, without running code.
- Hints from typed parameters, properties, return types, traits, `self`/`parent`/`static` and stable already-loaded classes.
- Guarded Eloquent forwarding and macro dispatch for those candidates, falling back for other classes, macros, scopes and subclasses.
- `match`-based dispatch once a call site has four or more distinct receiver classes.
- Opted-in capture-free Macroable recipes, including generators, with registration guards.

### Facades, helpers and configuration

- Literal facade targets inside Laravel's own facade frame, with live roots.
- Database and cache manager forwarding.
- `app()` and `resolve()` inlining for literal arguments.
- Literal configuration paths with live values.
- An opt-in direct `DB::raw()` contract.

### Models

- Native casts (scalar, float, JSON, object, collection, date, timestamp) with live helpers, timezones and formats.
- Direct entry into custom cast pipelines, with live casters and writeback. Casters are never instantiated at compile time.
- Traditional and `Attribute` accessors with Laravel's precedence and caching.
- Typed relation lookup with native lazy loading and caching.

### Data serialization

- `data.plain` for scalar and plain-array Spatie Data objects.
- Experimental `data.native` and `data.scope` for nested DTOs. Both are currently slower than native.

### Framework dispatch

- Experimental owned copies of Laravel's pipeline, router dispatcher, validator, bus dispatcher and event dispatcher. Each one specializes literal calls and leaves resolution, ordering, hooks and errors with Laravel.
- Literal middleware name parsing when the installed parser is stock.
- A proved success path for plain builtin validation rules.
- Guarded and stock-helper modes for every overlay. Guarded mode is often slower than native in isolation.

### Builds and deployment

- Locked, staged, atomically published builds with source, framework, Composer and artifact fingerprints.
- Safe concurrent `compile` and `clean`, including recovery from a killed build.
- Verification against pinned framework files without loading framework classes.
- Immutable-release activation with a cheap startup check.

### Tests and benchmarks

- Native-versus-compiled parity tests through real HTTP requests and serialized sync queues: validation, authorization, middleware, events, failure hooks, rebinding and scope reset.
- Fresh-process application benchmarks with response parity, latency, throughput, cold start and memory. Results, including regressions, are in the [performance evidence](README.md#performance-evidence).

## Next

1. Eliminate whole DI service graphs and facade/manager chains. This matters more than small dispatch rewrites. Graphs that involve user code or dynamic boundaries still resolve step by step.
2. Overlay Composer eager files, `include`/`require`, anonymous classes and source reflection. These currently disable overlays rather than risk wrong output.
3. Extend receiver analysis to unloaded ancestors, unknown trait consumers and dynamic properties, and use it for managers, models and helpers.
4. Cover more macro forms, including framework-owned macro call sites.
5. Deepen custom cast and accessor resolution and untyped relation dispatch.
6. Make the nested DTO backends faster than native, and deepen validator parsing.
7. Compile deeper into middleware, events, routes and jobs without losing ordering, hooks or scope.
8. Make Eloquent forwarding faster than its guarded version, attribute dispatch beyond container callbacks, and choose passes within a budget.
9. Keep the [supported PHP/Laravel matrix](experiments/compatibility-expansion.md) green, with more OPcache/JIT, long-running-worker and mutation testing.
10. Harden concurrent builds, deployment integration, privacy checks and release automation.

## Dynamic code needs a contract

An application can define classes with `eval()`, register macros or swap services after boot, call `method_exists()` or reflection, and pick implementations from request data. One boot can't see all of that. So compiling a whole application takes generated code plus a policy for each dynamic operation: keep it dynamic, guard the assumption and fall back, or let you explicitly freeze it.

Strict mode is how you find those boundaries. Most Laravel applications won't reach zero unresolved candidates today.
