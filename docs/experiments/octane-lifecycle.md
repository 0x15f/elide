# Octane request isolation and recovery

This [correctness check](../../benchmarks/octane/lifecycle.md) runs separately from the [throughput experiment](octane-ed51ad4.md). Both use the same production compiler files. The untimed fixture adds a lifecycle controller to Laravel 13.46 and Octane 2.27 on Linux x64 with PHP 8.5.13, OPcache and tracing JIT.

The four requests in a round test a clean scope, a facade swap with container rebinding and callbacks, a controlled HTTP 409 exception after those same mutations, and a fresh request after the exception. Each worker serves three rounds. All requests must match the exact expected status, JSON body, generation, counter and source header. Health checks bind the sequence to the same process. The fixture verifies that the controller, facade and container methods come from the expected files.

## Retained infrastructure failure

The [initial workflow](https://github.com/0x15f/elide/actions/runs/49064243913) failed on both extensions. The runners recorded all 48 expected responses per extension, but the host could not read the container-owned manifest during the final source check. Both runs remain failed. They have no accepted summary and contribute no observations to the corrected run.

| Initial job | Retained records | Original ZIP SHA-256 |
| --- | --- | --- |
| [Swoole](https://github.com/0x15f/elide/actions/runs/49064243913/artifacts/16655018978) | [69 files](results/octane-lifecycle-swoole-v1) | `6c4d17ed404b3523aea2fb7830a2d389cd4db5ffc00569d7cb0319e50fa2a617` |
| [OpenSwoole](https://github.com/0x15f/elide/actions/runs/49064243913/artifacts/16654679971) | [69 files](results/octane-lifecycle-openswoole-v1) | `fece9f443f44497431621ff18cd413930d137fd7f0cc9eee9ebe80d697f66126` |

The [correction](https://github.com/0x15f/elide/commit/0dda25546269697b16a5ba0306e5716ea48b245e) verifies the compiled controller and workload against the original manifest inside a network-isolated, read-only container. Only those two digests leave the container. The worker protocol and compiler are unchanged.

## Corrected workflow

Both jobs in the [corrected workflow](https://github.com/0x15f/elide/actions/runs/49064592330) passed. Across eight fresh HTTP workers, all 96 responses matched, including 24 controlled exceptions and their subsequent recoveries. Two workers per extension ran Laravel with rawdog and two ran the Elide overlay without rawdog. Both extensions verified the same two compiled file hashes.

| Runtime | Checked requests | Expected 409 responses | Retained records | Original ZIP SHA-256 |
| --- | ---: | ---: | --- | --- |
| [Swoole 6.3.1](https://github.com/0x15f/elide/actions/runs/49064592330/artifacts/16655681280) | 48 | 12 | [71 files](results/octane-lifecycle-swoole-v2) | `fb61e368c5cfc995ac19bfa389f03773dbb28ddc6b1198e95bb5edbdda588add` |
| [OpenSwoole 26.11.1](https://github.com/0x15f/elide/actions/runs/49064592330/artifacts/16654484287) | 48 | 12 | [71 files](results/octane-lifecycle-openswoole-v2) | `b282365392d7d736f6012dc4eabf0d7e843ef82f827c4aeeed64ae1b60ba63dc` |

## Replay the successful jobs

```sh
for ext in swoole openswoole; do
  OCTANE_EXTENSION="$ext" python3 -B benchmarks/octane/lifecycle.py verify \
    "docs/experiments/results/octane-lifecycle-$ext-v2"
done
```

The public records include lockfiles, fixture and worker identities, status codes, counters and body hashes. Setup and server logs are excluded. Replay checks the hashes against the independently constructed expected responses. The test covers sequential requests in persistent workers. Concurrent coroutines, release switches, worker draining and in-place restarts remain outside this gate.
