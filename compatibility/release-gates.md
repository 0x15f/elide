# Stable release gates

Elide remains an alpha. This checklist tracks release evidence separately from
the feature-level [compatibility map](README.md). A green upstream test run or a
throughput result does not close an application-integration gate.

| Gate | Current evidence | Remaining work |
| --- | --- | --- |
| Supported runtime pairs | Repository CI and paired upstream runs cover PHP 8.5 / Laravel 12, PHP 8.5 / Laravel 13, and PHP 8.6 / Laravel 13. | Keep exact runtime, dependency and source provenance current; retain skips, warnings and shared failures. |
| Installed application with optimized execution | The [bounded installed matrix](installed-integration.json) passed all three pairs at `d55ddf5`: installed candidate archive, native/untouched-production parity, independent diagnostic parity, six actual specialized paths and separate fallbacks; manual failure/recovery statuses and fresh scopes matched. | This baseline gate has evidence for its small controlled fixture. Retain it on changes; extend application coverage before broadening the support scope. Published distribution availability remains a separate check. |
| Combined cached production boot | Installed scaffold tests cover optimized Composer autoload, package discovery and explicit generated dispatcher binding. | Add authoritative autoload, config/route caches, deferred providers and live mutations together in the installed application. |
| Worker lifecycle and deployment | Artifact identity and release safety tests exist; the official benchmark exercises Octane request traffic. | For each claimed server mode, test actual worker resets, scoped state, callback/binding/facade mutation, exceptions and recovery. Verify release switching and worker draining without mixed artifacts. A manually reset kernel loop is insufficient. |
| Database and security integrations | Bounded model/validation tests and the official database benchmark exist. | Provision actual transaction/after-commit, auth/policy, session/CSRF and failure-recovery cases before claiming those integrations. Manual 403/422 responses do not establish auth or FormRequest coverage. |
| Optional transformations | The map records bounded tests and fallback boundaries. | State stable versus experimental status per opt-in; require combined integration evidence before broadening support claims. |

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
