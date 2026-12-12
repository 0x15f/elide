# Preregistered synthetic confirmation: alpha.3 original stock, attempt 2

**New complete attempt, prepared before its timing; outcomes unknown.** This preregisters one new execution of each original confirmation stage for candidate [`77ff46ca68cc47af91559aa1fbcc01bdce8b68a2`](https://github.com/0x15f/elide/commit/77ff46ca68cc47af91559aa1fbcc01bdce8b68a2), version **0.1.0-alpha.3**, artifact **FORMAT 83**. Timing may start only after this plan is committed, an independent design/source review passes and root grants an isolated quiet slot with exact plan/ready hashes. Preparation is not authorization to time.

The question is whether the final alpha.3 candidate with the original stock profile independently satisfies the original **socket conservative throughput-ratio lower bound ≥1.60**, rather than transferring alpha.2's result. The comparator is native Laravel; the treatment is the original harness's `stock` configuration. **No new lazy-controller flag or treatment is enabled.** Existing flags, workload, payload, checks, timed loops, sample counts, order and statistics are unchanged.

## Identity and fixed inputs

Runtime: PHP **8.5.13 arm64**, Laravel **13.46.0**, Apple M1 Pro/16 GiB/macOS 15.6. Both modes use the same absolute PHP executable and the same independent owned dependency copy. PHP executable SHA-256: `7a80c99086627f94965e2e9dc73d0d0d8538e5826f36bb1aa568d4f053758416`. Both modes enable CLI OPcache and tracing JIT; file update protection is zero and JIT buffer is 64 MiB. Shell uname may report x86_64; PHP reports arm64.

All installed dependency package versions and source references exactly match the original attempt-3 public dependency lock, including Laravel 13.46.0 and PHP-Parser 5.10.0. Original lock bytes are retained in the owned snapshot. Candidate source is copied from exact Git blobs, not the live working tree. The snapshot contains 926 exact candidate Git blobs plus two startup-assertion-patched harnesses, for 928 tracked files total. The owned frozen tree inventories all **8,165** source/dependency inputs; no original source, dependency directory, fixture or prior result is modified. Composer resolves Elide to the owned frozen candidate root.

| Fixed identity | SHA-256 |
| --- | --- |
| Ready manifest | `97cb4ced5851f61051d34f91872e9c9699b27ccaf7f77f3f12eeede4a85bb034` |
| Guarded sequential runner | `b2781df26de2b045dd139c9a198fd11f1a75c14ed51327572bc82bd1ab13b44a` |
| Canonical kernel harness | `64191b402fea03884339b7adc457bbe321b1f942410c5d9601fa31fd21b377ef` |
| Canonical socket harness | `f650bc0e1b750b950eeeed2d6126291739d3247b8ccd9dedf12a03803d1d094d` |

Both canonical harness hashes exactly equal those in the original [attempt-3 plan](elide-60-confirmation-b4b856e-php85-plan.md). The original startup-only patches are reused with only the owned snapshot path adjusted. They assert source ownership, runtime/JIT, constructor/method/graph/callback readiness, five validation paths and eight method targets before the measured loops and report proof afterward. The ready manifest hashes the patched harnesses, both patches, full inputs, helper proof, no-clock readiness derivative, sample schema and audit script. All 37 lowercase full-name helper literals independently reparse as expected.

Two private **no-clock** functional readiness probes passed, one per mode: the same 1,024 warmup cycles and original checks, with every `hrtime` call replaced by zero and an early return before measured samples. Outputs explicitly have null elapsed time and cannot enter formal results. Normal candidate fixture preparation/compilation is separate and untimed. One initial preparation failed because `git archive` omitted export-ignored benchmark files; that owned failed preparation is retained, and a new owned snapshot was created from exact Git blobs. It produced no formal samples. All preparation outcomes remain retained.

## Prior infrastructure failure and repaired launch context

The prior alpha.3 attempt completed its kernel stage but failed before socket worker startup: the default sandbox denied `stream_socket_server` binding to loopback. It has **zero successfully started socket workers and no socket acceptance result**. All original bytes, partial outputs and the independent infrastructure classification remain retained. Kernel performance values remain **uninspected while this new attempt is selected and preregistered**. No old kernel or socket samples enter this attempt; both full stages must run anew. The launch mistake is disclosed rather than treating this as the only launch.

The sole infrastructure repair is an explicit **`require_escalated` local TCP launch** plus an untimed PHP bind-to-`127.0.0.1:0`-and-close probe. The exact probe passed in the escalated preparation context, with no clocks or benchmark samples. The guarded runner repeats it under the **same escalated process launch context before any kernel or socket measurement** and retains the result. Failure aborts before measurement; it cannot be bypassed or replaced. Default-sandbox formal launch is prohibited. The separate root START approval must pin `launch_context = require_escalated-local-loopback` as well as all prior anchors. The infrastructure check does not change either timed harness or statistical rule.

## Locked execution

Run **kernel once, then socket once**, including if the kernel statistical criterion fails. Stop only on correctness/startup/source/runtime failure or crash, retaining partial outputs. Do not inspect interim ratios or change counts, flags, candidate or workload. No optional stopping, exclusions, pooled old/exploratory samples, replacement samples or favorable reruns. Output files must not exist before launch. New fixtures and outputs use new owned paths. All other agent workloads and owned Docker containers must be stopped before root grants the quiet slot.

The following are the exact measurement arguments, with `$FROZEN` identifying the reviewed owned snapshot, not a mutable checkout:

```sh
/opt/homebrew/Cellar/php@8.5/8.5.13/bin/php -d opcache.enable_cli=1 -d opcache.file_update_protection=0 -d opcache.jit=tracing -d opcache.jit_buffer_size=64M "$FROZEN/benchmarks/application.php" --cached-graphs --requests=18000 --confirm=stock --json
/opt/homebrew/Cellar/php@8.5/8.5.13/bin/php -d opcache.enable_cli=1 -d opcache.file_update_protection=0 -d opcache.jit=tracing -d opcache.jit_buffer_size=64M "$FROZEN/benchmarks/http.php" --mode=stock --pairs=20 --requests=20000 --concurrency=8 --warmup=256
```

Launch the frozen `run.py` through the execution tool with **`sandbox_permissions=require_escalated`**, from the public repository working directory, capturing stdout/stderr to new owned files. Execute via that runner, which refuses to start without a separate root `START-APPROVAL.json` pinning the candidate, committed preregistration, current plan SHA and ready SHA. It verifies runtime/input/proof hashes and absent outputs first. The approval schema is retained for review; no approval file exists during preparation. The runner sets TMPDIR to a newly created owned execution-fixtures directory. This path change does not change workload or timed operations.

Each stage uses 20 pairs / 40 fresh processes or workers, alternating native/stock then stock/native. Kernel: 1,024 warmup cycles and 18,000 measured cycles per process, **720,000 total**. Socket: 1,024 internal warmups plus 256 network warmups, 20,000 measured requests per worker at concurrency eight, **800,000 total**. Retain raw JSON, stderr, execution timestamps, complete samples/ratios and readiness/runtime/source checks. Every response/status/scope/job/event result is checked outside the measured operation exactly as in the original harness.

## Fixed statistical rule and audit

For each pair let `x = log(stock throughput / native throughput)`, using sample standard deviation with denominator 19. Geometric mean is `exp(mean(x))`. Kernel lower is `exp(mean(x) - 1.7291328 * sd(x) / sqrt(20))`; socket conservative lower is `exp(mean(x) - 1.96 * sd(x) / sqrt(20))`.

**Require socket lower ≥1.60 plus all correctness/fixed-design checks.** Report kernel 1.60 separately. A point estimate above 1.60 or the harness's legacy 1.30 field cannot substitute for the required bound. The independent auditor recomputes both results from all 80 newly collected rows and verifies counts, alternating order, fresh process evidence, elapsed-time socket throughput, runtime flags, hashes, source ownership, helpers, checks and frozen-input identity. The auditor explicitly verifies the retained network-preflight record: exit zero, exact PASS output, empty stderr, null elapsed metrics and the approval/ready escalated context; its SHA-256 and passed checks enter both the audit and source postproof. The frozen audit script retains the original formulas; only candidate/version/path anchors, inventory counts and the new approval/preregistration binding are adapted.

Report medians separately from paired geometric means, all latency percentiles, cold/setup/activation metrics and memory costs where recorded. Publish a truthful pass or failure without rounding a failed bound into success. A correctness failure invalidates statistical acceptance; its partial raw evidence stays retained. The analyst remains blind to performance until both scheduled stages terminate.

## Historical record, scope and practical limits

[Failed attempt 1](elide-60-attempt1.md), [failed attempt 2](elide-60-attempt2.md) and the [successful alpha.2 attempt 3](elide-60-attempt3.md) remain separate and unchanged; no samples are reused. This is not an upgrade-causality experiment across those attempts: within this attempt both modes use the same PHP executable. The result will establish or fail the claim only for this candidate/profile/workload/runtime.

Scope remains the public synthetic workload on a **custom single persistent PHP worker over real loopback TCP/HTTP/1.1**, with serial kernel execution and no database/external services. It establishes neither FPM nor Octane performance, general application throughput nor a universal 60% speedup. Official database-backed steady/ramp experiments remain separate. No company application or private workload is accessed or used.

The original attempt took about seven minutes for both stages; allow roughly **8–12 minutes** for an isolated new execution and additional independent audit time. Runtime may vary; duration estimates do not permit optional stopping or extra samples. Final source proof and green exact-candidate CI remain distinct from performance acceptance. If any fixed readiness/source assumption fails, retain evidence and report the failure; do not weaken the protocol to obtain a run.
