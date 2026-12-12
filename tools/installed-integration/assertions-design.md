# Private installed integration candidate — source review only

No PHP, Composer, scaffold creation or tests have been run for this candidate.
The installer must operate only in an isolated real Laravel scaffold. Package
installation must use the actual Composer archive with no Elide development
checkout in the scaffold autoload path.

## Interface

1. `php fixture/install.php APP_ROOT` copies fixture app files and route.
2. `php fixture/prepare.php APP_ROOT production` in a fresh process.
3. `php fixture/prepare.php APP_ROOT instrumented` in another fresh process.
4. Parent-owned `instrument.php` instruments **only** `.elide-instrumented`,
   refreshes generated artifact hashes and records original/instrumented hashes.
5. `php fixture/probe.php APP_ROOT native|production|instrumented` in separate
   fresh processes. Compare the complete `behavior` object exactly across all
   three; normalize only evidence paths. Production artifacts must remain the
   unmodified generated compiler output.

The compiled configuration explicitly selects stock SDK helper namespaces for
process lifetime. Sources are only `app/ElideProbe`; other scaffold app source is
not silently transformed. Generated Application, method injection, controller
injection, facade dispatch, middleware and literal route action overlays are
requested. A separate structural GraphRoot/GraphLeaf pair requests graphs.stages and
graphs.pure; its successful-object return counter must prove actual graph
activation. A live GraphLeaf resolving callback is the invalidation control.

## Positive-only instrumentation requirements

The parent owns the AST instrumenter; do not count class loading, method entry,
accepted definition guards, manifest diagnostics or the native fallback as
optimized execution. Count only the concrete eligible expression after all
runtime guards selected it:

- `constructor:App\\ElideProbe\\Root`: a direct `new Root` in generated
  `BuildsServices.php`, after its argument/definition/policy guards.
- `method:methodProbe`: the literal call in `CallsServices.php` after method
  normalization/definition/policy/registration guards.
- `facade:value`: the literal `value` dispatch arm in generated Facade code;
  native `getFacadeRoot` or generic `__callStatic` entry is not sufficient.
- `pipeline:handle`: the literal `$pipe->handle` arm in generated Pipeline.
- `route:show`: the post-guard completed dependency-parameter plan in generated
  ControllerDispatcher for ProbeController::show. It proves optimized metadata
  resolution, not literal action-body execution.
- `graph:succeeded`: the successful nonnull GraphRoot object returned by a
  generated pure-graph factory; helper entry or a null fallback return is not
  activation evidence.

These fixture calls return ordinary values/objects, without by-reference return
contracts. An instrumenter may record the successful direct expression's value
without claiming reference/exception-frame transparency in general. Production
parity is a separate required run to detect instrumentation-only changes.

Counters are reset immediately before direct eligible, fallback, HTTP eligible,
and mutation phases. No application boot activity credits eligibility. Eligible
counts sum only the two eligible phases. Fallback counts come only from the
fallback phase. Detailed within-phase snapshots are captured under
`evidence.snapshots.{eligible,constructor-override-fallback,method-rebound-fallback,http,mutated}`.
The parent instrumenter must align its global counter store with
`$GLOBALS['__elide_integration_hits']` (or `__elide_probe_hits`; both stores are
emitted). The runner hardcodes required counter names; it must not trust a
self-declared list returned by the probe.

## Gates

- Installed compiler file resides under `APP_ROOT/vendor/0x15f/elide`.
- Production and instrumented class ownership matches their own artifact, not
  the development tree or each other's generated files.
- Every six positive counter families above increases in its eligible phase.
- Constructor override values must remain live; this does not require a zero
  optimized constructor count. RuntimeRoot is the independent native DI fallback
  control.
- Method-injection count does **not** increase across the method-rebound phase;
  the rebound result must be `['method-rebound']`.
- Request sequence must return `[200, 422, 403, 500, 200]`, preserve selected response
  headers, middleware/termination order and scoped values, and honor live
  contextual bindings, resolving callbacks and facade root swaps.
- Native/production/instrumented behavior objects match exactly. Expected
  fixture controls are independently checked by probe.php.
- Production counter stores remain empty. Instrumented artifacts retain both
  original and modified hashes and verify against modified artifact manifests.

Remaining source-review caveats: instrumentation node matching must be checked
against actual emitted files on all three pairs; no generated artifact has yet
been emitted for this private candidate. Runtime fixtures do not close real
session/CSRF, database transactions, external queues, config/route caches,
preloading or concurrent worker gates.


Independent fallback controls include runtime-evaluated RuntimeRoot,
RuntimeController::runtimeAction and RuntimeStage outside the compiled source
index; a dynamic facade method named fallbackValue; method rebinding; and
constructor overrides. The instrumenter must classify these separately using
`di:fallback`, `method:fallback`, `facade:fallback`, `pipeline:fallback`,
`route:fallback`, `graph:fallback`. If a selected SDK protocol cannot expose
one of these positive/fallback branch sites reliably, the candidate must fail
closed or narrow its declared coverage; it must not substitute a generic method
entry counter. Graph callback registration may legitimately force native
resolution; compare the value and callback trace while asserting no new graph
success in that phase.

Final runner assertion maps are `evidence.counters.eligible` and
`evidence.counters.fallback`, each a flat key-to-count object. Detailed
snapshots additionally retain the integration/probe global stores for review.

HTTP 403/422 controls are manually raised controller failures, not FormRequest
authorization or validator-optimization proof. A RuntimeException 500 is followed
by recovery. Controller trace must show fresh scoped IDs [1,2,3,4,5]. GraphRoot
is warmed once before eligible counters reset. Fixture application templates use
.php.stub extensions and install.php writes .php destination names.
