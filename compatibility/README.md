# Compatibility evidence map

`map.json` tracks bounded transformation coverage, native fallback boundaries,
runtime pairs, test files and evidence provenance. `schema.json` describes its
format. It does not assert that every Laravel feature is optimized or that an
unexecuted upstream suite passes.

The [stable release gates](release-gates.md) track the remaining combined
application, deployment and integration evidence. Elide remains an alpha until
the gates applicable to its declared support scope are verified.

The [option matrix](options/) separates the two default candidates from the 31 experimental options. It links each option to its evidence and remaining work. Replay the exact [release scenario matrix](../tools/stable/) independently of the broader compiler checks.

Run the following from the repository root.

```sh
php tools/compatibility.php validate
php tools/compatibility.php report
php tools/compatibility.php report --json
```

Validation checks the schema, registered test inventory, all configured compiler
passes, exact-source successful CI provenance and evidence paths. Upstream
summaries are hash-pinned; validation also checks production-source hashes,
native/Elide test identity, paired outcomes, generated activation and invocation
counters. The Markdown
report links tests relative to this directory. JSON output preserves the full
machine-readable map.

`exercised_compiled` means the cited repository tests exercise eligible generated
behavior. `exercised_native_fallback` means they exercise guarded/native behavior
at the stated boundary. These labels describe the bounded cases represented by
the cited tests; they are not coverage percentages or universal feature claims.
Artifact safety and profiling instrumentation have separate categories.
`unverified` identifies a surface without the claimed execution evidence;
`excluded` identifies an explicit scope exclusion. Upstream
`paired_no_new_failures` means both modes ran the same selected test IDs without
introduced failures/errors. It does not mean all tests passed: shared baseline
failures/errors remain recorded. Generated definitions being loaded, generated
helpers being invoked and native fallback being exercised are reported
separately for each applicable feature.

Repository test evidence is distinct from upstream Laravel test execution and
from benchmarks. There are 133 Composer `test` invocations, including one
application benchmark smoke command: 132 synthetic test invocations reference
110 distinct scripts. Distribution is checked separately. These counts are
derived and checked against `composer.json`, rather than presented as 133
distinct tests or assertions.

Update the map when a pass, supported pair, test registration or boundary
changes. An exercised feature needs registered tests and successful repository
CI evidence for `source_revision`. Keep native behavior and unverified areas
visible when broadening a claim. The map retains the five original local
summaries and adds instrumented full-suite and uninstrumented production
selected-suite CI evidence for every supported pair, including actual PHP 8.6.
Shared baseline failures/errors, whole-class skips, warnings and assertion
count differences remain visible. Fully provisioned execution of skipped
external-service cases remains a separate gate.
The validator reserves an unqualified upstream `passed` status: paired results
are reported with their narrower outcome. Adding a runner or CI job alone
does not establish upstream compatibility.

The completed [CI run](https://github.com/0x15f/elide/actions/runs/49004415023)
used Elide `91e635731870d8b5850c072361750aa8811f24f0`. Every imported report
records all 108 source-file hashes for that historical commit. Current source
support requires the separate exact-source proof gate.
Exact job IDs, artifact IDs, actual runtime, dependency-lock hash and resolved
dependency versions are retained in the sanitized exports. Raw downloaded
artifacts remain outside the repository.

| Actual runtime / framework | Full cases per mode | Full shared skips / native warnings | Production selected cases per mode | Production baseline |
| --- | ---: | ---: | ---: | --- |
| PHP 8.5.13 / Laravel 12.77.0 | 13,919 | 684 / 3 | 3,885 | 20 shared routing errors, one skip/warning |
| PHP 8.5.13 / Laravel 13.46.0 | 17,192 | 901 / 3 | 4,428 | No errors/failures; one skip/warning |
| PHP 8.6.0 / Laravel 13.46.0 | 17,192 | 901 / 5 | 4,428 | No errors/failures; one skip/warning |

All three full-suite native/Elide process pairs exited zero with no errors or
failures, and all six differential comparisons detected no introduced
failures/errors. This does not erase their skips or warnings. Production
selected Laravel 12 retains the native routing errors and nonzero exits.
Instrumentation counted builtin validation fast-path successes of 59/72/72
and native fallback returns of 3,841/4,345/4,345 across the three full runs.
Uninstrumented production runs establish parity without claiming helper
invocation counts. Constructors, method graphs, Pipeline and Facade
optimization remain distinct from the bounded generated helpers exercised by
these empty application fixtures.

The separate [installed application matrix](installed-integration.json) now
records a bounded application-owned fixture in an official Laravel scaffold.
[Run 49012715229](https://github.com/0x15f/elide/actions/runs/49012715229)
passed all three pairs at `d55ddf58220c3934e876d1b30be38e329de90560` using an
installed candidate Composer archive. Native behavior matched an untouched
production artifact and, independently, a diagnostic artifact. All 110 package
production files matched that archive and its historical source. Reports and
132 public command logs retain exact hashes, runtime, dependencies, job and
artifact provenance; independent privacy review cleared their exact bytes.

Each pair recorded these eligible / separate fallback counts:

| Generated work | Eligible | Fallback |
| --- | ---: | ---: |
| Root construction | 6 | 2 |
| Method injection | 1 | 1 |
| Exact pure GraphRoot success | 1 | 1 |
| Literal facade dispatch | 7 | 1 |
| Literal Pipeline handle | 4 | 1 |
| Controller dependency plan | 4 | 1 |

The controlled request sequence was `200, 422, 403, 500, 200`, with scoped
identities `1..5`. Positive counters exclude boot and later mutation phases;
fallback counters are not credited as optimization. Controller counts establish
dependency metadata specialization, not action-body rewriting. Manual 403/422
controls do not establish authentication or FormRequest integration. Real
workers, cached boot, database/security and optional-backend gates remain open.
This archive result also does not claim a published Packagist distribution test.

Validate the linked matrix and every retained public log with:

```sh
python3 tools/installed-integration/validate_results.py
```

The separate [installed extension matrix](installed-extensions.json) passed
all three pairs in [run 49016796339](https://github.com/0x15f/elide/actions/runs/49016796339)
at `d493fdaba584fb04df81396855816da825f1e03c`. It preserves the initial matrix
and its 135 files. Another 258 privacy-reviewed files retain the new reports,
immutable baseline snapshots and 252 public logs. Successful extension
transcripts remain private; public stdout markers record their hashes/sizes.

The security/controller fixture exercised real request guards, policies,
FormRequest callbacks, DB-free implicit model binding and contextual attributes:
15 requests per pair produced seven 200, two 401, three 403, one 404 and two
422 responses. Untouched production and diagnostic behavior independently
matched native behavior. Actual controller dependency counters were secure
`2`, submit `2`, attributed `3`, with one separate runtime-controller fallback.
These counts do not claim optimized authentication or validation bodies.

The events/jobs fixture independently matched native behavior and recorded
actual interface, loaded queue-policy and job-trait counts `2/8/4`. It covered
real synchronous queue serialization, listener order, live rebinding,
enqueue-intent metadata, failure and recovery. Each extension retained original
and derived diagnostic hashes with normal verification, while baseline
snapshots, production artifacts and dependency locks remained unchanged.

Explicit guard/scope resets are part of this small fixture's contract. General
security completeness, login/session/CSRF, real database transactions and
after-commit delivery, cached boot and real daemon/async workers remain separate
gates. Neither extension is performance evidence. Validate its exact source,
reports, immutable snapshots, counters and every public log with:

```sh
python3 tools/installed-integration/validate_extensions.py
```

Historical evidence and current source are separate. Retained reports and their
logs are validated against production file bytes from their recorded Git commit;
these read-only Git objects are evidence provenance, not Composer repositories.
Current test registration is checked against the current `composer.json`.

### Current compiler evidence

See the [version-specific release proofs](release-proofs/) for the prepared alpha.5 build. The development evidence below covers its pre-versioning source. On a prepared release, `current-proof.json` points to the matching versioned evidence.

The [development proof](proof-history/0a7cbc8.json) binds the 134 production files from
[0a7cbc8](https://github.com/0x15f/elide/commit/0a7cbc8cb3a50ee45583b406433e9c68d504712f)
to [repository tests](https://github.com/0x15f/elide/actions/runs/49079339510),
[installed applications](installed-current-0a7cbc8.json) and
[upstream tests](https://github.com/0x15f/elide/actions/runs/49079338639).
These results cover
unreleased artifact format 97. The version string alone cannot identify this build.

| PHP | Laravel | Full tests per arm | Skips per arm | Full failures and errors | Selected routing errors per arm |
| --- | --- | ---: | ---: | ---: | ---: |
| 8.5.13 | 12.77.0 | 13,919 | 684 | 0 | 20 |
| 8.5.13 | 13.46.0 | 17,192 | 901 | 0 | 0 |
| 8.6.0 | 13.46.0 | 17,192 | 901 | 0 | 0 |

The full runs use instrumentation. The separate selected runs exercise production
artifacts without counters. On Laravel 12, native and compiled selected routing
runs both exited with errors. The [selected comparison](../tools/upstream-tests/results/ci49079338639-php8.5-laravel12-production-selected.json)
retains every shared failure. A [separate order diagnostic](../docs/experiments/laravel12-routing-order.md) reproduces all 20 errors in both arms when the routing tests run first. Skips, warnings and assertion counts remain in the
reports. Passing the comparison means no additional failing cases were observed.

The [installed application run](https://github.com/0x15f/elide/actions/runs/49079339715)
compares native and compiled responses, including validation errors, exceptions
and recovery. A separate diagnostic build verifies eligible and fallback execution
for constructors, method calls, graphs, facades, pipelines and controllers.
It also checks lazy controllers and cached application boot. These checks do
not establish that every generated optimization executed.

The [installed release scenarios](../tools/stable/) also exercised the exact CLI defaults, two browser sessions, SQLite savepoints and a separate queue worker on all three pairs. The default profile leaves constructor resolution native without the stock helper contract. Its separate diagnostic exercised callback decisions and both facade lookup paths.

Format 97 requires a unique class or trait declaration in the reflected file before specializing a method or a default value. Use a clean build and restart long-lived workers. The [facade regression replay](facade-alias/) demonstrates why formats 95 and 96 are unsuitable. The [Octane checks](../benchmarks/octane/defaults/) compare the service itself, including when a response body looks correct.

Format 95 added a guarded UTC conversion for immutable Carbon dates under the experimental models option. The installed counters do not measure that branch. The [local comparison](../benchmarks/octane/utc-screen/) isolates the runtime change on Swoole. Composer archives also exclude Git metadata and environment files.

Format 94 narrows two shortcuts. Facades with deprecated accessors or a declared return type other than string or nullable string use native root resolution. The container checks that its callback probes use PHP builtins. Rebuild artifacts when changing formats, including during a rollback.

### Retained evidence

The [format 95 record](proof-history/26517c5.json) and [format 96 tests](https://github.com/0x15f/elide/actions/runs/49079147976) predate the complete trait alias regression suite.

The [format 94 record](proof-history/fd37cc5.json) covers the facade and callback guard changes before the UTC optimization.

The [format 91 record](proof-history/0caaa9c.json) identifies the compiler used for the [Octane HTTP results](../docs/experiments/octane-ed51ad4.md) and [deployment test](../docs/experiments/octane-switch.md). The [format 92 record](proof-history/a7e952c.json) identifies the compiler used for [automatic recycling](../benchmarks/octane/recycle.md). The [format 93 record](proof-history/37445a6.json) identifies the production source for the [Linux confirmation](../docs/experiments/linux-confirmation-3eb78bb.md) and [Octane comparison](../docs/experiments/octane-30a8a4f.md). These measurements remain specific to that compiler.

[The f7426a9 bundle](proof-history/f7426a9.json) and
[the prepared alpha.3 bundle](proof-history/77ff46c.json) retain immutable source,
CI, report and original-byte provenance separately from the current pointer.
Large original members use deterministic gzip with stored and original hashes
and sizes. A later production change, including VERSION, requires a proof refresh
before publication. Independent consumers can still run while a pointer is stale.
This bounded compatibility evidence is separate from official published-package
availability, broad Laravel conformance and performance claims.

```sh
python3 tools/installed-integration/validate_current_proof.py
```

The [MAIN d891a12 installed matrix](installed-current-d891a12.json) adds bounded
cached bootstrap and provider lifecycle evidence from
[run 49031443524](https://github.com/0x15f/elide/actions/runs/49031443524). All three
pairs used authoritative Composer classmaps, real config/route caches, real
`bootstrap/app.php`, and a public synthetic package with discovered eager and
deferred providers. Native, untouched eager production, untouched lazy production
and separately instrumented lazy behavior matched. Exactly two accepted
controller branches and one static-action fallback executed in each diagnostic
run; production counters remained empty. Caches, production artifacts, the
original consumer and unrelated installed package bytes stayed frozen.

Provider discovery/deferred lifecycle is native Laravel behavior in this fixture;
this does not claim compiled provider bodies or arbitrary-provider conformance.
Real daemon/async workers, sessions, database transactions, preload and deployment
switching remain open. This is functional evidence and makes no HTTP speed claim.
