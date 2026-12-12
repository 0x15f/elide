# Experimental installed-package integration

The bounded baseline passed all three supported pairs in
[remote run 49012715229](https://github.com/0x15f/elide/actions/runs/49012715229)
at `d55ddf58220c3934e876d1b30be38e329de90560`. The
[tracked matrix](../../compatibility/installed-integration.json) records exact
reports, positive/fallback counters and limits. This is application-fixture
evidence, not complete stable-release or all-Laravel conformance.

The implementation lives in `tools/installed-integration/` and
`.github/workflows/installed-integration.yml`. The workflow covers PHP
8.5/Laravel 12.77.0, PHP 8.5/Laravel 13.46.0 and PHP 8.6/Laravel 13.46.0.
It runs on relevant main pushes, pull requests and manual dispatch.

## Package mode

The only implemented mode is `pinned-candidate-archive`: Composer archives the
reviewed clean checkout and installs that exact ZIP in an official
`laravel/laravel` Composer-dist application scaffold. It does not substitute a
VCS Composer repository or load the development checkout/vendor tree. Archive
production-file inventory must exactly match checkout `src`, `bin` and
`composer.json`; installed production-file hashes must match the archive.

This proves the installed candidate archive path, **not** availability or
correctness of an officially published Elide Packagist distribution.
`published-dist` mode is explicitly deferred and not accepted by this runner.
The scaffold's resolved stable version and source reference are recorded; an
exact scaffold version can be supplied with `--skeleton-version`. Framework
versions and source commits are fixed by the three-pair policy in `run.py`.

Run in a fresh output directory outside the checkout:

```sh
python3 tools/installed-integration/run.py \
  --package-root "$PWD" \
  --output-dir /private/tmp/elide-installed-php85-laravel13-reviewed \
  --php /opt/homebrew/opt/php@8.5/bin/php \
  --composer /private/tmp/elide-composer-php85.phar \
  --package-mode pinned-candidate-archive \
  --php-version 8.5 \
  --framework-version 13.46.0
```

Composer is always invoked through the requested PHP executable, avoiding its
host shebang/runtime. Use a Composer phar/PHP script compatible with PHP 8.5+.
The output directory must be fresh and outside the checkout. Dependencies,
HOME, environment, app key, SQLite file and the scaffold are isolated there;
the package checkout and its vendor directory are not modified.

## Independent correctness gates

1. Native and **uninstrumented production** probes run in separate PHP
   processes. Full behavior transcripts must match, with installed-package
   identity and generated artifact ownership checked. This result is retained
   even if diagnostic preparation later fails.
2. A separately compiled diagnostic artifact is instrumented in place.
   Original/derived file hashes and manifest hashes are retained; full artifact
   verification still runs. The production artifact must remain byte-for-byte
   unchanged. Diagnostic/native behavior must match independently.
3. Six fixed counter families must show actual specialized branch invocation
   after all guards: DI construction, method injection, pure graphs, facades,
   middleware Pipeline and route parameter dependency plans. The route counter
   does not establish action-body specialization. Separate mutation/runtime controls
   must exercise their named native fallback branches. Boot/mutation activity
   cannot credit eligibility. Constructor override values must remain live;
   compiled construction may support those overrides. Runtime-only Root classes
   supply the actual DI fallback control. Method rebind and graph callback
   controls must stop their corresponding positive branch counters.

Validation currently has behavior parity coverage only; no generated validator
branch is claimed. `assertions-design.md` describes the fixture contract and
`instrumentation-spec.md` describes the diagnostic AST selectors. Unsupported
required selectors fail closed; method entry or class loading cannot replace
a missing optimized-path counter.

## Evidence and limits

`report.json` records source/scaffold/framework identities, archive and
installed-file hashes, lockfile/resolved dependency versions, actual runtime,
commands, process outcomes, behavior, phase counters, original/derived artifact
hashes and separate production/diagnostic gates. Failed commands, spawn errors
and timeouts retain terminal metadata. Private logs remain local; only
path-redacted public logs and the report are uploaded by the workflow.

The candidate is not performance evidence, all-Laravel conformance, a real
FPM/Octane/queue-worker deployment check, or proof of session/CSRF, real database
transactions, external queue drivers, config/route caches, actual PHP preload
or overlapping coroutine safety. FormRequest authorization does not establish
authentication guard/policy compatibility, and this fixture does not establish
optimized event/listener execution. Proposals to cover those gaps are future
work rather than evidence from this candidate. It intentionally uses a small controlled
application fixture. Every new selector protocol needs actual generated-artifact
execution on all supported pairs before its claims can be broadened.

`test_evidence.py` contains Python-only negative-gate regression tests for
missing optimized counters, fallback-only execution, incorrect package/runtime
identity, changed production bytes and omitted archive source files. Subprocess
spawning is forbidden inside those tests. The workflow runs them before PHP
installation. The baseline cases passed in the recorded run; newly added
protocol and extension cases await their own remote execution.

Follow-up gates remain explicit: genuine authentication/policies/FormRequest
validation, model binding and contextual attributes; events and real SyncQueue
ordering/mutations/failure recovery; and the server, cache, database/security
limits in the [stable release checklist](../../compatibility/release-gates.md).
These are future extensions, not passing claims from this baseline fixture.

Two bounded opt-in follow-ups passed all three supported pairs in
[run 49016796339](https://github.com/0x15f/elide/actions/runs/49016796339).
Their [separate retained matrix](../../compatibility/installed-extensions.json)
preserves the initial baseline evidence:

```sh
python3 tools/installed-integration/run.py ... --extensions security events-jobs cached-boot
```

The [security/controller](extensions/security/README.md) and
[events/synchronous jobs](extensions/events-jobs/README.md) gates reuse the
newly created consumer application, isolated environment and durable logger.
They start only after both baseline gates pass. An immutable
`baseline-report.json` is saved before either extension; extension failures
retain that baseline and any completed production comparison separately.
Successful extension transcripts stay private, with public hash/size markers
and aggregate comparison reports. Error output uses normal path redaction for
diagnosis. The workflow never uploads private logs. The
[cached boot/provider](extensions/cached-boot/README.md) extension runs afterward
in a separate copied consumer. Its current three-pair proof covers authoritative
autoload, real config/route caches and one discovered eager/deferred fixture
provider package across native/eager/lazy/diagnostic modes; controller accepted
and fallback counts are `2/1`. It preserves the original consumer and permits
only the synthetic package and reviewed Composer autoload metadata changes.

Historical and current evidence
-------------------------------

The retained baseline and extension matrices remain immutable historical proofs.
Their source inventories are checked against exact recorded commit blobs, so
later production changes do not erase earlier observations. They do not certify
later source or a prepared release VERSION.

`compatibility/current-proof.json` is the separate current release pointer. The
strict publish validator requires exact current production inventory across all
three independent producers, including explicit installed `controllers.lazy`
cold declarations, owned first resolution, unchanged production artifacts,
functional parity, and new diagnostic positive/fallback counters. Native and
production runs must have empty diagnostic counters. Repository CI evidence must
retain the exact public repository, workflow, event, commit and successful runtime
jobs. Upstream current evidence must include the original results, process logs,
JUnit and activation files: their digests are checked and case-level comparisons
are reconstructed with the upstream comparator. Compact historical summaries
alone cannot make this pointer current. Importing original artifact bodies still
requires the normal privacy review.

This gate runs at release publication. Historical validation runs independently
of consumer producers so stale evidence cannot prevent a fresh run. Real daemon
and asynchronous worker lifecycle, database transaction semantics, arbitrary
provider packages, sessions and deployment switching remain separate open gates.

Large original upstream members may be retained as deterministic gzip files.
Each descriptor explicitly records the codec, stored digest/size and exact
original digest/size. Validation checks stored bytes first, permits at most
64 MiB per member and 256 MiB per report, decodes in memory with an output bound,
and rejects truncation, trailing bytes or extra gzip members before reconstructing
the original case evidence. No decompressed raw files are created in the tree.
