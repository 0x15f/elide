# Fixed exploratory component kernel comparison

**No component demonstrated a performance gain.** This run isolates three compiler changes from source `b22d5a3d059727b68c17a447927f4b8db9cd2a40` against released Elide alpha.4 source `e799701a4302d696768024b88521693a0abcafbc`. It compares Elide variants, not native Laravel. It is an **in-process HTTP kernel diagnostic**, not real socket HTTP throughput, a formal confirmation, acceptance of the 60% target, or a universal application result. Do not multiply these ratios by results from another run.

| Isolated component | Paired geometric mean baseline/component | Descriptive familywise one-sided 95% lower | Finding |
| --- | ---: | ---: | --- |
| DI only | 0.9516560736× | 0.8251340483× | No demonstrated gain |
| Validation only | 1.0253166562× | 0.8489034377× | No demonstrated gain |
| Pipeline only | 0.9424867142× | 0.7826022278× | No demonstrated gain |

These lower bounds are all below 1. Point estimates neither establish a winner nor prove a regression. The three comparisons reuse baseline samples and are correlated. The plan fixed Bonferroni one-sided t(7) summaries across three comparisons before timing; the critical probability is `1 - 0.05/3`, with critical value `2.6418596704980404`. An independent numeric integration of the t(7) density reproduced the critical value. These remain descriptive summaries, not a formal acceptance rule.

## Fixed design and correctness

The plan fixed eight blocks of four fresh PHP workers, using Williams orders `ADPV`, `DVAP`, `VPDA`, `PAVD`, repeated twice. Every arm occupies each position twice; every directed neighboring pair occurs twice. A is the alpha.4 baseline, D adds only DI live-instance specialization, V only stock validation-helper specialization, and P only direct pipeline arguments. All other production bytes remain baseline Git blobs. The [component manifest](harness/component-source-manifest.json) lists exact overrides; [prepared.json](prepared.json) retains full source, dependency, fixture and artifact hashes.

Each of the 32 workers executed one cold cycle, 1,024 warmup cycles and 5,000 measured cycles. All **160,000 measured cycles**, **32,768 warmup cycles** and **32 cold cycles** passed the canonical response/scope-reset checks. All 32 response hashes matched. Every integer cycle sample, stdout and stderr is retained in [raw/](raw/). No sample, block or arm was excluded, replaced, pooled or retried. The third and fourth blocks contain large shared-baseline-relative swings; all remain included and no cause or interference magnitude is inferred.

The unchanged profile enabled container, methods, controllers, routes, pipelines, events, jobs, validators and graphs, with `framework.stock-helpers` and `http.middleware`. Graph stages, pure graphs and cached graph flags were not enabled. The actual runtime was PHP 8.5.13, Laravel 13.46.0, arm64, CLI OPcache, tracing JIT with 64 MiB buffer and update protection 0. The worker asserts runtime flags and actual JIT activation. The timed cycle is byte-identical to the original independent canonical synthetic worker, SHA-256 `c7aa8e1162f124039aa14f93543816515264132733d1d86e2d89b73e418b85a5`.

The four SDKs contain 110, 113, 111 and 111 production files respectively. All 7,236 vendor files per arm and the dependency lock are byte-identical. Dependency storage uses hardlinks; every byte is checked before and after execution, without claiming filesystem immutability. All 32 separately generated timed artifacts are uninstrumented. A separate diagnostic artifact per component proves actual execution: D recorded 20,549 returns including startup, V 1,025 successful validation paths, and P 1,025 direct calls, each over 1,025 clockless cycles. Removing the counter insertions restores each original compiler source exactly. Those diagnostic artifacts were never used for timing.

The [independent execution audit](harness/independent-component-results-audit.json) recomputed all sample totals, ordering, runtime/source ownership, response hashes, geometric means and lower bounds. The [execution journal](execution.json), [results](results.json), [root approval](ROOT-APPROVED.json), preparation proofs and diagnostic outputs remain retained.

## Isolation and evidence limits

Root approval followed exact-source CI and independent preparation review. It bound the prepared manifest, plan/scripts, source review and fresh quiet-slot audit. Pre- and post-run audits checked 458 source pins and all 88 known owned containers stopped on the bound OrbStack context. Default exposed the same owned IDs; the unavailable desktop-linux endpoint is disclosed without claiming zero containers there. Root reconciled known ownership and agent/local-process holds. These are ownership/hold attestations and non-atomic snapshots, **not proof of an idle host or continuously enforced OS isolation**.

The earlier combined b22 comparison, which demonstrated no gain, remains a separate retained experiment. This component run is not a retry of that combined candidate, and its samples are not pooled with it. Fake-worker protocol fault tests are retained separately under [simulated-protocol-tests/](simulated-protocol-tests/); they are not performance samples.

## Export and reproduction

The [manifest](manifest.json) records every original and export SHA-256/byte size. Actual measured outputs and results are verbatim. Files containing local paths use declared literal prefix-only normalization; numeric samples, statistical data, timestamps and embedded original source/dependency hashes remain unchanged. Original files remain preserved privately. Path placeholders identify recorded roles, not runnable filesystem locations; choose local locations and regenerate owned artifacts for reproduction.

The independently written synthetic fixture and harness are included. No company application source, credentials, private configuration, response bodies or unlicensed official benchmark application are redistributed. The original fixed results stand without reruns, winner selection, or HTTP acceptance claims.

Recorded execution interval: `2026-12-12T23:35:28.851542+00:00` to `2026-12-12T23:36:16.686654+00:00`.
