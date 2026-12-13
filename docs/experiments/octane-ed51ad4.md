# Octane throughput and method ownership

The [candidate](https://github.com/0x15f/elide/commit/ed51ad4f338696dd9f50e0f190f17902d0ae4659) compiled the same three literal rawdog calls as the [baseline workload](../../benchmarks/octane/fixture/Workload.php) to direct Laravel expression constructors. Every baseline worker had rawdog 0.1.0 installed and loaded. Every Elide worker ran without the package or function. Both arms shared 77 locked packages.

| Runtime | Laravel with rawdog median req/s | Elide median req/s | Paired gain | Conservative 95% lower bound | Pairs won |
| --- | ---: | ---: | ---: | ---: | ---: |
| [Swoole 6.3.1](results/octane-swoole-ed51ad4/results/summary.json) | 475.96 | 531.07 | 11.18% | 10.59% | 20/20 |
| [OpenSwoole 26.11.1](results/octane-openswoole-ed51ad4/results/summary.json) | 612.57 | 678.88 | 11.17% | 10.35% | 20/20 |

## What was measured

The [fixed protocol](https://github.com/0x15f/elide/blob/ed51ad4/benchmarks/octane/README.md) used Linux x64, PHP 8.5.13 with OPcache and a 64 MiB tracing JIT buffer, Laravel 13.46 and Octane 2.27. Each runtime used a separate runner. The client shared the runner with one HTTP worker and one task worker. Eight persistent connections served a synthetic workload of 60% SQLite feeds with 20 rows, 20% item reads and 20% validated POSTs with scoped dependencies.

Each runtime completed 20 alternating pairs in 40 fresh containers. All 200,000 measured responses and 10,240 warmups per runtime passed the status, body, request identity, generation and worker count checks. No pairs were excluded or repeated. The geometric mean uses paired throughput ratios. The one-sided lower bound subtracts 1.96 standard errors on the log scale before exponentiation.

The gain covers [all enabled passes](../../benchmarks/octane/fixture/elide.php). It cannot establish how much came from raw expressions, Eloquent or another pass. The runtimes ran on different machines. Neither this comparison nor the [earlier one](octane-c0cee90.md) ranks server extensions or measures a specific production application. The separate [60% confirmation](linux-confirmation-4fb6ba9.md) uses another workload and remains unsuccessful.

## What workers loaded

After each sample the same worker reported the declaring class and source digest of five methods. The runner checked installed files and the candidate manifest before accepting the report. All 40 candidate workers across both runs loaded the generated methods for Article attribute lookup, array lookup, string containment, cast serialization and recursion handling. All 40 baseline workers loaded native implementations. A loaded method can still take an internal fallback.

## Replay

Each bundle contains 249 original records. The analyzer recalculates the timing statistics. The ownership replay checks the recorded worker identities, source labels, location hashes, consistency of source digests and shared dependency references. Rechecking actual deployed file contents requires a fresh installation.

```sh
for ext in swoole openswoole; do
  export OCTANE_EXTENSION="$ext"
  bundle="docs/experiments/results/octane-$ext-ed51ad4"
  python3 -B benchmarks/octane/analyze.py "$bundle/results"
  python3 -B benchmarks/octane/replay_ownership.py "$bundle"
done
```

- [Swoole run](https://github.com/0x15f/elide/actions/runs/49063487871) and [artifact](https://github.com/0x15f/elide/actions/runs/49063487871/artifacts/16654964259) with ZIP SHA-256 `aec41b0a6c8e98c696d7419eddf9c45fbe0e761ee9ab86a7a55e48f27eee3b4b`.
- [OpenSwoole run](https://github.com/0x15f/elide/actions/runs/49063489541) and [artifact](https://github.com/0x15f/elide/actions/runs/49063489541/artifacts/16654589407) with ZIP SHA-256 `da6e10130346167c92e92928ac3af9d219b93c19f26dd20beac499a855b740c1`.
