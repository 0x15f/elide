# Swoole HTTP results for Elide 5f28fb5

Elide served **9.64% more requests per second** than native Laravel with rawdog on the synthetic SQLite workload. The conservative one-sided 95% lower bound was **8.99%**. The candidate won all 20 pairs. All 200,000 measured responses and 10,240 warmups passed the client checks.

| Octane arm | Median requests per second | Measured responses |
| --- | ---: | ---: |
| Laravel with rawdog 0.1.0 | 399.35 | 100,000 |
| Elide without rawdog | 438.07 | 100,000 |

[Run 49055205629](https://github.com/0x15f/elide/actions/runs/49055205629) measured unreleased commit `5f28fb523b3ce7d0e14ccb36bce1927c648f7402`. The [fixed design](https://github.com/0x15f/elide/blob/5f28fb523b3ce7d0e14ccb36bce1927c648f7402/benchmarks/octane/README.md) alternates order in 20 pairs. The estimate is the geometric mean of paired ratios. The lower bound subtracts 1.96 standard errors on the log scale before exponentiation. All 40 worker samples are included.

The run used PHP 8.5.13 NTS, tracing JIT, Swoole 6.3.1, Octane 2.27.0 and Laravel 13.46 on a single Linux x64 VM. Each sample used one HTTP worker, one task worker and eight persistent connections. The client checked exact response bytes, request IDs, worker generation and counters across 20-row feeds, single reads and validated POSTs.

The [dependency comparison](results/octane-swoole-5f28fb5/dependency-parity.json) matched 77 shared package references. The [candidate worker](results/octane-swoole-5f28fb5/results/00-elide/health.json) loaded the compiled application and three direct expression constructors. Neither the rawdog package nor its function was present. The [baseline worker](results/octane-swoole-5f28fb5/results/00-rawdog/health.json) used rawdog. The explicit `db.raw` contract bypasses facade mocks and connection overrides.

This candidate includes changes to Eloquent hydration, middleware sorting and container resolution since the [earlier experiment](octane-swoole-b901b51.md). The two experiments used different runners. The paired estimates describe each build against its own baseline. They cannot isolate a single change or establish gains on OpenSwoole, production traffic or the separate original 60% workload.

## Recompute the paired result

```sh
python3 -B benchmarks/octane/analyze.py docs/experiments/results/octane-swoole-5f28fb5/results
```

The [209 published records](results/octane-swoole-5f28fb5) include the [summary](results/octane-swoole-5f28fb5/results/summary.json), all worker outputs, runtime metadata and both lockfiles. They match the original [336,906-byte ZIP](https://github.com/0x15f/elide/actions/runs/49055205629/artifacts/16651083843), SHA-256 `670b4ac9d50aa40555d397231ffd72f5c0cd31ff14bee5e53acead975afc49c1`. Setup logs remain in the original artifact.
