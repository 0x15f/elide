# Replacing rawdog on Laravel Octane with Swoole

Elide commit `b901b519600a61d8ddee23494cf20acb12079d90` served **6.47% more HTTP requests per second** than native Laravel with rawdog 0.1.0 on this synthetic SQLite workload. The conservative one-sided 95% lower bound was **5.83%**. Elide was faster in all 20 pairs.

| Arm | Median requests per second | Verified measured responses |
| --- | ---: | ---: |
| Native Laravel with rawdog | 474.49 | 100,000 |
| Elide without rawdog | 505.21 | 100,000 |

The estimate uses the geometric mean of paired throughput ratios. The [fixed plan](https://github.com/0x15f/elide/blob/b901b519600a61d8ddee23494cf20acb12079d90/benchmarks/octane/README.md) specified a critical value of 1.96 applied to the sample standard error of 20 paired log ratios. The lower bound clears both the 0.95 noninferiority margin and 1.00 improvement threshold. All 40 workers completed in scheduled order with no replacements or exclusions. The client also verified 10,240 warmups.

## What ran

[GitHub Actions run 49053638690](https://github.com/0x15f/elide/actions/runs/49053638690) used a single Linux x64 runner with PHP 8.5.13 NTS, OPcache tracing JIT, Swoole 6.3.1, Octane 2.27.0 and Laravel 13.46. Each arm had one HTTP worker, one task worker and eight persistent connections. The workload mixed 60% paginated feeds, 20% individual reads and 20% validated POSTs. The client checked every HTTP status and exact response body, including the request-specific scope identifier. Generation and counter checks covered every request.

Both arms shared [77 dependency references](results/octane-swoole-b901b51/dependency-parity.json). The [baseline worker](results/octane-swoole-b901b51/results/00-rawdog/health.json) loaded the rawdog function. The [candidate worker](results/octane-swoole-b901b51/results/00-elide/health.json) loaded the generated application and three direct expression constructors, with the rawdog package and function absent. The explicit `db.raw` intrinsic assumes direct expression construction is appropriate and bypasses connection and facade overrides.

The estimate covers all [enabled passes](https://github.com/0x15f/elide/blob/b901b519600a61d8ddee23494cf20acb12079d90/benchmarks/octane/fixture/elide.php) together. It cannot isolate raw expression cost or predict production or OpenSwoole throughput. Later hydration, routing and transient-resolution changes are outside this commit. The [original 60% confirmation](linux-confirmation-1c86a9a.md) uses another workload and baseline and remains a separate failed result.

## Verify the result

From the repository root, run the following command to recompute the [summary](results/octane-swoole-b901b51/results/summary.json) from all 40 workers.

```sh
python3 -B benchmarks/octane/analyze.py docs/experiments/results/octane-swoole-b901b51/results
```

The [published records](results/octane-swoole-b901b51) retain both lockfiles, runtime and dependency metadata, all worker results, startup logs and health checks. The original [artifact](https://github.com/0x15f/elide/actions/runs/49053638690/artifacts/16650238673) also contains setup logs. Its 336,461-byte ZIP has SHA-256 `b026b9137aa0b8a80c6067ef4122b7fa4a9a4ed614c58f814dfaddccd918243a`. All 209 published files match the original bytes.
