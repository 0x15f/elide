# Format 97 on Octane with Swoole and OpenSwoole

The [candidate](https://github.com/0x15f/elide/commit/0a7cbc8cb3a50ee45583b406433e9c68d504712f) compiled the same three literal rawdog calls as the [baseline workload](../../benchmarks/octane/fixture/Workload.php) to direct Laravel expression constructors. Every baseline worker had rawdog 0.1.0 installed and loaded. Every Elide worker ran without the package or function. Both arms shared 77 locked packages.

| Runtime | Laravel with rawdog median req/s | Elide median req/s | Paired gain | Conservative 95% lower bound | Pairs won |
| --- | ---: | ---: | ---: | ---: | ---: |
| [Swoole 6.3.1](results/octane-swoole-0a7cbc8/results/summary.json) | 610.78 | 687.54 | 12.22% | 11.52% | 20/20 |
| [OpenSwoole 26.11.1](results/octane-openswoole-0a7cbc8/results/summary.json) | 602.45 | 683.42 | 13.40% | 12.45% | 20/20 |

## What was measured

The [fixed protocol](https://github.com/0x15f/elide/blob/0a7cbc8/benchmarks/octane/README.md) used Linux x64, PHP 8.5.13 with OPcache and a 64 MiB tracing JIT buffer, Laravel 13.46 and Octane 2.27. Each runtime used a separate runner. The client shared the runner with one HTTP worker and one task worker. Eight persistent connections served a synthetic workload of 60% SQLite feeds with 20 rows, 20% item reads and 20% validated POSTs with scoped dependencies.

Each runtime completed 20 alternating pairs in 40 fresh containers. All 200,000 measured responses and 10,240 warmups per runtime passed the status, body, request identity, generation and worker count checks. No pairs were excluded or repeated. The geometric mean uses paired throughput ratios. The one-sided lower bound subtracts 1.96 standard errors on the log scale before exponentiation.

The gain covers [all enabled passes](../../benchmarks/octane/fixture/elide.php). It cannot establish how much came from raw expressions, Eloquent or another pass. The runtimes ran on different machines. Neither this comparison nor the [earlier one](octane-26517c5.md) ranks server extensions or measures a specific production application. The [registered fallback test](../../benchmarks/octane/bridge/) covers mixed calls separately. The timed workers had no remaining helper calls. The [Linux confirmation](linux-confirmation-3eb78bb.md) uses a different workload and baseline.

## What workers loaded

After each sample the same worker reported the declaring class and source digest of five methods. The runner checked installed files and the candidate manifest before accepting the report. All 40 candidate workers across both runs loaded the generated methods for Article attribute lookup, array lookup, string containment, cast serialization and recursion handling. All 40 baseline workers loaded native implementations. A loaded method can still take an internal fallback.

The [default profile checks](../../benchmarks/octane/defaults/) exercise two trait alias regressions separately. The timed workload does not measure individual guard costs or establish default-profile throughput. The previous comparison used format 95, which predates the [ownership correction](../../compatibility/facade-alias/). Do not infer incremental gains from separate runs.

## Replay

Each bundle contains 249 original records. The analyzer recalculates the timing statistics. The ownership replay checks the recorded worker identities, source labels, location hashes, consistency of source digests and shared dependency references. Rechecking actual deployed file contents requires a fresh installation.

```sh
for ext in swoole openswoole; do
  export OCTANE_EXTENSION="$ext"
  bundle="docs/experiments/results/octane-$ext-0a7cbc8"
  python3 -B benchmarks/octane/analyze.py "$bundle/results"
  python3 -B benchmarks/octane/replay_ownership.py "$bundle"
done
```

- [Swoole run](https://github.com/0x15f/elide/actions/runs/49079431626) and [artifact](https://github.com/0x15f/elide/actions/runs/49079431626/artifacts/16661858273) with ZIP SHA-256 `65fb42aacd2eca267e1e3ff90c3f60593f44f51f68b6071430f9cdc40f575639`.
- [OpenSwoole run](https://github.com/0x15f/elide/actions/runs/49079433219) and [artifact](https://github.com/0x15f/elide/actions/runs/49079433219/artifacts/16662100888) with ZIP SHA-256 `85c6650758852e346304a83f81e2eb56d748c409a0140d61a530ecbbeda2f5dc`.
