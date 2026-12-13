# Format 95 on Octane with Swoole and OpenSwoole

The [candidate](https://github.com/0x15f/elide/commit/26517c5a1bf069ff3cb114245507d68f5e1b5f1f) compiled the same three literal rawdog calls as the [baseline workload](../../benchmarks/octane/fixture/Workload.php) to direct Laravel expression constructors. Every baseline worker had rawdog 0.1.0 installed and loaded. Every Elide worker ran without the package or function. Both arms shared 77 locked packages.

| Runtime | Laravel with rawdog median req/s | Elide median req/s | Paired gain | Conservative 95% lower bound | Pairs won |
| --- | ---: | ---: | ---: | ---: | ---: |
| [Swoole 6.3.1](results/octane-swoole-26517c5/results/summary.json) | 699.54 | 819.07 | 16.24% | 15.15% | 20/20 |
| [OpenSwoole 26.11.1](results/octane-openswoole-26517c5/results/summary.json) | 564.76 | 661.04 | 16.78% | 15.75% | 20/20 |

## What was measured

The [fixed protocol](https://github.com/0x15f/elide/blob/26517c5/benchmarks/octane/README.md) used Linux x64, PHP 8.5.13 with OPcache and a 64 MiB tracing JIT buffer, Laravel 13.46 and Octane 2.27. Each runtime used a separate runner. The client shared the runner with one HTTP worker and one task worker. Eight persistent connections served a synthetic workload of 60% SQLite feeds with 20 rows, 20% item reads and 20% validated POSTs with scoped dependencies.

Each runtime completed 20 alternating pairs in 40 fresh containers. All 200,000 measured responses and 10,240 warmups per runtime passed the status, body, request identity, generation and worker count checks. No pairs were excluded or repeated. The geometric mean uses paired throughput ratios. The one-sided lower bound subtracts 1.96 standard errors on the log scale before exponentiation.

The gain covers [all enabled passes](../../benchmarks/octane/fixture/elide.php). It cannot establish how much came from raw expressions, Eloquent or another pass. The runtimes ran on different machines. Neither this comparison nor the [earlier one](octane-30a8a4f.md) ranks server extensions or measures a specific production application. The [registered fallback test](../../benchmarks/octane/bridge/) covers mixed calls separately. The timed workers had no remaining helper calls. The [Linux confirmation](linux-confirmation-3eb78bb.md) uses a different workload and baseline.

## What workers loaded

After each sample the same worker reported the declaring class and source digest of five methods. The runner checked installed files and the candidate manifest before accepting the report. All 40 candidate workers across both runs loaded the generated methods for Article attribute lookup, array lookup, string containment, cast serialization and recursion handling. All 40 baseline workers loaded native implementations. A loaded method can still take an internal fallback.

The five probes do not cover the new Carbon conversion. A [separate local experiment](../../benchmarks/octane/utc-screen/) compares that change with the previous compiler. Its gain cannot be added to these results.

## Replay

Each bundle contains 249 original records. The analyzer recalculates the timing statistics. The ownership replay checks the recorded worker identities, source labels, location hashes, consistency of source digests and shared dependency references. Rechecking actual deployed file contents requires a fresh installation.

```sh
for ext in swoole openswoole; do
  export OCTANE_EXTENSION="$ext"
  bundle="docs/experiments/results/octane-$ext-26517c5"
  python3 -B benchmarks/octane/analyze.py "$bundle/results"
  python3 -B benchmarks/octane/replay_ownership.py "$bundle"
done
```

- [Swoole run](https://github.com/0x15f/elide/actions/runs/49077789316) and [artifact](https://github.com/0x15f/elide/actions/runs/49077789316/artifacts/16661495627) with ZIP SHA-256 `f6564b5fa2d080ccaf8a5f227e44986677dfadeed7ac9dfc071805541ce6468e`.
- [OpenSwoole run](https://github.com/0x15f/elide/actions/runs/49077791026) and [artifact](https://github.com/0x15f/elide/actions/runs/49077791026/artifacts/16661850120) with ZIP SHA-256 `aa97310a88410f0a92cc1d95a8b8eb8523eb0c7d9b19a7a633812edc782d7010`.
