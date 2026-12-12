# Locked confirmation: b4b856e on PHP 8.5, attempt 3

**Locked 2026-12-12 16:49:27 UTC, before timing. Results unknown.** This selects
one execution of each stage in the [fixed general protocol](elide-60-plan.md).
Exploratory observations remain separate and cannot enter confirmation samples.

Candidate: `b4b856e0b25af097574bff109642efd5220554df`, compiler
`0.1.0-alpha.2`, FORMAT **82**. Compare native Laravel with the existing
**stock** configuration. All three supported PHP/Laravel CI jobs passed
[exact-source CI](https://github.com/0x15f/elide/actions/runs/48999346985).
Local functional tests, PHPStan, Pint, lint and production-only installs passed.

Host: Apple M1 Pro, 16 GiB RAM, macOS 15.6; PHP **8.5.13 arm64**, Laravel
**13.46.0**. Shell uname reports x86_64; the PHP process reports arm64.
Both modes use the same PHP executable and public dependencies. The executable is
`/opt/homebrew/Cellar/php@8.5/8.5.13/bin/php`, SHA-256
`7a80c99086627f94965e2e9dc73d0d0d8538e5826f36bb1aa568d4f053758416`.
All commands below use this absolute executable; the manifest records exact argv.

This preregisters a distinct supported runtime, PHP **8.5.13**, for the tested
`b4b856e` candidate. It is not a rerun of either PHP 8.4.7 confirmation. The
[first failed confirmation](elide-60-attempt1.md) and
[second failed confirmation](elide-60-attempt2.md) remain retained and contribute
no samples here. Neither the experimental validation compiled-rule cache nor the
experimental middleware sort cache is included.
Workload, native baseline, stock configuration, runtime flags, sample counts,
order, verification and acceptance remain identical to attempt 2. Candidate
selection and this runtime change are explicit before any formal timing.

## Freeze and evidence

Execution directory: `/private/tmp/elide-formal-php85-b4b856e-draft`.
The directory retains its preparation name; it is now the fixed attempt 3
execution directory. Frozen tree: its `frozen` subdirectory. Every Elide PSR-4/class-map entry selects
frozen source; unexpected eager Elide classes reject startup. `ready.json`
inventories 315 frozen inputs and the exact argv/output paths; its Git audit
verifies 237 unchanged files against the candidate. The two recorded harness
patches add only assertions before timing and reporting after timing. Application
work, payload, configuration, timed loops, verification and statistics are unchanged.

| Frozen record | SHA-256 |
| --- | --- |
| Ready manifest | `88a7cd35730d2dacf8b3e9a8cfc19640e0ba4d8519976e813e7ccff0a1e1675d` |
| Sequential runner | `e62fc2c7c0628099f1cd2743ae4404b4f2bf98fc5284acf3efdb2ae48f1e4be7` |
| Canonical kernel | `64191b402fea03884339b7adc457bbe321b1f942410c5d9601fa31fd21b377ef` |
| Patched kernel | `3bf359afd64ee45b58e2dd6a0404fe277143f078fc6970b4ceced2605a3bd585` |
| Canonical socket | `f650bc0e1b750b950eeeed2d6126291739d3247b8ccd9dedf12a03803d1d094d` |
| Patched socket | `05ae419a52fc75377f7738079827cedd7abc82d996902f5a27c4f03382c89ad5` |

The manifest also hashes the dependency lock, loader bridge, startup patches and
startup evidence. It additionally records `helper-proof.json` SHA-256
`b00f0b34d5fbf3779abc673e15ad2fe91934d25d0a8b577cc40cfc2625b3f6c8`,
which independently verifies all 37 lowercase full-name string literals. Both
native and stock untimed 1,024-cycle probes confirmed PHP 8.5.13 arm64, OPcache
and JIT. The stock probe passed all plans, five cached validation paths, eight
method targets and frozen source ownership. Every measured
worker repeats these startup checks. These hashes identify retained local files;
public evidence must preserve provenance and disclose any path-only redaction.

## Fixed run

Run kernel once, then socket once, including after a statistical kernel failure.
Stop only for correctness, startup/source/runtime failure or crash; retain partial
evidence. Outputs must not exist before launch. No interim ratios, optional
stopping, sample exclusions, pooling or favorable reruns.

From the frozen tree, propagate all four settings to every fresh process:

```sh
/opt/homebrew/Cellar/php@8.5/8.5.13/bin/php -d opcache.enable_cli=1 -d opcache.file_update_protection=0 -d opcache.jit=tracing -d opcache.jit_buffer_size=64M benchmarks/application.php --cached-graphs --requests=18000 --confirm=stock --json
/opt/homebrew/Cellar/php@8.5/8.5.13/bin/php -d opcache.enable_cli=1 -d opcache.file_update_protection=0 -d opcache.jit=tracing -d opcache.jit_buffer_size=64M benchmarks/http.php --mode=stock --pairs=20 --requests=20000 --concurrency=8 --warmup=256
```

Both stages use 20 pairs / 40 fresh processes or workers, alternating native/stock
then stock/native. Kernel: 1,024 warmup cycles, 18,000 measured cycles per process,
**720,000 measured cycles** total. Socket: 1,024 internal plus 256 network warmups,
20,000 measured requests at concurrency eight per worker, **800,000 measured
responses** total. Verify every response/status/scope/job/event result outside timing.

Launch `python3 /private/tmp/elide-formal-php85-b4b856e-draft/run.py` once. Retain
`kernel.json`, `kernel.err`, `socket.json`, `socket.err`, `execution.json`, all raw
samples/ratios, runtime/readiness/source checks and UTC observations. Distinguish
harness timestamps from observations. Keep all other agent CPU workloads off the
host throughout both stages.

## Acceptance

For `x = log(stock throughput / native throughput)` use sample sd with denominator
19. Geometric mean is `exp(mean(x))`. Kernel lower is
`exp(mean(x) - 1.7291328 * sd(x) / sqrt(20))`; socket conservative lower is
`exp(mean(x) - 1.96 * sd(x) / sqrt(20))`. Require **socket lower >= 1.60** and all
correctness/fixed-design checks. Report kernel 1.60 separately. Neither a mean
above 1.60 nor legacy 1.30 acceptance substitutes. Independent audit must recompute
both bounds from all 40 samples and verify pairing, order, counts, flags, readiness,
hashes and source identity.

Scope: the same public synthetic workload, real loopback TCP/HTTP/1.1 and custom
single persistent PHP worker with serial kernel execution. No database/external
service work. No universal, FPM or Octane performance claim.
