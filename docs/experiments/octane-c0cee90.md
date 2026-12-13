# Octane HTTP throughput with identical rawdog calls

Both applications started with the [same PHP workload](https://github.com/0x15f/elide/blob/c0cee90dd332e12511e13f14331f1799a4bac813/benchmarks/octane/fixture/Workload.php). The baseline installed rawdog 0.1.0. Elide compiled all three literal calls to direct Laravel expression constructors. Each candidate worker reported the compiled file, three constructors, zero rawdog calls, and no installed rawdog package or loaded helper.

| Octane runtime | Laravel + rawdog median req/s | Elide median req/s | Paired throughput gain | One-sided 95% lower bound | Pairs won |
| --- | ---: | ---: | ---: | ---: | ---: |
| [OpenSwoole 26.11.1](results/octane-openswoole-c0cee90/results/summary.json) | 609.48 | 652.75 | 7.36% | 6.68% | 20/20 |
| [Swoole 6.3.1](results/octane-swoole-c0cee90/results/summary.json) | 397.76 | 440.00 | 10.39% | 9.72% | 20/20 |

The [fixed design](https://github.com/0x15f/elide/blob/c0cee90dd332e12511e13f14331f1799a4bac813/benchmarks/octane/README.md) used separate Linux x64 runners for each extension. Each run used PHP 8.5.13 NTS, tracing JIT, Laravel 13.46, Octane 2.27, a single HTTP worker and eight persistent connections. Each pair ran in alternating order with a fresh container per arm. Per extension, the client verified all 200,000 measured responses and 10,240 warmups, including exact JSON, request identity and worker counters.

The gain is the geometric mean of the paired throughput ratios. The lower bound subtracts 1.96 standard errors on the log scale before exponentiation. The medians describe each arm separately. Keep the two runs separate because host throughput varies. The [enabled passes](https://github.com/0x15f/elide/blob/c0cee90dd332e12511e13f14331f1799a4bac813/benchmarks/octane/fixture/elide.php) also optimize Eloquent, dependency injection, validation and routing. These results measure their combined effect on this synthetic SQLite workload. They cannot isolate the cost of one expression or establish the separate 60% synthetic confirmation target.

## Reproduce the statistics

```sh
OCTANE_EXTENSION=openswoole python3 -B benchmarks/octane/analyze.py docs/experiments/results/octane-openswoole-c0cee90/results
OCTANE_EXTENSION=swoole python3 -B benchmarks/octane/analyze.py docs/experiments/results/octane-swoole-c0cee90/results
```

Each published bundle retains 209 original files, including all 40 worker records, the runtime, the source and dependency checks, and both lockfiles. Each run matched 77 shared dependency references. Setup logs remain in the original archives.

- [OpenSwoole run 49058489040](https://github.com/0x15f/elide/actions/runs/49058489040) produced [artifact 16653360573](https://github.com/0x15f/elide/actions/runs/49058489040/artifacts/16653360573) with SHA-256 `cd3497566ee39a7cb66af4946fa78c113134b1c5779ae1d9ffb3ef82dc3b66df`. See [dependency parity](results/octane-openswoole-c0cee90/dependency-parity.json) and [candidate health](results/octane-openswoole-c0cee90/results/00-elide/health.json).
- [Swoole run 49058491069](https://github.com/0x15f/elide/actions/runs/49058491069) produced [artifact 16652953516](https://github.com/0x15f/elide/actions/runs/49058491069/artifacts/16652953516) with SHA-256 `c67b07856d9a29e4415a92c891f032ab2d7e462d30644bdc28943c3ace36788c`. See [dependency parity](results/octane-swoole-c0cee90/dependency-parity.json) and [candidate health](results/octane-swoole-c0cee90/results/00-elide/health.json).
