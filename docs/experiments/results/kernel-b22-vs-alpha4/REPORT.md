# Fixed exploratory kernel comparison: b22d5a3 versus alpha.4

**No performance gain was demonstrated.** Candidate `b22d5a3d059727b68c17a447927f4b8db9cd2a40` had a paired geometric mean ratio of **0.9651671305×** against released alpha.4 source `e799701a4302d696768024b88521693a0abcafbc`, or **-3.4833%**. The descriptive two-sided 95% interval was **[0.9205132918, 1.0119871143]**. The point estimate is lower than 1, but the interval includes 1; this does not establish a regression either.

This is an **in-process HTTP kernel comparison against another Elide version**, not a comparison against native Laravel. It is not real socket HTTP throughput, a formal confirmation, a universal application result, or acceptance of the 60% target. Do not multiply it by a historical native-Laravel result from another run.

## Fixed design and result

The plan fixed eight pairs before timing, using alternating AB/BA order (A = alpha.4, B = candidate). Each arm used a fresh PHP process and separately frozen compiler artifact. Every worker ran one cold cycle, 1,024 warmup cycles and 5,000 measured cycles. All **80,000 measured cycles**, **16,384 warmup cycles** and **16 cold cycles** passed response and scope-reset checks. All 16 response hashes matched. No pair or sample was excluded, replaced, pooled or retried.

| Pair | Execution order | A elapsed / B elapsed |
| --- | --- | ---: |
| 1 | AB | 1.0011515085 |
| 2 | BA | 0.9414599867 |
| 3 | AB | 0.9782916427 |
| 4 | BA | 0.9233800548 |
| 5 | AB | 0.9880698517 |
| 6 | BA | 0.9954911813 |
| 7 | AB | 1.0376677881 |
| 8 | BA | 0.8665353413 |

The descriptive one-sided 95% lower bound is 0.9292220491. Calculations use the mean and sample standard deviation of eight paired log ratios, with denominator 7 and t(7) critical values 1.894578605 (one-sided) and 2.364624252 (two-sided). The complete integer cycle samples and elapsed totals remain verbatim in all 16 [raw worker outputs](raw/); the [independent audit](harness/independent-b22-results-audit.json) recomputed the arithmetic.

The complete run began `2026-12-12T23:22:42.847420+00:00` and ended `2026-12-12T23:23:05.066336+00:00`. The frozen runtime was PHP 8.5.13, Laravel 13.46.0, arm64, CLI OPcache and tracing JIT (64 MiB buffer, update protection 0). Runtime flags, actual JIT activation, source ownership and original canonical readiness checks were verified. The timed cycle is byte-identical to the earlier independent canonical synthetic worker, SHA-256 `c7aa8e1162f124039aa14f93543816515264132733d1d86e2d89b73e418b85a5`.

The original stock profile was unchanged: container, methods, controllers, routes, pipelines, events, jobs, validators and graphs; `framework.stock-helpers` and `http.middleware`. Graph stages, pure graphs and cached graph flags were not enabled. The candidate adds guarded live-instance returns, stock validation helper-check elision and direct empty-argument pipeline calls. A **separate diagnostic artifact**, never a timed artifact, verified 1,025 actual new pipeline fast-path invocations during 1,025 clockless correctness cycles. Emission alone was not treated as execution evidence.

## Source, correctness and isolation evidence

The [prepared manifest](prepared.json) retains complete hashes of 110 baseline production files, 115 candidate files, 7,236 byte-identical vendor files per arm, the identical dependency lock, PHP binary, all 16 artifacts and fixture inputs. Frozen source bytes matched the exact public Git commits before and after timing. All required repository and installed CI results were successful before root approval; the approval records the exact CI run IDs. [Execution](execution.json), [root approval](ROOT-APPROVED.json), [results](results.json), independent reviews, functional preparation and original worker stdout/stderr are retained.

The quiet-slot audit reconciled three known owned Docker projects and 88 retained owned container IDs. Fresh pre- and post-run audits found all 88 stopped. Root reconciled daemon contexts and obtained agent/local-work holds. The unavailable desktop-linux endpoint was explicitly disclosed without claiming zero containers there. Ownership completeness and holds are attestations; pre/post snapshots do **not** prove an idle host or continuously enforced OS isolation. No interference magnitude is inferred.

The older `88dda7d` preparation remains separately retained and identified in [prior-88-never-measured](prior-88-never-measured/). It completed clockless preparation but was **never timed**. The b22 result is not a replacement for an unfavorable timed 88 result. The fake-worker fault tests are isolated under `simulated-protocol-tests/`; they test fail-fast retention and fixed ordering, and are not performance samples.

## Export and reproduction limits

[manifest.json](manifest.json) lists every original SHA-256/byte size and every exported SHA-256/byte size. Actual measured worker stdout/stderr and numeric results are verbatim. Files containing local paths use explicitly declared prefix-only normalization; numeric samples, source/dependency hashes, timestamps and statistical data remain unchanged. Original files remain preserved privately. Path placeholders are identifiers for the recorded roles, not executable filesystem locations; restore suitable local locations and regenerate owned artifacts to reproduce the workload. Embedded original hashes intentionally refer to original bytes, not normalized derivatives.

The independently written synthetic fixture and harness are included. This export contains no company application source, credentials, secret configuration, response bodies, or the unlicensed official benchmark application. There was no rerun after this negative exploratory result, and it supplies no formal HTTP acceptance evidence.
