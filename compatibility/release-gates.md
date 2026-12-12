# Stable release gates

Elide remains an alpha. This checklist tracks release evidence separately from
the feature-level [compatibility map](README.md). A green upstream test run or a
throughput result does not close an application-integration gate.

| Gate | Current evidence | Remaining work |
| --- | --- | --- |
| Supported runtime pairs | Repository CI and paired upstream runs cover PHP 8.5 / Laravel 12, PHP 8.5 / Laravel 13, and PHP 8.6 / Laravel 13. | Keep exact runtime, dependency and source provenance current; retain skips, warnings and shared failures. |
| Installed application with optimized execution | The [fresh prepared alpha.3 matrix](installed-current-77ff46c.json) passed all three pairs at `77ff46c` (the [initial baseline](installed-integration.json) remains historical): installed candidate archive, native/untouched-production parity, independent diagnostic parity, six actual specialized paths and separate fallbacks; manual failure/recovery statuses and fresh scopes matched. | This baseline gate has evidence for its small controlled fixture. Retain it on changes; extend application coverage before broadening the support scope. Published distribution availability remains a separate check. |
| Combined cached production boot | The [MAIN d891a12 matrix](installed-current-d891a12.json) passed all three pairs with real cached bootstrap, authoritative autoload, config/route caches, discovered eager/deferred fixture providers and live binding mutations across native/eager/lazy/diagnostic modes; route accepted/fallback counts were `2/1`. | This closes the bounded public fixture gate. Arbitrary providers, preload, sessions and deployment switching need separate evidence; provider lifecycle parity does not claim compiled provider bodies. |
| Worker lifecycle and deployment | Artifact identity and release safety tests exist; the official benchmark exercises Octane request traffic. | For each claimed server mode, test actual worker resets, scoped state, callback/binding/facade mutation, exceptions and recovery. Verify release switching and worker draining without mixed artifacts. A manually reset kernel loop is insufficient. |
| Database and security integrations | The [fresh prepared alpha.3 matrix](installed-current-77ff46c.json) and [historical extension matrix](installed-extensions.json) passed real request guards, policies, FormRequest callbacks, DB-free implicit binding and contextual attributes on all three pairs; 15 native/production/diagnostic requests per pair matched. | General security, login/session/CSRF, real database transactions/after-commit and external drivers remain unverified. Explicit guard/scope resets are part of this fixture's contract, not automatic daemon reset evidence. |
| Synchronous events and jobs | The extension matrix passed actual SyncQueue serialization, listener order, live rebinding, enqueue intent, failure and recovery, with actual event-interface/queue-policy/job-trait counts `2/8/4`. Baseline snapshots, production artifacts and locks stayed unchanged. | Real asynchronous transports, daemon workers, retries/timeouts/signals and transactional after-commit behavior need separate evidence. |
| Optional transformations | The map records bounded tests and fallback boundaries. Installed `controllers.lazy` passed cold visibility, owned first use, full-source identity, production parity and diagnostic accepted/fallback paths on all three pairs. | State stable versus experimental status per opt-in; require combined integration evidence before broadening support claims. |

The installed-application gate must distinguish generated classes being loaded,
optimized branches actually executing, and native fallbacks. Counter insertion
belongs only in a separate diagnostic artifact with original/derived hashes and
normal artifact verification. It must not alter the production artifact used for
the independent behavior comparison.

Real asynchronous workers, coroutine overlap, preload and external drivers need
their own evidence before support is claimed. Their absence must remain visible;
passing synchronous fixtures cannot establish those modes.

Performance evidence is tracked independently: the
[synthetic confirmation](../docs/experiments/elide-60-attempt3.md) met its scoped
60% target, while the
[official Laravel steady workload](../docs/experiments/official-laravel-steady-alpha2.md)
established no throughput improvement. Neither result closes the functional
gates above.

Current production proof is tracked separately in
[`current-proof.json`](current-proof.json). Fresh three-pair repository, installed
and reconstructed upstream evidence matches exact prepared alpha.3 / FORMAT 83
source `77ff46c`. This closes the bounded source-refresh and installed lazy first-use
gates; the remaining stable-release rows above retain their stated limits.
Historical successes continue to describe their recorded source commits. Any
later production or VERSION change requires current proof before publication.
