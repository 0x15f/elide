# Diagnostic selector policy — private, unexecuted candidate

`instrument.php APP_ROOT .elide-instrumented` modifies only a separately
compiled diagnostic artifact. It rejects normal production output and the
immutable activation contract. Its original manifest is retained beside the
artifact; original and derived file hashes and the derived manifest hash are
reported. Normal artifact verification remains enabled. The production
`.elide-production` artifact must never be rewritten or loaded in the same PHP
process as the diagnostic artifact.

This script has been reviewed as source only. No generated artifact has yet
been produced and no PHP syntax check, installation or test has been run.
Missing selectors fail closed. Static selector discovery is not runtime
activation evidence: the runner must additionally observe positive eligible
phase counts and the complete native/production/diagnostic behavior comparison.

| Counter | Exact counted work | What does not qualify |
| --- | --- | --- |
| `constructor:App\ElideProbe\Root` | Direct fixture `new Root` statement in generated construction code after accepted guards and argument preparation | Entering `build`, loading `BuildsServices`, compiling a diagnostic, or reaching a fallback |
| `method:methodProbe` | Literal `methodProbe` invocation in generated `CallsServices`, after guards and registration checks | Generic `call`, a rebound closure, or helper entry |
| `facade:value` | Literal `value` arm in the generated Facade match, restricted to `ProbeFacade` | Cold/warm root lookup alone, generic magic entry, or default dynamic dispatch |
| `pipeline:handle` | Literal fixture `$pipe->handle` true arm or the complete direct empty-argument branch, after exact class/definition/pipeline guards | `carry`/`then` entry, a dynamic `$pipe->{$this->method}` call, or framework-only middleware |
| `route:show` | Successful final parameter return for `ProbeController::show` in generated controller dependency resolution after its policy/definition guards | Loading the SDK controller overlay, native dispatch or a different controller; this counter specifically proves dependency metadata specialization, not route action-body optimization |
| `graph:succeeded` | Final nonnull object return in the pure helper containing `new GraphRoot`, after pure-graph preflight and object creation | Ordinary graph factory success, another root, helper entry or a null fallback |

Fallback counters are separate. `di:fallback` is restricted to runtime fixture
classes passed to native `parent::build`. Method fallback is restricted to
fixture callback classes. Facade fallback is restricted to `ProbeFacade`'s
default dynamic arm. Pipeline fallback is restricted to fixture objects using
the original dynamic method arm. Controller fallback is restricted to fixture
controllers. Pure-graph fallback counts null returns from the exact GraphRoot
pure helper. Counters are reset after boot and between named phases; unrelated
startup and later mutation counts cannot satisfy a positive gate.

Expression-arm instrumentation uses an inline counter ternary, preserving a
single original value expression evaluation and its original invocation frame.
The small fixture returns values, never references. This is deliberately not a
general reference-transparency claim. The counters add state and overhead and
must never be used as benchmark evidence. Uninstrumented production behavior
parity is required independently, even if diagnostic execution fails.

Before integrating this candidate into the repository:

1. Review all generated source sites on PHP 8.5/Laravel 12, PHP 8.5/Laravel 13,
   and PHP 8.6/Laravel 13. Run PHP syntax checks after the benchmark CPU slot is
   released. Preserve any unsupported protocol failure rather than reducing a
   required feature to fallback-only success.
2. Run the installed archive consumer with no workspace autoload path. Confirm
   generated Application and explicit dispatcher binding, both SDK overlay
   ownership and actual site counters. Record dependency/source/runtime hashes.
3. Require native versus untouched production parity first, then native versus
   diagnostic parity and the distinct eligible/fallback counters. Retain each
   completed gate even if a later diagnostic phase fails.
4. Keep external database/CSRF/session, real server/daemon lifecycle, deployment
   cache/preload and concurrency coverage outside this fixture's claims.
