# Octane request isolation on the format 95 rehearsal

Both jobs in the [worker lifecycle run](https://github.com/0x15f/elide/actions/runs/49078304805) passed on the [untagged rehearsal commit](https://github.com/0x15f/elide/commit/23b0c4a2d70e265f641011058d3b15d2e973dcab). Eight workers returned all 96 expected responses, including 24 controlled HTTP 409 responses. Every request immediately after a handled exception saw fresh bindings and the original facade root.

The build reports `1.0.0-rc.1` for [release testing](../../tools/stable/) only. The fixture installed its archive under the Composer alias `dev-octane-candidate` with reference `23b0c4a2d70e265f641011058d3b15d2e973dcab`. Both extensions used the same archive with SHA-256 `bdf70dac86985407d90dd87ca4859ebcc808cc5e2d1d4783c54c29425d5a66af`. The two arms shared 77 locked dependencies, including Laravel 13.46.0 and Octane 2.27.0. Both ran on Linux x64 with PHP 8.5.13, OPcache and tracing JIT.

| Runtime | Requests | Expected 409s | Retained records | Original ZIP SHA-256 |
| --- | ---: | ---: | --- | --- |
| [Swoole 6.3.1](https://github.com/0x15f/elide/actions/runs/49078304805/artifacts/16661381855) | 48 | 12 | [71 files](results/octane-lifecycle-swoole-23b0c4a) | `f2a3c387d7bdfd61711350dad005013135577a900c42c7711e8927b2224321cf` |
| [OpenSwoole 26.11.1](https://github.com/0x15f/elide/actions/runs/49078304805/artifacts/16661231072) | 48 | 12 | [71 files](results/octane-lifecycle-openswoole-23b0c4a) | `a1a16fd25f19c7d43e920ce9ab2b58325e94813efbe5c5f910927ce337fb2cd7` |

## Coverage

The [sequential protocol](../../benchmarks/octane/lifecycle.md) ran two fresh workers with Laravel and rawdog and two with Elide and no rawdog per extension. Each worker repeated four requests three times. A clean request checked its scope. A second request swapped a facade root, rebound a service and checked callback order. A third repeated the changes and threw the handled exception. The fourth checked that no previous mutation leaked into the next request.

Each worker checked the controller location and the declaring files of `Facade::__callStatic`, `Container::resolve` and `Container::fireResolvingCallbacks`. These checks establish method ownership. They cannot tell which internal fast paths ran. Coroutine overlap, worker reload, deployment switching and throughput require separate checks. The [earlier results](octane-lifecycle.md) include the initial infrastructure failure and its correction.

## Replay

From the repository root, check both record sets against the expected response bodies, counters, generation IDs and source identities.

```sh
set -e
for ext in swoole openswoole; do
  OCTANE_EXTENSION="$ext" python3 -B benchmarks/octane/lifecycle.py verify \
    "docs/experiments/results/octane-lifecycle-$ext-23b0c4a"
done
```

The retained files are byte-for-byte selections from the two verified ZIPs. They include Composer locks, input hashes, worker health, response digests and summaries. The fixture records body hashes only. Setup and server logs are omitted. An offline replay cannot inspect the original running processes.
