# Octane CPU diagnostic

This instrumented run answers which work is prominent in the HTTP worker on each route. It cannot establish a throughput change. Use the [unmodified paired experiment](../README.md) to test performance claims.

## Run on Linux x86-64

Use a full Git checkout, Python 3.10+, Docker and curl. A fresh directory is required for each attempt. In a manual Actions job use Ubuntu 24.04 with full checkout history and run the following from the repository root. Use a separate job and directory for `openswoole`.

```sh
python3 -B -m unittest discover -s benchmarks/octane/profile
work="$RUNNER_TEMP/octane-profile-swoole"
python3 -B benchmarks/octane/profile/prepare.py "$work" swoole
python3 -B benchmarks/octane/profile/run.py "$work"
python3 -B benchmarks/octane/profile/replay.py "$work/results"
```

Outside Actions set `RUNNER_TEMP` to an existing absolute temporary directory outside the checkout. For separate local ARM64 diagnostics append `--arch arm64` to the prepare command on an ARM host. The two architectures use different pinned PHP base images. Keep them separate.

Retain `$work/results` even on failure. It contains only benchmark metadata, server and application identity, client checks, and aggregate public symbols. Review artifacts before publishing. Keep build, setup and server logs private. Missing summary, nonzero exit or failed replay invalidates the diagnostic. An existing directory cannot be reused. Use the matching diagnostic checkout to replay the files as the script hashes are checked.

## Scope

- The [format 93 revision](https://github.com/0x15f/elide/commit/30a8a4f7d1389152f2cba9c2f4d5cb8006053e02) supplies the SDK, fixture, PHP 8.5.13 runtime recipe, setup, client, response checks and Excimer 1.2.6 build. Public dependencies are installed separately with shared package parity. The OS package repositories can change between builds.
- The original client runs once per arm using eight connections to a fresh, offline, one-HTTP-worker Octane server. Health checks verify worker identity, tracing JIT and all three expression rewrites. Each client verifies all 256 warmups and 5,000 subsequent responses byte for byte, including request identity, worker generation and sequence. The elapsed time the original client records is ignored.
- A temporary read-only mount wraps the hash-pinned Octane 2.27 server callback in a named frame for each route. The original handler still marshals the request, invokes Laravel, sends the response and terminates the request. Neither the installed vendor files nor the timed benchmark are edited.
- A continuous 2 ms Excimer CPU timer starts after warmup. The observer records stack counts with the leaf first. The three route tags cover 3,000 twenty-row feeds, 1,000 single-item reads and 1,000 validated POST requests per arm. Untagged events such as observer work between callbacks remain separate. Inclusive counts overlap and cannot be added together. PHP builtins can appear in their caller.
- Laravel's QueryExecuted listener requires two SQLite queries on every feed and item request, and one on every POST. Its reported duration includes Laravel connection work such as preparation and fetching. Laravel rounds individual query wall times to 0.01 ms. Callback wall times include profiling, listener work, scheduling delays and response writes. They measure neither pure SQLite time nor CPU time.
- The worker profile cannot attribute CPU consumed by the external client, server master or other processes. A single profiled pair can suggest optimization targets. It cannot quantify how much a change would save or establish a performance ceiling.

## Linux results for format 93

[Run 49075632711](https://github.com/0x15f/elide/actions/runs/49075632711) verified 21,024 responses across four workers, including 1,024 warmup responses. The measured requests executed 36,000 SQLite queries. The [observations](../../../docs/experiments/results/octane-profile-49075632711/) also include two earlier local setup failures and one separately verified ARM64 Swoole run.

| Elide worker | Feed share of worker CPU samples | Model::toArray in feed | Model::addCastAttributesToArray in feed | Container::make in validated POST |
| --- | ---: | ---: | ---: | ---: |
| [Swoole](../../../docs/experiments/results/octane-profile-49075632711/linux-swoole/summary.json) | 73.84% | 42.99% | 33.63% | 27.13% |
| [OpenSwoole](../../../docs/experiments/results/octane-profile-49075632711/linux-openswoole/summary.json) | 72.42% | 38.95% | 31.48% | 28.85% |

Method columns count route samples that include that frame. They overlap and cannot be added. Both profiles point to Eloquent serialization on the 20-row feed and container resolution on the validated POST. The SQL timer covered 6.95% and 6.57% of the Elide feed callback wall time respectively. Wall time and CPU sample shares use different denominators.

```sh
for profile in linux-swoole linux-openswoole local-arm64-swoole; do
  python3 -B benchmarks/octane/profile/replay.py "docs/experiments/results/octane-profile-49075632711/$profile"
done
```

| Original archive | SHA-256 |
| --- | --- |
| [Swoole](https://github.com/0x15f/elide/actions/runs/49075632711/artifacts/16660640092) | `ad0ce900d164f916fdd33261d96e5fcdd56fb784a24e670f8969ed3b435dbbea` |
| [OpenSwoole](https://github.com/0x15f/elide/actions/runs/49075632711/artifacts/16659672951) | `2887fcec0f6856b5b06cc54ffe462bdf606038a583df424143650f1c267d0660` |
