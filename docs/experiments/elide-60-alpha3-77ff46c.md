# Alpha.3 synthetic confirmation: required 60% socket target failed

**Candidate alpha.3 did not meet the preregistered socket target.** Its paired geometric mean throughput ratio was 1.6384275425 (+63.842754%), but the conservative lower bound was **1.5454794782 (+54.547948%)**, below the required 1.60. A point estimate above 1.60 does not substitute for the bound. The original correctness, source identity and arithmetic checks remain recorded, but a subsequent isolation audit found the attempt **protocol-nonconforming**. Statistical acceptance also failed. See the [additive isolation correction](#isolation-correction).

This tests [`77ff46ca68cc47af91559aa1fbcc01bdce8b68a2`](https://github.com/0x15f/elide/commit/77ff46ca68cc47af91559aa1fbcc01bdce8b68a2), compiler **0.1.0-alpha.3**, artifact **FORMAT 83**, with the **original stock profile**. No new `controllers.lazy` flag is enabled. The final [preregistered plan](elide-60-confirmation-77ff46c-alpha3-attempt2-plan.md) was committed in [`4b95681ee52a3fd58cf2914913c7bfd8d4bb7fde`](https://github.com/0x15f/elide/commit/4b95681ee52a3fd58cf2914913c7bfd8d4bb7fde) before this complete attempt. Earlier public preparation revisions remain in history; the executed plan hash is identified below.

[Exact-source repository CI](https://github.com/0x15f/elide/actions/runs/49025174998), [installed-candidate checks](https://github.com/0x15f/elide/actions/runs/49025175074) and [upstream compatibility checks](https://github.com/0x15f/elide/actions/runs/49025225673) concern this candidate. The [bounded current compatibility record](../../compatibility/current-proof.json) is separate from performance acceptance. CI and compatibility success do not establish the throughput target.

## Isolation correction

An independent read-only inspection at **2026-12-12 22:51:04 UTC** established that an older owned synthetic benchmark app and database had current running intervals beginning at **19:06:34.720016858 UTC** and **18:44:11.809939205 UTC**, respectively. Both were still running with no finished timestamp. These intervals span approval at **21:27:27 UTC** and both measurement stages at **21:27:47–21:34:42 UTC**. The preregistered plan required all owned Docker containers to be stopped; the approval recorded only a check of the newer profiling project. The attempt therefore cannot count as a fully conforming confirmation. The earlier statement that fixed-design checks passed was too broad.

The [additive correction](results/alpha3-77ff46c-confirmation/isolation-correction/correction.json), [selected container state](results/alpha3-77ff46c-confirmation/isolation-correction/selected-container-state.json) and [separate hash manifest](results/alpha3-77ff46c-confirmation/isolation-correction/manifest.json) preserve this finding without replacing original samples or audits. No magnitude or direction of interference is inferred. All 80 samples, correctness checks and reported arithmetic remain retained; there is no exclusion, pooling, replacement or favorable rerun. The statistical result below is unchanged. These observed container runs began after the historical alpha.2 confirmation ended at **17:04:56 UTC**; this evidence does not establish the same violation for alpha.2.

## Primary result: complete alpha.3 attempt 2

| Stage | Paired geometric mean stock/native | Conservative lower bound | Required lower | Result |
| --- | ---: | ---: | ---: | --- |
| Real loopback socket HTTP | 1.6384275425 (+63.842754%) | 1.5454794782 (+54.547948%) | 1.60 | **Fail** |
| In-process HTTP kernel | 1.7164522068 (+71.645221%) | 1.6443194638 (+64.431946%) | 1.60 | Numerical criterion passes; attempt protocol-nonconforming |

The socket lower bound misses the required ratio by **0.0545205218**, equivalent to **5.452052 percentage points of improvement**. All 20 socket pairs remain included, ranging from **1.1413430388 to 1.9960436657**. Kernel pair ratios range from 1.4062538271 to 2.1983468802. No outlier was removed, no pair replaced and no favorable rerun performed after this statistical failure.

Each stage completed its fixed 20 pairs / 40 fresh processes or workers, alternating native/stock then stock/native. All **1,520,000 measured responses/cycles** passed the original verification: 720,000 kernel cycles and 800,000 socket responses. Both stages exited zero with empty stderr. All 80 samples and every pair/ratio are preserved in the [complete kernel raw JSON](results/alpha3-77ff46c-confirmation/attempt2/kernel.json), [socket raw JSON](results/alpha3-77ff46c-confirmation/attempt2/socket.json), [independent audit](results/alpha3-77ff46c-confirmation/attempt2/independent-audit.json) and [independent direct recomputation](results/alpha3-77ff46c-confirmation/attempt2/independent-direct-recompute.json).

| Median across workers/processes | Native | Stock |
| --- | ---: | ---: |
| Socket throughput, requests/s | 3,911.528 | 6,598.967 |
| Socket p50 / p95 / p99 latency, µs | 1,749.5 / 3,565.5 / 3,891.5 | 1,029.5 / 2,088.0 / 2,301.0 |
| Kernel throughput, cycles/s | 4,039.895 | 6,596.421 |
| Kernel p50 / p95 / p99 latency, µs | 238.313 / 277.292 / 459.812 | 135.417 / 160.563 / 308.271 |

These are medians of process metrics, including medians of each process's percentile. They are not pooled request percentiles. The ratio of median throughputs is different from the paired geometric mean and cannot determine acceptance.

## Unchanged design and costs

Both modes used PHP **8.5.13 arm64**, Laravel **13.46.0**, the same executable and public dependencies, on an Apple M1 Pro with 16 GiB RAM and macOS 15.6. CLI OPcache was enabled, file update protection zero, tracing JIT enabled and JIT buffer 64 MiB. The owned full dependency copy matched the original alpha.2 attempt-3 lock's package versions and source references. The canonical kernel/socket harnesses were byte-identical to that protocol; only startup-proof paths were adjusted for new owned snapshots.

Kernel processes used 1,024 warmup cycles and 18,000 measured cycles. Socket workers used 1,024 internal plus 256 network warmups, then 20,000 measured requests at concurrency eight. Socket timing includes TCP, HTTP transfer, complete kernel handle/terminate and scoped reset; verification is outside timing. The synthetic payload/status/scope/job/event checks remain unchanged.

For every pair `x = log(stock throughput / native throughput)`, the geometric mean is `exp(mean(x))`. With sample standard deviation denominator 19, the lower bound is `exp(mean(x) - c × sd(x) / sqrt(20))`: `c = 1.96` for socket and `c = 1.7291328` for kernel. The required socket lower bound is 1.60, regardless of the harness's legacy 1.30 fields. No samples are pooled across stages or attempts.

| Kernel worker median cost | Native | Stock |
| --- | ---: | ---: |
| Setup, ms | 34.609 | 68.577 |
| Activation, ms | 0.000042 | 34.793 |
| Cold request, ms | 120.042 | 128.539 |
| Cold start, ms | 155.630 | 199.387 |
| PHP peak memory, MiB | 12.000 | 14.000 |
| Peak RSS, MiB | 58.586 | 63.070 |
| OPcache memory, MiB | 27.924 | 30.002 |

These costs are reported by the kernel harness, not socket startup/memory measurements. Separately computed medians need not sum to median cold start. Higher warm throughput carries higher recorded startup and memory costs in this profile.

## Prior alpha.3 infrastructure failure remains separate

The first alpha.3 execution completed its kernel stage, but socket worker startup failed when the default sandbox denied binding `127.0.0.1:0`. The runner stopped with the partial evidence retained. **No socket worker successfully started, no socket confirmation completed and no HTTP acceptance claim exists for that attempt.** Launching without the required local-TCP escalation was an infrastructure mistake.

Before selecting and locking the complete attempt, the first kernel's performance remained blind. Its raw bytes were hashed without parsing at the infrastructure classification step. Only **after attempt 2 completed** did an independent auditor inspect that first kernel's numerical results. Its separate descriptive record contains 40 rows / 20 pairs: geometric mean **1.6919521645**, lower **1.6329174898**. Those values are not acceptance for an incomplete confirmation and are never pooled with attempt 2.

The prior [kernel raw JSON](results/alpha3-77ff46c-confirmation/attempt1-infrastructure-failed/kernel.json), all partial socket/status/stderr evidence, [opaque infrastructure classification](results/alpha3-77ff46c-confirmation/attempt1-infrastructure-failed/independent-infrastructure-classification.json), [original failure hash record](results/alpha3-77ff46c-confirmation/attempt1-infrastructure-failed/INFRASTRUCTURE-FAILURE.json) and [later descriptive audit](results/alpha3-77ff46c-confirmation/attempt1-infrastructure-failed/independent-invalid-kernel-only-record.json) remain distinct. Original private-path-bearing partial evidence is represented by clearly labeled path-only derivatives with original hashes and lengths in the manifest; it is not represented as unchanged original bytes.

Attempt 2 was separately preregistered and ran both stages anew. The sole infrastructure repair was an explicitly escalated local-TCP launch and a successful untimed bind-and-close preflight under the **same runner launch context before any measurement**. The audit independently checked this record's exact PASS output, exit zero, empty stderr, null timing and approval context. Neither historical kernel samples nor preparation probes entered the result. Earlier failed source preparation and public plan/anchor revisions also remain retained.

## Provenance and interpretation

The independent audit confirmed all **8,165 frozen inputs**, **926 exact candidate Git blobs plus two startup-only modified harnesses**, all 37 helper literals, 80 runtime/readiness checks, alternating order, fixed counts, response hashes and statistics. It verified the plan/ready/start approval anchors and the new same-context network preflight. The complete attempt ran kernel **2026-12-12 21:27:47.967920–21:31:24.843550 UTC**, then socket **21:31:24.850126–21:34:42.069548 UTC**. The independent audit completed at **21:35:56.713897 UTC**. Socket worker timestamps cover 21:31:28.609554–21:34:42.027003 UTC, distinct from runner stage boundaries.

| Original retained evidence | SHA-256 |
| --- | --- |
| Complete kernel JSON | `5577d1640452dfa7f8271e1496331437ca0e3cd6c41e5e41a1acec1867fe7387` |
| Complete socket JSON | `39c2a45b48cf14e8302042e69aed0c5d88034365739de8d3a6fe55f35047dbac` |
| Executed final preregistered plan | `e5b5b9e1da57f4275bbfa0103ef2b7e4f9c4395bde7c57a718621c366161d363` |
| Ready manifest | `97cb4ced5851f61051d34f91872e9c9699b27ccaf7f77f3f12eeede4a85bb034` |
| Guarded runner | `b2781df26de2b045dd139c9a198fd11f1a75c14ed51327572bc82bd1ab13b44a` |
| Independent audit | `c6ed2e375d8a1a35456fbca0cfd78230d30829443790164720ea1acf95c9d9ce` |
| Independent source postproof | `9eaf05a496b7f1356334c7b7fe09208fd919c15227f6c23897814f6316435db2` |
| Prior infrastructure-failed kernel | `e11a8842daadf33273236ca26e19d76314cf09ecf8abf8c7591985fbb4f8a7d8` |

The [evidence manifest](results/alpha3-77ff46c-confirmation/evidence-manifest.json) maps every exported original or path-only derivative to original byte lengths and hashes. No company application, private workload, dependency source tree or generated application source body is distributed in this evidence set. Source-like proof/runner derivatives are labeled provenance artifacts, not claimed to be executable exact originals when paths changed.

The [historical alpha.2 successful confirmation](elide-60-attempt3.md) remains unchanged and applies to its recorded source/profile/runtime. This alpha.3 result does not retroactively invalidate that record, and that pass cannot be transferred to alpha.3. This is not a PHP-upgrade causality experiment: both modes within each attempt use the same PHP.

Scope remains a custom single persistent PHP worker over real loopback HTTP/1.1 with a synthetic workload, no database/external services and serial kernel execution. It is not FPM, Octane, general production capacity or a universal speedup claim. The required alpha.3 socket target remains unmet; further optimization requires a new candidate and separately locked confirmation, not favorable reruns of this failed candidate.
