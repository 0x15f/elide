# Technical reference

Everything Elide does, how to turn it on, and where it stops. For a first integration, start with [Getting started](getting-started.md).

Elide is experimental. Every transformation checks its assumptions at runtime and falls back to Laravel when they don't hold. It does not compile arbitrary dynamic PHP, every Eloquent feature or every Laravel extension. The [coverage report](coverage.md) lists the boundaries.

## Installation

Elide needs PHP 8.5+ with Laravel 12 (PHP 8.5) or Laravel 13 (PHP 8.5 or 8.6). See the [support policy](experiments/compatibility-expansion.md).

```sh
composer require '0x15f/elide:^0.1@alpha'
vendor/bin/elide help
```

Install it as a production dependency: generated bootstraps load its runtime. Commit your lock file and rebuild after every upgrade.

To work on Elide itself:

```sh
git clone https://github.com/0x15f/elide.git
cd elide
composer install
php bin/elide help
```

## Commands

Run from the application root, or pass `--project=/path/to/application`.

| Command | What it does |
| --- | --- |
| `init` | Writes a starting `elide.php`. Refuses to overwrite an existing one. |
| `analyze [--boot] [--json]` | Reports what each pass can compile, without writing a build. |
| `compile [--boot] [--strict]` | Writes the build to the configured output directory. |
| `verify [--no-autoload]` | Checks the build against every recorded fingerprint. |
| `explain [--json] [--no-autoload]` | Prints per-pass diagnostics for the current build. |
| `profile --boot --runner=FILE` | Times real container resolutions and callbacks. See [Profiling](#profile-actual-resolutions). |
| `clean` | Removes an Elide-owned build directory. |

Without `--boot`, Elide loads Composer's autoloader and reads your source plus any classes listed in `classes`. With `--boot`, it also runs the application bootstrap and console kernel, including service providers. Both modes execute PHP, so neither is a sandbox. Build with the release's configuration and dependencies.

Each diagnostic names a pass, a source location where there is one, a symbol, a status and a reason. Statuses are compiled, retained (declared behavior kept as is), fallback (deliberately native) and unresolved (a dynamic candidate Elide couldn't decide). A candidate count is not a runtime profile: an unresolved call site may never run.

`--strict` exits with status 2, before writing anything, if any fallback or unresolved candidate remains. Normal builds keep those operations on their native path. Elide never invents behavior it can't prove equivalent.

`compile` never overwrites existing output. Run `clean` first.

## Configuration

`elide.php` is trusted PHP that returns an array:

```php
return [
    'sources' => ['app'],          // project-relative source roots
    'output' => '.elide',          // build directory, separate from sources
    'passes' => ['container', 'facades'],
    'classes' => [],               // extra classes to analyze
    'intrinsics' => [],            // opt-in contracts, below
];
```

Keep `/.elide/` and `/.elide.lock` out of version control. Builds contain application source and metadata. Elide sends nothing to any service.

Intrinsics are promises you make about your deployment. Each one unlocks a specialization that would otherwise be unsafe:

| Intrinsic | You promise | Unlocks |
| --- | --- | --- |
| `framework.stock-helpers` | SDK namespaces never gain helper-function overrides during the process | Constructor/method injection, graph stages and per-call-check-free SDK overlays. See [SDK helper namespaces](#sdk-helper-namespaces). |
| `release.immutable` | Release files never change after `verify` | A cheap activation header instead of fingerprint scans. See [Immutable release contract](#immutable-release-contract). |
| `controllers.lazy` | Elide exclusively owns its two generated controller symbols, and your integration permits their delayed loading | Defers controller declarations and their parent-definition guard until first autoload. Requires `controllers`. See [Lazy controller declarations](#lazy-controller-declarations). |
| `http.middleware` | Nothing extra | Discover global middleware. With `pipelines` and `framework.stock-helpers`, also specialize supported `Arr` and `Str` methods. |
| `attributes.noop` | Nothing extra | Skipping no-op class-attribute walks. |
| `graphs.stages` | Extends `framework.stock-helpers` | Inert warm branches of `getConcrete`, `getExtenders` and `isShared` in graph factories. |
| `graphs.pure` | Extends `framework.stock-helpers` | Flattening warm structural graphs into nested `new` expressions. |
| `graphs.instances` | Extends `framework.stock-helpers` | Flattened roots that reuse cached dependencies. |
| `data.plain`, `data.native`, `data.scope` | Stock Spatie Data resolver and helpers | One of three serializer backends. Pick at most one. |
| `macros.static` | Reserved `__elide_*` methods may appear in your classes | Materialized Macroable recipes. |
| `rawdog.inline` | Imported or fully qualified rawdog 0.1.0 calls in value contexts | Direct `Expression` construction for one positional literal. |
| `db.raw` | `DB::raw()` is never mocked or overridden | Direct `Expression` construction. |

## Activate in a fresh process

In a stock Laravel app, change only how `bootstrap/app.php` picks the application class:

```php
$application = \Elide\Laravel\Bootstrap::application(dirname(__DIR__));

return $application::configure(basePath: dirname(__DIR__))
    // Keep your existing builder configuration here.
    ->create();
```

The helper returns native Laravel when there's no build or Elide is compiling, the profiling application during `profile`, and the generated application otherwise. That lets you analyze and rebuild even when the current build is stale. If `output` isn't `.elide`, pass it as the second argument.

### Manual integration

- **Manual loading:** require `.elide/autoload.php` after Composer and before any application class, then construct `Elide\Generated\Application`.
- **Standalone containers:** use `Elide\Generated\Container`.
- **Custom `Application` subclasses:** add the generated `BuildsServices` trait, plus `CallsServices` if you use `methods` and `GraphFactories` if you use `graphs`. Generated factories check the owning build method's source and stay native around custom construction hooks.
- **Controller dispatch:** the `controllers` pass emits `Elide\Generated\ControllerDispatcher`. Bind it yourself, and only where the stock dispatcher is in use:

```php
$app->bind(
    Illuminate\Routing\Contracts\ControllerDispatcher::class,
    Elide\Generated\ControllerDispatcher::class,
);
```

Don't replace a custom or decorated dispatcher without porting its behavior. The generated one inherits dispatch, middleware selection and `callAction`; it only specializes parameter metadata.

### Lazy controller declarations

Available on `main`; this option is not included in `v0.1.0-alpha.2`.

By default, activation loads the generated controller declarations eagerly. To defer them, explicitly enable this contract with the `controllers` pass:

```php
'passes' => ['controllers'],
'intrinsics' => ['controllers.lazy'],
```

The generated `Elide\Generated\ControllerDispatcher` and `Elide\Generated\ControllerDefinitions` names are reserved for this build, including different letter casing. Do not declare a class, interface, trait or enum at either name, alias another declaration to either name, or install a competing autoloader that supplies them. Compilation rejects source declarations at these names, and activation rejects foreign declarations. Repeated activation may retain declarations already loaded from this build's canonical dispatcher file; the parent-definition guard still runs for those declarations, including with `release.immutable`.

The loader loads the same complete `ControllerDispatcher.php` artifact when either symbol is first requested through autoload. This does not register or replace a container binding; bind the generated dispatcher explicitly as above when you want to use it. Replacing a build at the same path while its declarations remain loaded is unsupported. Restart workers and refresh OPcache before activating a new build.

This opt-in changes loading observations and timing. `class_exists($name, false)` can return `false` after activation until a generated symbol is loaded; `class_exists($name, true)` can trigger the load. The existing native-parent definition guard runs immediately before that first load, so parent autoload effects and loading errors can occur later. Your integration must permit these timing changes. The first use pays the deferred loading and guard cost; controller cases, parameter resolution and runtime guards remain unchanged.

Full artifact verification still checks the complete dispatcher file, even when neither symbol is used. This contract is separate from `release.immutable` and makes no HTTP performance guarantee.

### Deployment rules

By default the loader checks input, framework and artifact hashes at startup. It rejects changed source or Composer metadata, a different compiler, build format or PHP version, a moved release directory, and conflicting source ownership. A rejected build is an error, not a silent fallback to an older build.

- Build with the exact PHP version you deploy, in the final release path. Source-location expressions depend on it.
- Verification scans the source tree at startup. Account for that cost, especially under PHP-FPM.
- Activate before application construction in each PHP execution context. Traditional request-by-request boot repeats activation; long-lived application workers amortize it across requests. See [activation frequency](architecture.md#publishing-and-activating). Restart workers and refresh OPcache for each new release.
- Activate one generated application per execution context. Generated classes share a namespace.
- Activate before the affected files load. Already-loaded application classes keep their original implementation and can use compatible DI plans. Framework overlays may reject already-loaded targets instead of silently replacing them.
- Don't change release files between class loading and activation.

Builds are staged and then renamed into place under a lock, so a failed build never exposes partial output. Explicit `include`/`eval`, conditional declarations and anonymous-class identity turn off source overlays for that build; DI and method generation still run, and the report says why.

### Immutable release contract

For deployments where the whole release directory never changes:

```php
'intrinsics' => ['release.immutable'],
```

Compilation still fully verifies the build. Run `vendor/bin/elide verify` in the final release path before taking traffic; `verify` always checks everything. At startup, the loader then checks only a small header (compiler and format version, exact PHP version, location) and skips manifest decoding and hashing.

Edits after `verify` go undetected. Deploy a new verified release instead of changing a live one. Keep full verification in development.

`verify --no-autoload` (also accepted by `explain`) checks fingerprints without autoloading cold framework classes. The manifest pins framework file locations and hashes. Loaded definitions and all other checks still run, and configuration PHP still executes. Integrations that need to keep framework declarations cold can call `Artifact::activate($directory, autoloadFramework: false)` before installing their class maps.

## Compiler passes

| Pass | Compiles | Leaves live |
| --- | --- | --- |
| `container` | Constructor argument discovery | Aliases, contextual bindings, lookup, callbacks, extenders, lifetimes |
| `methods` | Injection for object, static, factory and invokable callbacks, with defaults and named overrides. Requires `container`. | Method bindings, unsupported signatures, cold implicit invokable strings |
| `controllers` | Route action parameter metadata | Bound models, attribute handlers, custom dispatcher pipelines |
| `resolution` | Experimental: proved native resolution stages, plus a dependency graph in the manifest. Requires `container`. | Aliases, bindings, instances, contexts, extenders, callbacks, helper overrides |
| `graphs` | Experimental: executable dependency factories. Requires `container`. | Bindings, instances, lifetimes, constructor frames, extenders, callbacks |
| `facades` | Literal targets inside Laravel's facade `__callStatic` | Root swaps and resets, argument evaluation, named arguments |
| `managers` | Database and cache manager forwarding. Requires `facades`. | Driver selection, manager macros, custom manager subclasses |
| `eloquent` | Known query calls on guarded receivers | Subclasses, macros, scopes, global scopes |
| `models` | Native casts, cast-pipeline entry, accessors, typed relations | Accessor/caster/relation factories, lazy loading, caching, writeback |
| `serializers` | Opted-in Spatie Data `toArray()` | Transformers, field selection, mapping, partials, wrapping, depth |
| `macros` | Opted-in capture-free Macroable recipes | Re-registration and flushes, captured closures, static calls |
| `helpers` | `app()` and `resolve()` with literal arguments | The current container, bindings, custom global helpers |
| `routes` | Experimental: literal action calls in the dispatcher | Route parameters, custom `callAction`, magic targets |
| `validators` | Experimental: literal rule calls, a proved success path, plain-rule setup | Input, rules, extensions, rule objects, callbacks, failures |
| `jobs` | Experimental: job trait metadata in the bus dispatcher | Job and queue state, handlers, pipelines |
| `events` | Experimental listener queue checks and object event payloads | Registration order, bindings, queue options, after-commit behavior |
| `pipelines` | Experimental: literal middleware `handle` calls | Container, parameters, priorities, callbacks, custom pipelines |
| `config` | Experimental: literal configuration paths | Every value, mutations, defaults, custom storage |
| `raw` | Direct `Expression` construction (with `db.raw` or `rawdog.inline`) | Nothing. No sanitization or binding. |

### How guards work

These rules apply to every pass, so the sections below don't repeat them.

- **Definition guards.** Each plan checks the loaded class's origin, parents, traits, interfaces and instantiability before use, then caches the yes/no for that immutable class. Any other definition gets Laravel's original code.
- **Protocol proofs.** Elide reads the installed Laravel or Spatie source and specializes only method bodies it recognizes. An unknown SDK version gets a fallback diagnostic, not a guess.
- **SDK overlays.** Passes that change framework behavior emit an owned copy of the framework class. Activate before that class loads; if it's already loaded, calls stay native. Vendor files stay untouched, but reflection, stack traces and source locations show the generated file.
- **Helper checks.** By default, overlays check before each call that nobody has defined a namespaced substitute for the SDK helpers they use. `framework.stock-helpers` drops those checks in exchange for your promise. See [SDK helper namespaces](#sdk-helper-namespaces).
- **Nothing captured.** Plans hold code and declaration metadata. No services, closures, attribute objects, configuration values or request data are frozen into a build.
- **Observable frames.** Generated factories and overlays show up in backtraces. Code that depends on exact native call frames is outside the compatibility contract.

## Pass details

### Dependency injection

Constructor plans support required class dependencies, contextual primitives, union and intersection types, variadics, references, and literal, constant, array and conditional default expressions. Defaults are read from syntax, never executed during compilation. Conditional or evaluated declarations and object defaults without attributes fall back.

- **Attributes:** attributed parameters keep fresh reflection and Laravel's resolver; class attribute callbacks stay dynamic. Attributes are never instantiated at compile time.
- **SelfBuilding services** keep Laravel's factory hook while their recursive wiring compiles.
- **Override frames:** each argument reads the current parameter-override frame, including frames left by caught nested failures. Temporary arguments are released before the build stack unwinds.
- **Custom containers:** if a container overrides parameter resolution or callable context, those plans stay native.
- **Duplicate declarations:** a class declared at more than one site in a file keeps native metadata, even if boot picked one site.
- **`Application` itself:** generated construction keeps `bound()` calls used for optional defaults, so deferred-service overrides still work. Unknown resolution protocols get the stricter guard.
- **`http.middleware`:** with `container`, the default global HTTP middleware listed in the installed `getGlobalMiddleware()` become constructor candidates. Elide reads that source without booting or constructing anything. It only adds candidates; it doesn't enable middleware.

`methods` supports `[Class::class, 'method']`, `[$object, 'staticMethod']`, `'Class::method'`, `Class@method` factories and invokable objects. Inherited methods keep their declaring class's injection context and late static binding. Method bindings apply to array callbacks, not static strings, matching Laravel. Factory targets resolve through the live container. Already-loaded invokable class strings can use generated factories; cold ones keep native autoload.

Controller plans support union, intersection and DNF types, variadics, references and `self`/`parent` types, using Laravel's route splicing. Reference-returning targets keep Laravel's value-returning wrappers. Route plans keep after-attribute calls even for empty attribute lists.

### Receiver analysis

`eloquent` and `macros` need to know what a variable might hold at a call site. Elide infers candidates from typed parameters, local aliases, `new` expressions, native return types, declared and inherited properties and methods, traits (including aliases and `self`/`parent`/`static`), captured closure variables and stable already-loaded external classes. It follows if/else, switch, match, `??`, try/catch/finally and loops to a fixed point, without running any code.

These are candidates, not proofs. Each compiled call checks the exact class and definition at runtime and falls back to the original call otherwise. Calls used directly as arguments, reference assignments and reference-returning functions keep their syntax. Whole-program inference is future work.

### Dependency graphs

`resolution` and `graphs` both record a `dependency_graph` in the manifest: constructor edges, observed bindings and lifetimes, source identities, and the boundaries (opaque factories, cycles, defaults, attributes, runtime parameters). Planning resolves nothing and invokes no factories. The graph is planning metadata, not a promise that registrations won't change.

**`graphs`** generates private factories so known dependencies skip repeated trips through `make()`, `resolve()` and the build dispatcher. Factories reuse constructor plans and read current bindings and instances. Proven Laravel class-binding closures can jump straight to the concrete's factory while keeping the binding frame. Rebinding, scoped resets, extenders and callbacks stay live, even when they change mid-constructor. Aliases, contextual maps, before-resolving callbacks, deferred providers, custom resolution and opaque factories stay native. Laravel 12 and 13 protocols are supported. Combining `graphs` with `resolution` currently falls back to native factory boundaries.

Ordinary and staged graphs require native ownership of `getConcrete`, `getExtenders` and `isShared`. A subclass overriding any of these getters takes full native resolution, preserving its immediate `resolve` caller and lifetime/binding decisions. Deeper virtual attribute and scope hooks remain supported through the complete native getters.

**`graphs.stages`** inlines inert warm branches of `getConcrete`, `getExtenders` and `isShared` inside factories. Bindings, attribute caches, extenders and lifetime decisions stay live. It extends the helper contract to `is_string`, `class_exists` and `in_array`. Cold attribute/scoping paths and opaque or malformed storage retain the complete native getter, including its frame around virtual hooks. Ordinary graph dispatch checks live `instances` storage on every entry and falls back when it is not an initialized array, even after class-policy caching. Updating the SDK requires rebuilding generated artifacts normally.

This entry check does not solve reflective or subclass replacement of protected native `@var array` storage during construction or an extender: later graph writes can still expose a different caller frame to opaque storage. This remains an unresolved correctness boundary, not an additional permission to change public Laravel hook behavior.

**`graphs.pure`** flattens warm graphs into one nested `new` expression, for roots and for subgraphs inside ordinary constructors. A constructor qualifies when it only stores required class or interface dependencies, by promotion or plain assignment, each exactly once, into properties of the same type. Literal property defaults (up to 64 levels of nested arrays), readonly properties, inherited storage-only constructors and trait constructors are supported after the whole chain passes the same checks. Trailing primitive parameters with literal defaults can be omitted, because PHP evaluates them per call.

Anything with logic stays on the normal path: attributes, destructors, constants, computed assignments, calls, lexical execution hooks, executable defaults, references, variadics, static writes, cross-scope readonly writes, contextual primitives, cycles and graphs over 64 allocations. Nothing is frozen: bindings, aliases, contexts, callbacks, instances, extenders, overrides and deferred services are checked before every allocation, and anything changed or cold falls back. Root lifetimes stay with Laravel, and `build()` still makes a fresh root. See [the pure graph notes](experiments/pure-graphs.md).

**`graphs.instances`** lets a flattened root take dependencies straight from the container's instance cache, mixed with eligible transient construction at any depth. Cached services can have any constructor, because they aren't constructed. Every uncached node needs a warm, proven recipe; aliases, contextual bindings, overrides and applicable callbacks keep ordinary resolution. Each cached object is type-checked on every build. It extends the helper contract to `is_subclass_of`. Performance is still being evaluated.

`analyze --boot --json` and `explain --json` list `pure_graphs` by constructor class with `status: compiled` (plus allocation count and classes), `fallback` (with the structural reason) or `skipped` (no dependency edges, so the ordinary plan is enough; strict mode allows this). Reports carry names and reasons only, never default values or services. Live guards can still pick native behavior at runtime.

`attributes.noop` (with `container`) skips class-attribute walks once attributes are loaded and non-contextual and the callback registry is empty. Anything cold, contextual or registered stays native. See [class-attribute elision](experiments/class-attribute-elision.md).

### Facades and managers

`facades` keeps your call sites unchanged and specializes literal method names inside an owned copy of Laravel's base facade, so root lookup and argument packing stay in the native frame. Activate before the base facade loads. Custom magic methods keep their behavior. `managers` adds stock database and cache manager forwarding inside the same frame; custom manager subclasses stay native. Run `php tests/facades.php` for parity checks.

Unreleased: eligible literal accessors read a warm `resolvedInstance` entry in the original frame. Cold entries, custom accessors and swapped roots stay native.

### Models

`models` compiles native casts (scalar, float, JSON, object, collection, date, timestamp), direct entry into custom cast pipelines, traditional and `Attribute` accessor lookup, and typed relation lookup. Casters, accessors and relations still come from live factories, with Laravel's lazy loading, caching and writeback. Changed cast registries, cached casts, missing attributes, custom pipelines and subclasses fall back.

Unreleased, with `framework.stock-helpers`: primitive casts read current cast definitions and cache only immutable decisions. Private storage shadows and uninitialized storage fall back. Generated `getAttribute()` methods compare keys strictly against the compiled casts, accessors and relations. Unrelated keys go straight to Laravel without reflecting on model storage. A cold dependency can cause the whole model to load from its original file. Check the declaring class of `getAttribute()` in the worker to confirm activation.

### Route action calls

`routes` emits owned copies of Laravel's `ControllerDispatcher` and base `Controller`. Public action names seen on your classes become literal virtual calls in the same frames. Parameters, `callAction` checks and custom `callAction` methods stay live. Unknown names stay dynamic, and an exact name can still reach an overridden or magic method, so action bodies aren't frozen. Add `controllers` separately to compile parameter metadata.

Unreleased: proved action definitions can return an empty filtered-signature parameter list without reflection. Cold types, enums and substituted definitions stay native.

### Validation

`validators` emits an owned `Illuminate\Validation\Validator`. The dynamic rule call becomes a `match` over the installed rule method names. Calls stay virtual, so subclass methods still run; unknown rules keep dynamic lookup. Parsing, wildcards, input, extensions, translations, rule objects and callbacks stay live. No result is cached.

The pass also recognizes a proved success path for plain builtin rules. It reads current rules and data, keeps after callbacks and validator state, and falls back for anything it can't prove. See [the validation success notes](experiments/validation-success.md).

Unreleased: recursive placeholder replacement reuses current needles; FormRequest overlays compile attribute locations for `StopOnFirstFailure`, redirect, error-bag and unknown-field policies. Attribute instances and validation behavior stay live.

### Job dispatch

`jobs` emits an owned `Illuminate\Bus\Dispatcher`. For verified job classes, the recursive parent/trait walk in `dispatchNow` becomes a literal ordered trait list. Both global trait helpers must match their stock bodies. Unknown or substituted jobs and custom helpers stay native; a custom helper seen at compile time disables the pass. Jobs, queues, handlers, injection and middleware stay live.

### Middleware pipelines

`pipelines` emits an owned `Illuminate\Pipeline\Pipeline`. Known public `handle` methods get literal calls inside Laravel's middleware closure and exception frame. Container replacements, parameters, priorities, repeated `$next` calls, callbacks and routing hooks stay live. Custom pipelines, other method names and substituted middleware stay native. When the parser matches the stock body, bare middleware class names get literal parse results.

Unreleased, with `framework.stock-helpers`: an exact Router with a flat middleware list (no exclusions, aliases or groups) skips collection transformations, and stock parsers cache up to 64 parses of at most 4,096 bytes each. Sorting, priorities and construction stay live. No middleware or request object is cached.

With both `http.middleware` and `framework.stock-helpers`, the pipeline pass also specializes common operations in reviewed versions of `Illuminate\Support\Arr` and `Illuminate\Support\Str`. These classes affect **all callers in the worker**, including code outside middleware. Direct array lookups use integer or string keys. Missing and nested keys keep Laravel's lookup logic. String comparisons handle single string needles and retain native case folding and iterable handling. Preloaded classes, unknown source hashes and helper overrides detected at declaration keep native implementations. The stock helper contract applies for the rest of the process.

Request cleanup retains nested key limits, skip hooks and custom exclusions. On termination Laravel still gathers the current middleware list, resolves each entry and invokes its termination hook when present. Only plain names qualify for the warmed parser shortcut. Parameterized names use the original parser.

### Event listeners

`events` emits an owned `Illuminate\Events\Dispatcher`. Its queue-interface reflection becomes a direct type check when the listener class and `ShouldQueue` are already loaded. Cold symbols use the original reflection inside its original exception handler, so autoload order and caught failures don't change. Listener resolution, `shouldQueue`, payload cloning, queue options and commit callbacks stay with Laravel.

The dispatcher caches interface lists for already-loaded classes. Listener registrations stay live.

With `framework.stock-helpers`, format 93 also specializes ordinary object events on a verified Laravel dispatcher. The first object event runs the native parser, including autoload of `Arr`. After a successful identity check, later object events use the concrete class name and a one-element payload containing the original object. String events, subclasses and unverified helpers retain the parser. Deferral, transaction callbacks and listener registration order remain under Laravel's control.

### SDK helper namespaces

SDK overlays call helper functions like `array_map` unqualified, so PHP would pick up a namespaced substitute such as `Illuminate\Support\array_map` if one existed. By default, overlays check for substitutes before each call and refuse to compile if one already exists.

`'intrinsics' => ['framework.stock-helpers']` replaces those checks with a promise: no such substitutes appear for the life of the process. Elide then calls the global functions directly. Existing substitutes still block compilation; adding one later breaks the contract. Global helpers, bindings, metadata and registries stay live. This is separate from `release.immutable`.

Constructor and method injection need this contract. Without it, they use Laravel's inherited code so helper effects and PHP's first-call helper binding stay intact.

The unreleased Router specialization also relies on these helpers staying stock:

| SDK namespace | Helpers |
| --- | --- |
| `Illuminate\Support` | `is_null`, `is_scalar`, `array_values`, `array_keys`, `array_map`, `array_combine`, `is_array` |
| `Illuminate\Support\Traits` | `func_num_args` |
| `Illuminate\Routing` | `array_pad`, `explode`, `is_null` |

### Data serialization

The `serializers` pass compiles Spatie Laravel Data 4 serialization. Choose one backend with an intrinsic.

#### Optional scalar DTO contract

`data.plain` compiles an explicit `toArray()` for scalar and plain-array DTOs. It assumes the stock resolver and configuration. At runtime it checks the effective resolver, transformer registry and cached field metadata, and goes native for partials, appended data, output mapping, depth limits, subclasses, custom visibility or wrapping, live transformers and cold metadata. Custom `transform()` methods, attributes, documented element types, nested Data, enums, dates and lazy properties aren't specialized. `transform()` and `toJson()` keep the library implementation. This is the fastest backend for eligible DTOs.

#### Nested Data serialization

`data.native` compiles the installed `transform()` protocol and field loops for nested and annotated DTOs, using Spatie's own helpers for values, contexts, mapping, partials, wrapping and depth. Custom root `transform()` methods stay native. Defining `config` in Spatie's concerns namespace, or `array_key_exists`/`array_merge` in its resolver namespace, blocks compilation or raises a contract error. It's currently slower than native.

`data.scope` emits an owned copy of Spatie's `TransformedDataResolver` with private field methods in the class's own scope, avoiding per-call closure binding. Load the generated autoloader before the resolver is declared; an already-loaded resolver rejects activation. Field order and property objects stay live. It's also currently slower than native.

Both nested backends change method ownership, stack frames and source locations, and need stock vendor helper namespaces.

### Helper calls

`helpers` inlines `\app()`, `\app('service', [...])` and `\resolve(...)`, including `use function app;` imports. Each call reads the current container. Arguments must be literals, `Class::class` names or nested literal arrays; anything that could execute code or throw stays native. Unqualified calls inside a namespace stay native, because PHP caches the global fallback per call site. Inlined calls lose the helper's stack frame. Replacement helper definitions are caught by identity guards.

### Literal configuration paths

`config` emits an owned `Illuminate\Config\Repository` getter. Keys from `config()`, the Config facade and array access become path candidates, along with database and cache manager keys from the SDK. Plans hold key names only, never values: set, unset and replaced storage take effect immediately. Dotted-key precedence, explicit nulls and `getMany()` behave natively. Missing paths, lazy defaults, object-backed paths and unknown keys stay native. In guarded mode each lookup checks the array-helper namespace; `framework.stock-helpers` drops that check.

### Optional macro materialization

With `macros` and `macros.static`, Elide copies capture-free Macroable closures registered by your own classes into real methods. Reserved public `__elide_*` methods become visible to reflection. Generators keep deferred execution and send/throw/return/finally behavior. Closures that capture values, use static locals, references, relative types or ambiguous namespace calls stay dynamic, as do vendor classes.

Every compiled call checks the current registration (tracked in a WeakMap keyed by the closure), so replacing or flushing a macro falls back correctly.

### Explicit raw-expression contract

```php
'passes' => ['container', 'raw', 'facades'],
'intrinsics' => ['db.raw'],
```

Supported one-argument `DB::raw()` calls become `new Illuminate\Database\Query\Expression(...)`, skipping connection resolution, facade mocks and custom `Connection::raw()` overrides. SQL is used verbatim, exactly like any raw expression. Keep values in bindings; this can't make interpolated SQL safe.

### Existing rawdog imports

Choose `'passes' => ['raw']` with `'intrinsics' => ['rawdog.inline']` to inline `use function Rawdog\rawdog;` calls, including aliases and fully qualified calls. This contract assumes stock `0x15f/rawdog` 0.1.0 behavior, no changes to its helper namespace and Laravel’s ordinary `Expression` constructor throughout the deployment. It works independently of `db.raw`. A different helper definition loaded during compilation keeps its native calls.

The compiler accepts one positional string or numeric literal in a value context, including query builder arguments. For example, `$query->select(rawdog('count(*)'))` compiles to `$query->select(new \Illuminate\Database\Query\Expression('count(*)'))`. Variables, named arguments, unpacking, additional arguments, expressions with side effects and callables keep their original syntax. Even a variable read can issue a warning before Laravel autoloads the expression class.

#### Removing the separate package

On unreleased format 93, a Laravel application that keeps Elide as a production dependency can retain its existing imports during a migration. For calls outside the overlay, opt in to the compatibility function in an application bootstrap file.

```php
<?php
// bootstrap/rawdog.php
\Elide\Rawdog::register();
```

Include this file in the application's Composer `autoload.files` before any application files that use rawdog. Preserve your other autoload entries. Alternatively, call the registrar after the Composer loader and before first use in every entry point, including CLI commands, tests and Octane workers. Elide registers nothing automatically. Calling the registrar twice is safe. It leaves any existing function untouched.

The function uses the [0.1.0 implementation](../THIRD_PARTY_NOTICES.md#0x15frawdog). Dynamic calls, callables and original PHP files run that helper. The `rawdog.inline` intrinsic remains separate and allows eligible literal calls to skip the helper entirely. The registrar does not sanitize SQL or accept bindings. Bind untrusted values with the query builder.

Build a clean release without `0x15f/rawdog` only if no dependency still requires it. Regenerate Composer autoload files, recompile, verify and test both original and generated code before replacing workers. Loading another copy of the original package after registration can redeclare the function. Use one implementation per process. If Elide is only installed during development or a process lacks this bootstrap, keep rawdog for any remaining references.


## Profile actual resolutions

Profiling shows which services and callbacks your real workload resolves, so you know which passes matter. The bootstrap helper picks the profiling application automatically. For a custom bootstrap, use `Elide\Profiling\Application` or `Elide\Profiling\Container`. Never run it in production.

Write a trusted runner that exercises representative requests, jobs or entrypoints:

```php
return static function ($app): void {
    // Exercise representative entrypoints here.
};
```

```sh
vendor/bin/elide profile --boot --runner=tools/profile.php
```

The JSON report splits boot from workload and ranks types by exclusive resolution time. It counts singleton hits, nested resolutions and failures (exceptions, not `false` returns), without recording arguments or services. `profile_format: 1` adds `calls.boot`, `calls.workload` and per-phase `duration_ns` alongside the original resolution maps.

Callback rows cover `Container::call()` with method arrays, strings, factories, invokables and closures. Closures are labeled by project-relative file and line. Labels never autoload targets or inspect captures.

Inclusive time covers injection plus the callback body; exclusive time subtracts directly nested instrumented work. Neither isolates lookup cost from your own code or I/O. Generators are timed until they're returned, not while iterated. `Session::stopReport()` returns both categories; `Session::stop()` keeps the resolution-only API.

Timings include profiler overhead. Use them to find candidates, then benchmark without the profiler. The profiler is synchronous and doesn't support overlapping coroutine requests. Reports contain private type names and paths.

## Unreleased changes

Development since the published alpha, with no new accepted HTTP result attributed to it:

- Model primitive casts, facade accessors, Router middleware lists, middleware string parsing, validation placeholders, FormRequest attributes and route signatures, as described in their sections above.
- Method-injection guards cache immutable acceptance per receiver class and still check method bindings on every call.
- Collection-eliding validation proves constructor, destructor, property-hook and helper behavior before skipping allocations.
- PHP 8.6 partial-application syntax is preserved at unsupported rewrite sites. This requires `nikic/php-parser:^5.9`. Parsing the syntax doesn't mean every runtime combination is supported.

## Performance

For the HTTP throughput confirmations, see the [throughput report](experiments/http-throughput.md) and the [performance summary](README.md#performance-evidence).

The numbers below are single local runs, mostly on PHP 8.4.7 with tracing JIT, before the PHP 8.5 minimum. They exclude startup and I/O. A microbenchmark win is not an application speedup; several passes are slower than native in isolation.

### Application benchmark

```sh
php -d opcache.enable_cli=1 -d opcache.file_update_protection=0 \
  -d opcache.jit=tracing -d opcache.jit_buffer_size=64M \
  benchmarks/application.php --json
```

This synthetic app runs a real HTTP kernel with FormRequest validation, transient services, global and route middleware, events, jobs and scope reset. No database or network. Four fresh-process trials per mode rotate their order, each with 1,024 warmup and 1,800 timed requests. Request creation, handling, termination and reset are timed; response checks aren't, and every response must match native Laravel. Reports include throughput, p50/p95/p99 latency, cold start, PHP peak allocation, RSS and OPcache memory. `--smoke` runs only correctness checks and runs in CI.

| Flag | Adds |
| --- | --- |
| `--graphs` | Constructor-only, guarded factory, stock-helper factory and immutable modes |
| `--graph-stages` | Stage inlining |
| `--pure-graphs` | Flattening, with `pure_graph_ready` and nested-graph timing |
| `--assignment-graphs` | Flattening with assignment-only constructors |
| `--cached-graphs` | A cached service shared across the graph, nine rotated trials and a DI-only control. See [cached application graphs](experiments/cached-application.md). |
| `--resolution` | The experimental `resolution` pass |
| `--cached-graphs --confirm=stock` | A preselected 20-pair confirmation. Passes if the one-sided 95% lower bound beats 1.30×. |

[`benchmarks/http.md`](../benchmarks/http.md) covers the separate loopback socket benchmark.

Dependency-injection results from those runs (Laravel 13 unless noted):

| Scenario | Native | Compiled |
| --- | --- | --- |
| Transient graph, stock-helper factories | 5.44 µs | 5.02 µs |
| Same, with stage inlining | 5.44 µs | 4.68 µs |
| Same, with immutable activation | 5.44 µs | 4.39 µs |
| Same, guarded factories | 5.44 µs | 5.70 µs (slower) |
| Laravel 12, stock-helper factories | 6.11 µs | 4.97 µs |
| Flattened direct graph | 5.49 µs | 2.08 µs |
| Flattened graph inside a constructor | 6.95 µs | 4.07 µs |
| Flattened, assignment-only constructors | 5.64 µs | 2.14 µs |
| Flattened root rebuild | 5.68 µs | 2.46 µs |
| Four-object graph with interface bindings | 5.85 µs | 5.01 µs |

Laravel 13 singleton hits stayed around 155–175 ns. None of these runs improved HTTP throughput on their own, and compiled modes used 16–18 MiB peak PHP memory against 12 MiB native. Code generation has a real memory cost. An earlier guarded rewrite of root `make()` calls was slower and was removed.

### Microbenchmarks

```sh
composer benchmark
php -d opcache.enable_cli=1 -d opcache.file_update_protection=0 -d opcache.jit=tracing -d opcache.jit_buffer_size=64M benchmarks/run.php
```

The same flags work for `methods`, `controllers`, `activation`, `eloquent`, `models`, `guarded-dispatch`, `config`, `routes`, `validators`, `jobs`, `pipelines`, `events`, `helpers` and `serializers` in `benchmarks/`. Benchmarks disable OPcache file-update protection so freshly generated PHP is cached immediately.

| Benchmark | Scenario | Native | Compiled |
| --- | --- | --- | --- |
| `routes.php --stock-helpers` | Direct `callAction` | 100 ns | 68 ns |
| `routes.php --stock-helpers --controllers` | Plain route dispatch | 1.48 µs | 0.90 µs |
| | Controller dispatch | 1.53 µs | 0.87 µs |
| | Magic-method control | 338 ns | 389 ns (slower) |
| `routes.php` (guarded) | Plain route dispatch | 1.42 µs | 1.68 µs (slower) |
| `validators.php --stock-helpers` | Reused validator | 44.9 µs | 39.3 µs |
| | Construct and validate | 49.9 µs | 45.1 µs |
| `validators.php` (guarded) | Reused validator | 42.7 µs | 49.7 µs (slower) |
| `jobs.php` (guarded) | Nested inherited traits | 2.1 µs | 1.8 µs |
| `jobs.php --stock-helpers --container` | Nested inherited traits | 2.1 µs | 1.2 µs |
| `pipelines.php` (guarded) | Three object stages | 1.4 µs | 2.2 µs (slower) |
| `pipelines.php --stock-helpers --container` | Class-string middleware | 5.6 µs | 4.3 µs |
| | Parameterized middleware | 6.3 µs | 4.8 µs |
| `events.php` (guarded) | Class listener | 1.9 µs | 2.2 µs (slower) |
| `events.php --stock-helpers --container` | Class listener | 1.9 µs | 1.4 µs |
| `serializers.php` (`data.plain`) | Scalar DTO | 3.9 µs | 2.0 µs |
| | Array DTO | 4.6 µs | 2.7 µs |
| | Changed-registry fallback | 3.9 µs | 5.9 µs (slower) |
| `serializers.php --native` | Nested DTO | 5.1 µs | 7.3 µs (slower) |
| `serializers.php --scope` | Nested DTO | 5.3 µs | 6.4 µs (slower) |
| `helpers.php` | `app()` | 92 ns | 84 ns |
| | Parameterized `app()` | 775 ns | 724 ns |
| `config.php --stock-helpers` | Dotted repository read | 308 ns | 107 ns |
| | `DB::raw` | 954 ns | 695 ns |
| `models.php` (JIT off) | Scalar, JSON and collection casts | 1,705–2,087 ns | 637–1,033 ns |
| | Datetime cast | 3,905 ns | 2,822 ns |
| | Traditional accessor | 737 ns | 520 ns |
| | Changed-cast fallback | 1,703 ns | 2,033 ns (slower) |

Guarded (default) mode is often slower than native because of its per-call checks; the `--stock-helpers` contract is where most gains come from. The `eloquent` pass's guarded forwarding can also be slightly slower than native, so it isn't a default recommendation. `guarded-dispatch.php` compares Elide's own strategies: with 16 receiver classes, a `match` found the last class in 112 ns against 434 ns for a linear chain, but with three classes the chain was faster, so `match` is only used from four distinct classes.

## Development

```sh
composer install
composer validate --strict
composer lint
composer test
composer test:distribution
```

Tests use independently written synthetic applications and public Laravel APIs, never private code, traces or credentials. The distribution check needs the PHP zip extension; it archives the package and installs it into temporary production-only consumers, ignoring your global Composer configuration. See [architecture](architecture.md), [contributing](../CONTRIBUTING.md) and [security](../SECURITY.md).
