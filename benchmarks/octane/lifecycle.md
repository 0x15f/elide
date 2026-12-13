# Octane worker lifecycle checks

The manual [worker lifecycle workflow](../../.github/workflows/octane-lifecycle.yml) runs an untimed correctness check on Swoole and OpenSwoole. Each job uses the same pinned PHP image, cached bootstrap and production package installation as the [Octane experiment](README.md). Only the setup container gets `OCTANE_LIFECYCLE=true`, which adds a synthetic controller and route to both applications before route caching. Neither the timed workload nor its client invokes this endpoint.

Each extension runs four fresh, network-isolated containers in rawdog, Elide, Elide, rawdog order. Every launch starts one HTTP worker and checks its identity before and after three rounds of this sequence.

1. **Clean** checks the current scoped request object and the original facade result.
2. **Swap** replaces the facade root, binds a service and checks resolving callbacks in order.
3. **Fail** starts from clean bindings, repeats the mutations and throws a controlled exception rendered as HTTP 409.
4. **Recover** checks that the next request receives a fresh scope, the original facade and service, and no callbacks from prior requests.

The runner opens a fresh connection for each request. Every response must match its expected status and exact JSON bytes, advance the worker counter by one, and report the original worker generation. The controller must come from the original application in the rawdog arm and the activated overlay in the Elide arm. The controller also verifies the declaring files of the facade and container methods. Both arms use the same expected bodies. All 48 responses per extension, including 12 handled exceptions, are required. A failure stops the job and retains its partial evidence. The other extension runs independently.

Run the workflow and replay a downloaded artifact from the same checkout with the matching extension.

```sh
gh workflow run octane-lifecycle.yml --ref main
OCTANE_EXTENSION=swoole python3 -B benchmarks/octane/lifecycle.py verify /path/to/unpacked-artifact
```

The replay checks source and dependency identities, before/after worker health, counters and response digests against the expected fixture. Original response bodies are not retained. This covers sequential requests and fresh process launches. Coroutine overlap, rolling deployments, worker draining, optimized branch counts and throughput require separate tests.
