# Imported rawdog calls with and without Elide

The [published plan](https://github.com/0x15f/elide/commit/f19901411f4f7740dc40396614fbc77aa149ffb0) passed in both configurations. The [120 worker records](results.json) cover 240 million measured operations, all verified. Every worker exited successfully with empty stderr. The Elide workers ran without the rawdog function. Replay the estimates with `python3 -B benchmarks/rawdog-import/experiment.py`.

| PHP 8.5.13 on macOS arm64 | rawdog median ns/op | Elide median ns/op | Paired speedup | 95% interval |
| --- | ---: | ---: | ---: | ---: |
| OPcache, JIT off | 121.53 | 84.48 | 1.417× | 1.328–1.512× |
| OPcache, tracing JIT | 58.59 | 47.47 | 1.221× | 1.127–1.322× |

The speedup uses paired observations. Medians describe each arm independently. This test covers single positional literal arguments only. Dynamic calls, first-class callables and uncompiled code need a helper. Keep rawdog installed or [register Elide’s optional implementation](../../docs/reference.md#removing-the-separate-package). The [variable-call experiment](fallback.md) found equivalent cost within the predefined 5% margin in both JIT settings. For a separate whole-application comparison see [Octane HTTP results](../../docs/experiments/octane-c0cee90.md).

## Fixed plan before timing

Compare the public 0x15f/rawdog 0.1.0 helper against the same imported calls compiled with Elide's explicit `rawdog.inline` contract at d55e1c0. Both arms alternate two literal SQL expressions via an aliased function import. Preparation compares the transformed method AST against direct constructors. The original worker loads the pinned helper. The compiled worker runs with the function absent. This measures a checked expression loop, including value verification and checksum work. It makes no HTTP prediction.

Use PHP 8.5.13 on macOS arm64, first OPcache without JIT and separately OPcache with tracing JIT and a 64 MiB buffer. Reuse the [existing worker and settings](../rawdog-expression/). Run 30 pairs per configuration with fresh PHP processes, rawdog first on even zero-based pair indices and Elide first on odd ones. Each worker warms 4,096 iterations then measures 2,000,000. Retain all attempts, including failures. No exclusions or retries. An untimed setup check caught a stale fixture when a file was added after compilation. Both source files now precede compilation and the untimed check passes.

For each configuration compute the geometric mean of paired rawdog time divided by compiled time. Use a two-sided 95% paired log Student interval with 29 degrees of freedom. Claim faster only when the lower endpoint exceeds 1.00 in both configurations. An inconclusive result does not establish equality.

## Reproduction

Use isolated Composer dependencies without rawdog and supply the [pinned upstream helper](https://github.com/0x15f/php-rawdog/blob/610797b932b207f5347c78c2f6b03ebb03682345/src/functions.php) separately. The runner verifies its digest. The output directory must be new and outside this checkout. Keep raw outputs private since they contain local paths and dependency source.

```sh
python3 -B benchmarks/rawdog-import/experiment.py --helper /path/to/functions.php --measure /tmp/elide-import-new
python3 -B benchmarks/rawdog-import/experiment.py --verify /tmp/elide-import-new/results.json
```

## Optional fallback implementation

Format 93 adds [explicit registration](../../docs/reference.md#removing-the-separate-package) for native and dynamic calls. On PHP 8.5.13 with OPcache enabled and JIT disabled for the dump, the registered function and the upstream 0.1.0 function produced the same 14 optimized instructions and live ranges. Only the source location line is removed from each function dump. This check uses the two pinned files and adds no wrapper call. It does not measure latency, and the literal-call timings above do not apply to fallback calls.

```sh
python3 -B benchmarks/rawdog-import/verify_bridge.py --helper /path/to/functions.php
```
