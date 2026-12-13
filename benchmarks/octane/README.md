# Elide versus rawdog on Octane

This separate experiment measures replacing rawdog with Elide on PHP 8.5.13, Octane 2.27.0, Swoole 6.3.1 or OpenSwoole 26.11.1, Laravel 13.46 and Carbon 3.15.2. It cannot settle the [original synthetic confirmation](../../tools/confirmation/plans/linux-formal-v1.json), which uses a different workload and baseline.

The baseline runs stock Laravel with rawdog 0.1.0. The candidate uses the current Git archive of Elide without rawdog. Both arms start with byte-identical workload source containing three fully qualified `\Rawdog\rawdog` calls. The candidate opts into `rawdog.inline` for direct expression construction. Earlier Swoole experiments used `DB::raw` with `db.raw` in the candidate and the same rawdog baseline. Reproduce those experiments at their recorded commits. The [fixture configuration](fixture/elide.php) enables other compiler passes too, so the comparison measures their combined effect.

## Fixed design

Run once from the published workflow commit on a fresh Ubuntu 24.04 x64 GitHub runner. Both arms use the same Docker image, shared dependency references, cached Laravel configuration, routes and events, identical SQLite data, one HTTP worker and one task worker, OPcache and tracing JIT with a 64 MiB buffer. Each sample gets a fresh container with only loopback networking. Startup and health probes are outside the timer.

Use 20 pairs, alternating baseline first and candidate first. Each sample uses eight persistent HTTP connections, 256 warmups and 5,000 measured requests. The measured mix is 60% paginated 20-row Eloquent feeds with authors and dates, 20% individual article reads and 20% validated POSTs with scoped dependencies. The client checks every status and exact JSON body. Generation, per-worker counts, request identifiers, workload hashes, database bytes and loaded package checks guard against stale responses and cross-request state. A failed sample stops the run. Preserve failures and all observations without exclusions or replacement samples.

Analyze only after all 40 samples succeed. For each pair divide baseline elapsed time by candidate elapsed time. Report the geometric mean of those ratios and a conservative one-sided 95% lower bound computed by subtracting 1.96 times the sample standard error from the mean log ratio before exponentiation. A lower bound above 1 supports improvement. A lower bound of at least 0.95 supports noninferiority at a 5% margin. That margin allows a small loss and does not prove equality.

The client shares the VM with the worker. These are end-to-end loopback results for a synthetic read-heavy SQLite workload. Production traffic, other databases and other worker counts need their own measurements.

## Selecting the runtime

The workflow defaults to Swoole 6.3.1. Choose `openswoole` to build OpenSwoole 26.11.1 for a separate fixed sample. Each run uses the same extension in both arms and checks the extension version at setup and on every worker. Analyze OpenSwoole artifacts with `OCTANE_EXTENSION=openswoole python3 -B benchmarks/octane/analyze.py /path/to/artifact/results`. Keep the results separate by extension.

## Optional method ownership checks

Set the workflow input `ownership` to true to record `ownership.json` for each worker. After the normal health and client identity checks, a third untimed call to the same health endpoint checks the PID, generation and request count. It compares loaded method locations and hashes to the installed Laravel sources or the verified Elide artifacts. It reports the Article attribute override separately from a generated trait on Laravel’s Model. Array and string helpers, cast serialization and recursion each have separate records. A native fallback remains visible. Ownership alone does not prove a fast branch ran or explain a throughput change.

The probe is off by default. Enabling it adds a header check to the unmeasured health controller in both apps. The measured workload, models, routes, client and original analyzer stay unchanged.

## Reproduction

The [workflow](../../.github/workflows/octane-swoole.yml) contains the build and run commands. The archive comment pins the candidate Git commit. Both lockfiles are retained to identify any future dependency drift. To test the protocol and recompute a downloaded complete artifact, run these commands from the repository root.

```sh
python3 -B -m unittest discover -s benchmarks/octane
python3 -B benchmarks/octane/analyze.py /path/to/artifact/results
```

## Published runs

| Candidate and runtime | Paired throughput gain over rawdog | Conservative 95% lower gain |
| --- | ---: | ---: |
| [b901b51 Swoole](../../docs/experiments/octane-swoole-b901b51.md) | 6.47% | 5.83% |
| [5f28fb5 Swoole](../../docs/experiments/octane-swoole-5f28fb5.md) | 9.64% | 8.99% |
| [c0cee90 Swoole](../../docs/experiments/octane-c0cee90.md) | 10.39% | 9.72% |
| [c0cee90 OpenSwoole](../../docs/experiments/octane-c0cee90.md) | 7.36% | 6.68% |

Each experiment used its own runner and 20 pairs. The results compare each candidate to its own baseline. They do not estimate a direct difference between revisions.
