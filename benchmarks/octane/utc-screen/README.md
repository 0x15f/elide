# Guarded Carbon UTC conversion on Octane

This exploratory local screen compared **two installed Elide builds** on the same SQLite HTTP fixture. The candidate won 16 of 20 pairs. Its geometric mean throughput ratio was **1.02867** with a two-sided 95% paired log t interval of **1.00750–1.05029**. Median throughput across workers was 910.05 requests/s for the base and 929.29 for the candidate. The ratio uses paired elapsed times, so it differs from the ratio of medians.

The result covers this fixture on one shared machine. It gives no estimate against native Laravel, Rawdog, OpenSwoole or a production application. Host load and serial dependence can affect the interval. Release safety and applicability to other Carbon inputs require separate checks.

## What ran

- Linux ARM64 Docker on Apple Silicon, PHP 8.5.13 NTS with CLI OPcache and tracing JIT configured for 64 MiB, Swoole 6.3.1, Laravel 13.46.0, Octane 2.27.0, Carbon 3.15.2 and Composer 2.11.4. The image contained an unenabled Excimer build. Each worker reported Excimer and Xdebug absent.
- Base `fd37cc58190e9729d04c0572aeeae1a89d7718d9`, compiler format 94. The diagnostic candidate `43b1e39131d376562e0364aead85c30b94f72764` is reconstructed locally. Apply [the measured patch](immutable-utc.patch) to CarbonIsoCompiler, CarbonIsoPolicy and the date regression test, then raise Compiler::FORMAT to 95. Patch SHA-256 is `c9a046747a0cc29a10529931bbf998742be72d83f238ce2e2f037a6a011bf31f`. The diagnostic commit need never be fetched.
- The original setup script installed Git archive ZIPs using Composer. Both measured apps ran the Elide arm without Rawdog installed. Setup also prepared unused Rawdog apps. All [78 other package versions and references](records/shared-packages.json) matched. The harness checked the installed package bytes, fixture database hash and generated artifacts. Only the Creator mapping in the generated autoloader and the new generated Creator file differed among emitted artifacts.
- The [plan](records/plan.json) was fixed locally before timing, with no public timestamp. Even pairs numbered from zero ran base first, odd pairs ran candidate first. Each arm used a fresh worker, 256 warmup and 5,000 timed responses at concurrency 8 with the original `run_arm.py elide --ownership` client. All 210,240 responses passed validation. Each worker's result includes both digests.
- An identical [post-client witness](witness.php.txt) delegated to the original ownership check and recorded the Creator file and hash in the live worker. The base loaded the vendor trait. Every candidate loaded the generated trait and reported its UTC state ready and primed. This establishes activation without counting per-request fast path hits.
- [Two setup failures](records/failures.json) preceded the sample. The initial comparison overlooked the changed autoloader. The corrected check verifies its exact nine-line insertion. Docker then failed to create a mount under a read-only bind. Both trees received an identical mount placeholder. Neither failure started a worker. No timed pair was dropped or repeated. Host-specific logs are excluded.

For each pair take the log of base elapsed time divided by candidate elapsed time. Exponentiate the mean and the endpoints at ±2.093024 standard errors using 19 degrees of freedom. The plan also required the lower endpoint using 1.96 standard errors to exceed one. That endpoint was 1.00884. Geometric means were 1.03349 with base first and 1.02388 with candidate first. See [all pair ratios](records/summary.json).

## Verify or repeat

From the repository root with Python 3.10+, verify the record inventory, worker identities, origins, stored response digests and paired statistics offline. The aggregate records do not include response bodies.

```sh
python3 -B benchmarks/octane/utc-screen/verify.py
```

Reconstruct both source archives from a full checkout containing the base revision. The helper uses Git archive export rules, a fixed diagnostic identity and timestamp and the original timezone. It rejects different ZIP bytes. Git 2.45.2 produced the originals.

```sh
python3 -B benchmarks/octane/utc-screen/prepare.py "$(mktemp -d)/sources" --sources-only
```

For a fresh experiment use native ARM64 Docker with a shared temporary directory, Git, curl and network access during setup. Keep Python assertions enabled. Run each command only if the previous one succeeded.

```sh
work="$(mktemp -d)/utc"
python3 -B benchmarks/octane/utc-screen/prepare.py "$work"
python3 -B "$work/screen.py" run
python3 -B "$work/screen.py" verify
```

The preparation helper and offline verifier were written after measurement. The timed harness and witness match the frozen plan. A fresh image build uses live OS repositories and setup resolves dependencies through Composer. The image ID may change and historical dependencies may become unavailable. The helper rejects changed package versions or source references. Preserve the work directory on failure. Fresh results and their plan appear in `$work/fixed`. Keep machine-specific logs private.
