# Elide 60% confirmation, attempt 3: PHP 8.5

**The preregistered socket throughput target passed on this workload and runtime.** Stock Elide's paired geometric mean throughput ratio was **1.6993070155** (+69.930702%), with a conservative lower bound of **1.6439625497** (+64.396255%), above the required 1.60. The separate kernel target also passed. An independent audit recomputed the results from every raw sample and validated the fixed design, correctness and source identity.

Candidate: [`b4b856e0b25af097574bff109642efd5220554df`](https://github.com/0x15f/elide/commit/b4b856e0b25af097574bff109642efd5220554df), compiler 0.1.0-alpha.2, artifact format 82. The [locked attempt plan](elide-60-confirmation-b4b856e-php85-plan.md) was committed in [`292cebc`](https://github.com/0x15f/elide/commit/292cebc) before timing. [Exact-source CI passed](https://github.com/0x15f/elide/actions/runs/48999346985): PHP 8.5 / Laravel 12, PHP 8.5 / Laravel 13 and PHP 8.6 / Laravel 13. This measurement uses PHP **8.5.13 arm64** and Laravel **13.46.0**; both modes use the same PHP executable and public dependencies.

The published [alpha.2 tag](https://github.com/0x15f/elide/releases/tag/v0.1.0-alpha.2) points to `3f99156d3a6e47edd0acbfb06f3b88b0ccbc7020`. Its 108 source entries, CLI and Composer metadata are byte-identical to the measured candidate. All three supported combinations passed [merged-release CI](https://github.com/0x15f/elide/actions/runs/49001723468), followed by the successful [publication workflow](https://github.com/0x15f/elide/actions/runs/49002122867). Subsequent report and documentation changes do not alter the measured compiler.

## Results

| Stage | Paired geometric mean stock/native | Conservative lower bound | Required lower bound | Result |
| --- | ---: | ---: | ---: | --- |
| Real loopback socket HTTP | 1.6993070155 (+69.930702%) | 1.6439625497 (+64.396255%) | 1.60 | **Pass** |
| In-process HTTP kernel | 1.7257674774 (+72.576748%) | 1.6184499525 (+61.844995%) | 1.60 | Pass |

The following are medians across the 20 workers or processes in each mode. Latency entries are medians of each worker's percentile, not pooled request percentiles. The ratio of median throughputs is a different statistic from the paired geometric mean above and does not determine acceptance.

| Median worker/process metric | Native Laravel | Stock Elide |
| --- | ---: | ---: |
| Socket throughput, requests/s | 3,499.883 | 5,937.182 |
| Socket p50 latency, µs | 1,836.5 | 1,106.0 |
| Socket p95 latency, µs | 3,989.0 | 2,371.0 |
| Socket p99 latency, µs | 5,430.5 | 2,954.0 |
| Kernel throughput, cycles/s | 3,754.749 | 6,143.433 |
| Kernel p50 latency, µs | 239.229 | 139.438 |
| Kernel p95 latency, µs | 376.938 | 249.792 |
| Kernel p99 latency, µs | 627.709 | 476.917 |

## Fixed methodology and audit

Each stage ran once with 20 pairs / 40 fresh processes or workers, alternating native/stock and stock/native. The kernel stage used 1,024 warmup cycles and 18,000 measured cycles per process (720,000 total). Socket workers used 1,024 internal warmups plus 256 network warmups, followed by 20,000 measured requests each at concurrency eight (800,000 total). Kernel ran before socket; both completed with exit zero and empty stderr. No samples were excluded, rerun, pooled with exploration or stopped early. All **1,520,000 measured responses/cycles** passed verification.

Socket timing uses client wall clock, including TCP, HTTP transfer, complete kernel handle/terminate and scoped reset; response verification is outside timing. The synthetic workload and verification cover response/status/scope/job/event results. The kernel stage has no network. Both use OPcache CLI enabled, file update protection zero, tracing JIT and a 64 MiB JIT buffer.

For each paired log ratio `x = log(stock throughput / native throughput)`, the geometric mean is `exp(mean(x))`. With 20 pairs and sample standard deviation using denominator 19, the locked lower-bound calculation is `exp(mean(x) - c * sd(x) / sqrt(20))`, with `c = 1.96` for socket and `c = 1.7291328` for kernel. The required socket lower bound is 1.60; a point estimate above 1.60 or legacy 1.30 acceptance alone would not pass. Socket pair ratios ranged from 1.514688 to 1.989867; kernel ratios ranged from 1.144036 to 2.693140. All pairs remain included.

The [independent audit](results/elide-60-attempt3-b4b856e-independent-audit.json), derived from raw samples rather than the author's summary, confirmed all 315 frozen inputs unchanged, all 237 Git blob files exact, all 37 helper names reparsed as the same lowercase full-name literals, all 80 runtime/readiness checks, order/counts, response hashes, elapsed-time throughput and both statistical results. Stock startup checks cover constructor, method, graph and callback readiness, five validation paths, eight method targets and frozen source owners. The two retained startup-only harness patches preserve application work, payload, timed loops, verification and statistics.

## Startup and memory costs

These are kernel worker medians; the socket harness does not report startup or memory metrics. The warm throughput gain carries higher startup and memory costs.

| Kernel worker median | Native Laravel | Stock Elide |
| --- | ---: | ---: |
| Setup, ms | 34.915 | 72.494 |
| Activation, ms | 0.0000415 | 35.374 |
| Cold request, ms | 124.619 | 127.632 |
| Cold start, ms | 161.257 | 199.949 |
| PHP peak memory, MiB | 12.000 | 14.000 |
| Process peak RSS, MiB | 58.742 | 63.156 |
| OPcache memory, MiB | 27.933 | 30.032 |

Setup, activation and cold request are separately recorded; their medians need not sum to median cold start. Raw samples retain the unrounded metrics, including DI timings.

## Retained failures and scope

[Attempt 1](elide-60-attempt1.md) remains a failed socket confirmation: geometric mean 1.6142288075, lower bound 1.5979584597. [Attempt 2](elide-60-attempt2.md) remains a failed socket confirmation: geometric mean 1.6005093262, lower bound 1.5939323160. Both used PHP 8.4.7 and contribute no samples here. Attempt 3 preregistered a distinct candidate/runtime before formal timing; the experimental validation compiled-rule cache and middleware sort cache are excluded.

This result **does not isolate a PHP upgrade as the cause of improvement over earlier attempts**. Candidate/runtime selection and separate host executions differ across attempts; each attempt's native and stock modes use the same PHP. The supported conclusion is the within-attempt stock/native comparison on PHP 8.5.13.

Scope is the public synthetic workload on a custom single persistent PHP worker over real loopback TCP/HTTP/1.1, with serial kernel execution and no database or external service work. This establishes neither FPM nor Octane performance, nor a universal application speedup. Supported CI combinations establish tested compatibility, not benchmark results on other runtimes.

## Evidence and provenance

Host: Apple M1 Pro, 16 GiB RAM, macOS 15.6. PHP reports arm64 although shell uname reports x86_64. The PHP executable SHA-256 is `7a80c99086627f94965e2e9dc73d0d0d8538e5826f36bb1aa568d4f053758416`.

Runner-recorded UTC execution: kernel **2026-12-12 16:57:43.996668–17:01:19.715599**; socket **17:01:19.723307–17:04:56.488919**. Socket worker timestamps span **17:01:24.137496–17:04:56.446514 UTC**. The independent audit completed at **17:05:26.334592 UTC**. Runner stage timestamps and worker timestamps measure different boundaries.

| Evidence | SHA-256 of retained original bytes |
| --- | --- |
| [Kernel raw JSON](results/elide-60-attempt3-b4b856e-kernel-php85-laravel13.json) | `4f23201d01696864fe333754148f94c1ab01ffbe59279b2862218ea65fac121e` |
| [Socket raw JSON](results/elide-60-attempt3-b4b856e-socket-php85-laravel13.json) | `efdda10d2447657b3af5369b37a565c7a20736357197849e4311ceef08353471` |
| [Ready manifest](results/elide-60-attempt3-b4b856e-ready.json) | `88a7cd35730d2dacf8b3e9a8cfc19640e0ba4d8519976e813e7ccff0a1e1675d` |
| [Sequential runner](results/elide-60-attempt3-b4b856e-run.py) | `e62fc2c7c0628099f1cd2743ae4404b4f2bf98fc5284acf3efdb2ae48f1e4be7` |
| Locked attempt plan | `6f5d0c580378020bc82f6d1617b7d2216221565b3c751e30e9a6e87312797e7d` |
| [Independent auditor script](results/elide-60-attempt3-b4b856e-independent-audit.py) | `7d57b4d2f242927cb8b250dfd3cda3232fb6eaba87016b6c256c49991b5604be` |

Additional evidence: [execution record](results/elide-60-attempt3-b4b856e-execution.json), [source postproof](results/elide-60-attempt3-b4b856e-independent-source-postproof.json), [head source proof](results/elide-60-attempt3-b4b856e-head-source-proof.json), [helper proof](results/elide-60-attempt3-b4b856e-helper-proof.json), [exact-source CI record](results/elide-60-attempt3-b4b856e-ci-exact-source.json), [kernel startup patch](results/elide-60-attempt3-b4b856e-application.php.startup.patch) and [socket startup patch](results/elide-60-attempt3-b4b856e-http.php.startup.patch). The [general protocol](elide-60-plan.md) and [exploration record](elide-60-exploration.md) remain separate.

The original execution bundle is `/private/tmp/elide-formal-php85-b4b856e-draft`; its preparation-era directory name does not make this an exploratory run. Published evidence files are verbatim originals. The [evidence manifest](results/elide-60-attempt3-b4b856e-evidence-manifest.json) records every published hash and the hashes of two withheld files: the private-path loader bridge and an empty failed CI response. The successful exact-source CI record is included. No source bytes were redacted. The [historical dependency lock](results/elide-60-attempt3-b4b856e-dependencies.composer.lock) records all 86 public packages; its content hash predates the PHP constraint change. It is measurement evidence, not the current installation lock.
