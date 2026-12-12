# Elide 60% confirmation, attempt 2

**The preregistered socket throughput target failed again.** Socket geometric
mean improvement was 60.050933%, but the conservative lower bound was
**59.393232%**, below the required 60%. The separate kernel target passed.
An independent audit validated all 80 workers, response counts, ordering, runtime
flags, startup checks and frozen source identity, and recomputed both bounds.

Candidate: [893d6e09889161ab84707775c3f917afde18e5ca](https://github.com/0x15f/elide/commit/893d6e09889161ab84707775c3f917afde18e5ca),
compiler 0.1.0-alpha.2, artifact format 82. The
[locked attempt plan](elide-60-confirmation-893d6e0-plan.md) was committed in
[5bfb242](https://github.com/0x15f/elide/commit/5bfb242) before timing.
[All eight exact-source supported CI combinations passed](https://github.com/0x15f/elide/actions/runs/48962200749).
This attempt uses the existing stock configuration and unchanged public synthetic
application. [Attempt 1](elide-60-attempt1.md) remains a failed socket confirmation.
Neither attempt is pooled, relabeled or replaced by the other. The
[general protocol](elide-60-plan.md) and [exploration](elide-60-exploration.md)
remain separate from confirmation.

## Results

| Stage | Paired geometric mean | Conservative lower bound | Required lower bound | Result |
| --- | ---: | ---: | ---: | --- |
| Real socket HTTP | 1.6005093262 (+60.050933%) | 1.5939323160 (+59.393232%) | 1.60 | **Fail** |
| In-process HTTP kernel | 1.7223495024 (+72.234950%) | 1.7109810802 (+71.098108%) | 1.60 | Pass |

Socket misses the acceptance threshold by 0.606768 percentage points. A mean over
60% does not satisfy the lower-bound criterion. Each stage completed its fixed
20 alternating native/stock and stock/native pairs in fresh workers, without
reruns, exclusions or optional stopping. All **1,520,000** measured responses/cycles
passed verification: 800,000 socket requests and 720,000 kernel cycles. Both stderr
files were empty. All workers had OPcache and tracing JIT active; all stock workers
passed activation/readiness and frozen-source checks.

| Median across workers | Native | Stock |
| --- | ---: | ---: |
| Socket throughput, requests/s | 3,518.49 | 5,636.69 |
| Socket p50 latency, µs | 1,854.0 | 1,072.5 |
| Socket p95 latency, µs | 3,841.5 | 2,186.0 |
| Socket p99 latency, µs | 4,064.5 | 2,400.0 |
| Kernel throughput, cycles/s | 3,962.54 | 6,839.82 |
| Kernel p50 latency, µs | 247.2500 | 144.0000 |
| Kernel p95 latency, µs | 267.5840 | 154.5835 |
| Kernel p99 latency, µs | 323.2705 | 179.8750 |

Ratios use paired log samples, rather than ratios of worker medians. Bounds use
sample standard deviation with denominator 19 and the preregistered critical
values 1.96 (socket) and 1.7291328 (kernel).

## Startup and memory costs

Untimed kernel worker metrics show startup and memory costs alongside the warm
throughput improvement. The socket harness does not report these metrics; they
must not be presented as socket startup or memory results.

| Kernel worker median | Native | Stock |
| --- | ---: | ---: |
| Setup, ms | 30.571 | 61.978 |
| Activation, ms | 0.000125 | 26.938 |
| Cold request, ms | 103.989 | 107.670 |
| Cold start, ms | 134.887 | 168.418 |
| PHP peak memory, MiB | 12.000 | 14.000 |
| Process peak RSS, MiB | 59.352 | 63.398 |
| OPcache memory, MiB | 27.895 | 29.959 |

Setup, activation and cold request are separately recorded; their medians need
not sum to median cold start.

## Evidence and provenance

Host: Apple M1 Pro, 16 GiB RAM, macOS 15.6; PHP 8.4.7 arm64 and Laravel 13.46.0.
Both modes use the same executable and public dependencies. Runner-recorded kernel
execution: 2026-12-12 10:25:34.778199–10:28:47.855754 UTC; socket execution:
10:28:47.857306–10:32:23.995740 UTC. Startup-only harness patches preserve the
application, payload, timed loops, response verification and statistics.

| Verbatim raw evidence | SHA-256 |
| --- | --- |
| [Kernel JSON](results/elide-60-attempt2-893d6e0-kernel-php84-laravel13.json) | 325894c6140f19cdab7bfd99513adc7739dc2d4a9176d9bbb0df1d979c6b5761 |
| [Socket JSON](results/elide-60-attempt2-893d6e0-socket-php84-laravel13.json) | e883deaa70e778d59a5dff834e854cff69c86a551300ba1371789d8ffef6a2cc |
| [Ready manifest](results/elide-60-attempt2-893d6e0-ready.json) | 34234e8981f8c089219cafbfa917fb28e4821f596ad097d29fc95c95c7a28e16 |
| [Sequential runner](results/elide-60-attempt2-893d6e0-run.py) | 4f555b1573f0c574219b6c729e2a0155699c6e5f5abb97cfd41fdd3ac92fb462 |

Supporting evidence:

- [Independent audit](results/elide-60-attempt2-893d6e0-independent-audit.json) and [auditor script](results/elide-60-attempt2-893d6e0-independent-audit.py) recompute acceptance independently.
- [Pre-run source proof](results/elide-60-attempt2-893d6e0-head-source-proof.json) and [post-run source proof](results/elide-60-attempt2-893d6e0-independent-source-postproof.json) establish 295 unchanged frozen input hashes and 237 Git source checks.
- [Independent prestart bundle audit](results/elide-60-attempt2-893d6e0-independent-prestart-bundle-audit.json) and [final prestart audit](results/elide-60-attempt2-893d6e0-independent-final-prestart-audit.json).
- [Startup readiness](results/elide-60-attempt2-893d6e0-startup-readiness.json), [execution record](results/elide-60-attempt2-893d6e0-execution.json) and [runner summary](results/elide-60-attempt2-893d6e0-summary.json).
- [Helper proof](results/elide-60-attempt2-893d6e0-helper-proof.json) and [proof script](results/elide-60-attempt2-893d6e0-helper-proof.php) record all 37 lowercase fully qualified helper literals and the generated validator hash.
- [Kernel startup patch](results/elide-60-attempt2-893d6e0-application.php.startup.patch) and [socket startup patch](results/elide-60-attempt2-893d6e0-http.php.startup.patch).
- [Historical measurement dependency lock](results/elide-60-attempt1-d936ad0-dependencies.composer.lock), SHA-256 df62f37036ec4afccb5bcda205e4a4b56f53241489aaf7c4998061a2ac80d506, is byte-identical to attempt 1 and records all 86 public OSS production/development packages and references. Its content-hash is stale after the PHP constraint edit; retain its exact measurement bytes, rather than treating it as the current project installation lock.
- [Evidence manifest](results/elide-60-attempt2-893d6e0-evidence-manifest.json) records original and public hashes. All copies are verbatim and passed a privacy/credential scan; no path-only redaction was needed. The loader bridge body is withheld because it contains an absolute home path; its identifying hash remains in the ready manifest.

## Scope

The real socket measurement includes TCP and HTTP transport plus complete kernel
handle/terminate/scoped reset work. Client response verification is outside timing.
Concurrency is eight, with serial kernel execution in a custom single persistent
PHP worker over real loopback HTTP/1.1. The fixture exercises DI, controllers,
middleware, validation, jobs and events, without database or external service I/O.
In-process kernel timing excludes network transport. The difference between kernel
and socket results illustrates the cost of transport and other included work;
the two measurements cannot be substituted for one another. These host/workload
results establish no universal Laravel, PHP-FPM or Octane performance claim.
