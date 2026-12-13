# Stable release gates

Elide remains an alpha. This checklist tracks release evidence separately from
the feature-level [compatibility map](README.md). A green upstream test run or a
throughput result does not close an application-integration gate.

| Gate | Current evidence | Remaining work |
| --- | --- | --- |
| Supported runtime pairs | [Format 93 CI and paired upstream runs](README.md#current-compiler-evidence) cover PHP 8.5 / Laravel 12, PHP 8.5 / Laravel 13, and PHP 8.6 / Laravel 13. | Keep exact runtime, dependency and source provenance current; retain skips, warnings and shared failures. |
| Installed application with optimized execution | The [format 93 candidate matrix](installed-current-37445a6.json) passed all three pairs at `37445a6` (the [initial baseline](installed-integration.json) remains historical): installed candidate archive, native/untouched-production parity, independent diagnostic parity, six actual specialized paths and separate fallbacks; manual failure/recovery statuses and fresh scopes matched. | This baseline gate has evidence for its small controlled fixture. Retain it on changes; extend application coverage before broadening the support scope. Published distribution availability remains a separate check. |
| Combined cached production boot | The [format 93 matrix](installed-current-37445a6.json) passed all three pairs with real cached bootstrap, authoritative autoload, config/route caches, discovered eager/deferred fixture providers and live binding mutations across native/eager/lazy/diagnostic modes; route accepted/fallback counts were `2/1`. | This closes the bounded public fixture gate. Arbitrary providers, preload and sessions need separate evidence. Provider lifecycle parity does not claim compiled provider bodies. |
| Worker lifecycle and deployment | Format 91 [Octane lifecycle checks](../docs/experiments/octane-lifecycle.md) passed on Swoole 6.3.1 and OpenSwoole 26.11.1. Eight HTTP workers handled 96 sequential requests including scope resets, facade swaps, rebinding, callback order, 24 handled exceptions and recovery. [Coordinated release switches](../docs/experiments/octane-switch.md) on both extensions kept in-flight cold autoloads on the original release and drained four workers after completion. [Format 92 recycling](../benchmarks/octane/recycle.md) verified eight automatic replacements after handled exceptions across native and compiled workers. | Verify same-worker concurrency, in-place reloads and signals during active requests. |
| Database and security integrations | The [format 93 candidate matrix](installed-current-37445a6.json) and [historical extension matrix](installed-extensions.json) passed real request guards, policies, FormRequest callbacks, DB-free implicit binding and contextual attributes on all three pairs; 15 native/production/diagnostic requests per pair matched. | General security, login/session/CSRF, real database transactions/after-commit and external drivers remain unverified. Explicit guard/scope resets are part of this fixture's contract, not automatic daemon reset evidence. |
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

## Performance and source identity

The [format 93 Linux confirmation](../docs/experiments/linux-confirmation-3eb78bb.md)
passed both 60% lower bounds on the original synthetic workload. The
[Octane comparison](../docs/experiments/octane-30a8a4f.md) against installed Rawdog
measured gains of 15.22% on Swoole and 14.69% on OpenSwoole. The
[optional helper migration](../benchmarks/octane/bridge/) passed separate live checks.

The [previous Linux confirmation](../docs/experiments/linux-confirmation-4fb6ba9.md)
missed the 60% target on both lower bounds. The [later HTTP comparison](../benchmarks/stock-screen/)
measured a 10.56% improvement for format 93 over that Elide build. It used no native Laravel
arm and cannot establish the target. The earlier [synthetic result](../docs/experiments/elide-60-attempt3.md)
met its scoped target on different hardware. The
[official Laravel steady workload](../docs/experiments/official-laravel-steady-alpha2.md)
established no throughput improvement. These experiments have separate workloads
and do not close the functional gates above.

[`current-proof.json`](current-proof.json) tracks the production inventory.
The evidence for `37445a6` covers all three runtime pairs at format 93, including
installed lazy first use. Historical successes describe their recorded commits.
Any production or VERSION change requires fresh evidence before publication.
