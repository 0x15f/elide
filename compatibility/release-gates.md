# Stable release gates

Elide remains an alpha. This checklist tracks release evidence separately from
the feature-level [compatibility map](README.md). A green upstream test run or a
throughput result does not close an application-integration gate.

| Gate | Current evidence | Remaining work |
| --- | --- | --- |
| Supported runtime pairs | [Format 97 CI and paired upstream runs](README.md#current-compiler-evidence) cover PHP 8.5 / Laravel 12, PHP 8.5 / Laravel 13, and PHP 8.6 / Laravel 13. | Keep exact runtime, dependency and source provenance current; retain skips, warnings and shared failures. |
| Installed application with optimized execution | The [format 97 candidate matrix](installed-current-0a7cbc8.json) passed all three pairs at `0a7cbc8` (the [initial baseline](installed-integration.json) remains historical): installed candidate archive, native/untouched-production parity, independent diagnostic parity, six actual specialized paths and separate fallbacks; manual failure/recovery statuses and fresh scopes matched. | This baseline gate has evidence for its small controlled fixture. Retain it on changes; extend application coverage before broadening the support scope. Published distribution availability remains a separate check. |
| Combined cached production boot | The [format 97 matrix](installed-current-0a7cbc8.json) passed all three pairs with real cached bootstrap, authoritative autoload, config/route caches, discovered eager/deferred fixture providers and live binding mutations across native/eager/lazy/diagnostic modes; route accepted/fallback counts were `2/1`. | This closes the bounded public fixture gate. Arbitrary providers, preload and sessions need separate evidence. Provider lifecycle parity does not claim compiled provider bodies. |
| Worker lifecycle and deployment | Format 91 [Octane lifecycle checks](../docs/experiments/octane-lifecycle.md) passed on Swoole 6.3.1 and OpenSwoole 26.11.1. Eight HTTP workers handled 96 sequential requests including scope resets, facade swaps, rebinding, callback order, 24 handled exceptions and recovery. [Coordinated release switches](../docs/experiments/octane-switch.md) on both extensions kept in-flight cold autoloads on the original release and drained four workers after completion. [Format 92 recycling](../benchmarks/octane/recycle.md) verified eight automatic replacements after handled exceptions across native and compiled workers. | Format 94 passed [four in-flight reloads](../benchmarks/octane/reload/) on Swoole and OpenSwoole. Format 95 passed [upgrade and rollback](../tools/upgrade-rehearsal/format95/) on all three runtime pairs. Concurrent coroutines, forced termination and uninterrupted service under load remain unverified. |
| Database and security integrations | The [format 97 candidate matrix](installed-current-0a7cbc8.json) and [historical extension matrix](installed-extensions.json) passed real request guards, policies, FormRequest callbacks, DB-free implicit binding and contextual attributes on all three pairs; 15 native/production/diagnostic requests per pair matched. | The [web and transaction scenarios](../tools/stable/) cover login, logout, CSRF, two encrypted cookie jars, session rotation, SQLite savepoints and after-commit behavior. External drivers and persistent session stores remain unverified. Explicit guard/scope resets are part of this fixture's contract, not automatic daemon reset evidence. |
| Synchronous events and jobs | The extension matrix passed actual SyncQueue serialization, listener order, live rebinding, enqueue intent, failure and recovery, with actual event-interface/queue-policy/job-trait counts `2/8/4`. Baseline snapshots, production artifacts and locks stayed unchanged. | The [asynchronous SQLite check](../tools/stable/queue/) verified worker retries, failure, recovery, live method binding and fresh scopes. Other transports, delayed retries, signals, hard timeouts and multiple consumers need separate evidence. |
| Optional transformations | The map records bounded tests and fallback boundaries. Installed `controllers.lazy` passed cold visibility, owned first use, full-source identity, production parity and diagnostic accepted/fallback paths on all three pairs. | The [option matrix](options/) lists two stable candidates and 31 experimental options. Expand coverage before promoting additional options. |

The installed-application gate must distinguish generated classes being loaded,
optimized branches actually executing, and native fallbacks. Counter insertion
belongs only in a separate diagnostic artifact with original/derived hashes and
normal artifact verification. It must not alter the production artifact used for
the independent behavior comparison.

Coroutine overlap, preload and external drivers need
their own evidence before support is claimed. Their absence must remain visible;
passing synchronous fixtures cannot establish those modes.

## Facade ownership regression in alpha.4 and development formats 95 and 96

The [isolated replay](facade-alias/) reproduces both failure cases on the published alpha.4 source and verifies the correction. A trait method aliased as `getFacadeAccessor` can share its source lines with an unrelated accessor. The compiler can then select the wrong service key for a warm facade. This affects the default profile. Format 96 fixed the single-file case but missed a duplicate class declaration in a separate trait file. Keep both development formats out of production. On alpha.4, disable the facade and manager passes before rebuilding, including during rollback. Format 97 checks the owning file and unique declaration, including nested traits. Rebuild every artifact and restart workers before switching. The successful rehearsals below cover their listed cases and predate this regression test.

## Alpha.5 release proposal

The [alpha.5 proof](release-proofs/) belongs to the prepared package. The [six fresh Composer installations](../tools/upgrade-rehearsal/alpha5/) reproduced both errors on alpha.4 and confirmed the correction with alpha.5 defaults on Laravel 12 and 13. The original PR snapshot and the independent rehearsal have identical Git trees. Preparing the release changes the compiler version, so the release workflow verifies a matching set of records before proposing the updated pointers. The development checkout keeps its own proof.

## Candidate scope and untagged rehearsal

The proposed first release covers the CLI defaults only. Keep `container` and `facades` enabled, with no intrinsics. The [option matrix](options/) lists the other 17 passes and 14 intrinsics as experimental. This scope excludes coroutine overlap, preload, forced termination, external queue and session drivers and uninterrupted deployments under load. The shared routing errors remain visible in the reports.

The untagged `1.0.0-rc.1` rehearsal at `17e1052` consumed 37 changesets from `0a7cbc8`. Only the compiler version changed in the production inventory. The [repository and differential audit](../tools/stable/results/rehearsal-17e1052.json) records 48,303 full-suite cases per arm across three runtime pairs. Both selected Laravel 12 arms still had 20 errors. The [installed scenarios](../tools/stable/) passed on all three pairs.

- [CLI defaults on Octane](../benchmarks/octane/defaults/) checked both trait aliases on Swoole and OpenSwoole. Both arms retained Rawdog.
- [Experimental profile on Octane](../docs/experiments/octane-lifecycle-17e1052.md) verified 96 sequential requests across eight workers. Both extensions recovered after handled exceptions.
- [Upgrade and rollback](../tools/upgrade-rehearsal/candidates/) tested the published alpha.4 against the exact rehearsal. All three pairs rejected mixed artifacts in both directions and retained the original worker's release during a switch.

Run `python3 -B tools/stable/replay_candidate.py` from a full checkout with PHP 8.5, installed development dependencies and Python 3.10+. This replays the stored checks and reconstructs a temporary candidate locally. It verifies the compact CI audit against a pinned digest. The original hosted suites require separate executions.

## Before publication

1. Review the proposed defaults and the outstanding limits above. The version label is reserved for testing. Publication requires a separate decision.
2. Use the reviewed source and version together. Repeat version-specific checks for a changed version, production inventory or release record. The automated alpha release PR and this rehearsal are separate builds.
3. Install into a new release directory, regenerate artifacts, drain and replace long-lived workers and verify the running release. Roll back by switching to the complete previous tree and replacing workers. Never mix compiler and artifact versions.

The [previous rehearsal](../tools/stable/results/rehearsal-23b0c4a.json) passed its original checks before the two alias probes were added. Keep that result historical.

## Performance and source identity

The [alpha.5 defaults comparison](../benchmarks/octane/default-http/) showed no throughput improvement over native Laravel with Rawdog. Both arms kept Rawdog installed. Treat the separate gains below as opt-in profile results.

The [client and worker CPU diagnostic](../benchmarks/transport-cost/cpu/) also sets a practical limit on throughput claims. On a separate Linux runner the client alone used 23.74 µs per transport-only completion against a 19.42 µs budget for 25×. All six blocks exceeded their paired budgets. This observation depends on the machine and client.

Format 97 includes the format 94 default guards and a [guarded date conversion](../benchmarks/octane/utc-screen/) under experimental models. The earlier synthetic result covers format 93. The format 97 Octane comparison uses experimental passes and measures the unversioned development build.

The [25× feasibility diagnostic](../benchmarks/transport-cost/) measured 34.42 µs per completion for the reduced transport control against a 25.38 µs budget. Both reduced controls exceeded the budget in every Linux block. The diagnostic omits application work and cannot establish a compiler gain or a hard ceiling. Keep performance targets separate from release correctness.


The [format 93 Linux confirmation](../docs/experiments/linux-confirmation-3eb78bb.md)
passed both 60% lower bounds on the original synthetic workload. The
[format 97 Octane comparison](../docs/experiments/octane-0a7cbc8.md) against installed Rawdog
measured gains of 12.22% on Swoole and 13.40% on OpenSwoole. The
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
The evidence for `0a7cbc8` covers all three runtime pairs at format 97, including
installed lazy first use. Historical successes describe their recorded commits.
Any production or VERSION change requires fresh evidence before publication.
