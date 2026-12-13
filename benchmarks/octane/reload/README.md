# Reloading an Octane worker during an active request

This manual correctness test checks one server release in place. The [release switch](../switch/) separately tests switching between immutable release directories. The [automatic recycling test](../recycle.md) exercises a worker hitting its request cap.

The [workflow](../../../.github/workflows/octane-reload.yml) runs both Swoole and OpenSwoole on Linux x86-64. Each extension uses one isolated server for the native application with Rawdog and another for the format 94 application with Elide. The [fixture setup](../setup.sh) verifies shared Composer package versions and source references and builds the caches. A dedicated setup adapter combines the existing switch and lifecycle routes without editing the timed workload.

## Required sequence

1. Start one HTTP worker and one task worker. Capture the server identity, source hashes, config cache and initial worker health. Verify facade swaps, callback order, a handled 409 and recovery on that worker.
2. Enter the existing switch controller and hold the HTTP response behind a file barrier before its first late class load. Check the marker belongs to the first generation and the original connection has no response or close.
3. Run `php artisan octane:reload --server=swoole --no-interaction`. Require successful command completion, the same master and manager, the original worker still in the server's session and the original response still pending. Only then release the barrier.
4. Require the complete response on the original connection, from the old worker and using the expected cold class source. Wait for that worker to retire. The original worker served six requests including health, below its eight-request automatic recycling threshold.
5. Require a new PID and generation, a fresh count starting at one, the same lifecycle behavior, and an independent cold class load. Verify the unchanged deployment and server identities. Drain the server and require a clean exit, closed listener and no surviving server processes.

The test checks command timing relative to the held connection and the observable worker replacement. It cannot determine when a signal handler first ran inside the extension. It does not test concurrent coroutines, continuous availability during replacement, deployment of new code, task execution, forced shutdown or throughput. No request retries are allowed. Failed setup or either failed arm invalidates the check.

## Replay

Run the controls with `python3 -B -m unittest discover -s benchmarks/octane/reload`. Use the source revision that produced each workflow artifact. From the repository root, pass the folder containing `apps/`, `results/` and `dependency-parity.json`.

```sh
OCTANE_EXTENSION=swoole python3 -B benchmarks/octane/reload/probe.py verify /path/to/swoole
OCTANE_EXTENSION=openswoole python3 -B benchmarks/octane/reload/probe.py verify /path/to/openswoole
```

Replay checks lock digests, shared fixture identities, ordered observations, response hashes and the final summary. Each successful extension run must have 20 application responses including four handled errors, six health checks, two reloads and four distinct worker generations. Runtime state files contain per-server secrets and must stay inside the isolated fixture. Only allowlisted process IDs and settings appear in the trace. Exclude setup logs from public evidence.

## Format 94 results

[Run 49075847037](https://github.com/0x15f/elide/actions/runs/49075847037) passed on both extensions at [66889a5](https://github.com/0x15f/elide/commit/66889a5fa896ea95ef1748fd87fdd39dfea957af). All four reloads returned while the original request was still pending. Each original worker completed its response and retired. The replacements served requests under the same master and manager processes. Across both arms and extensions, all 40 application responses (including eight controlled 409 responses) and 12 health checks matched.

| Retained records | Original artifact | ZIP SHA-256 |
| --- | --- | --- |
| [Swoole](../../../docs/experiments/results/octane-reload-49075847037/swoole/) | [16659598724](https://github.com/0x15f/elide/actions/runs/49075847037/artifacts/16659598724) | `032f61567c64c20de5c747924289c66e2e65a7dff38595f92d5e3109f402dc66` |
| [OpenSwoole](../../../docs/experiments/results/octane-reload-49075847037/openswoole/) | [16658959899](https://github.com/0x15f/elide/actions/runs/49075847037/artifacts/16658959899) | `40fd6a87aea8a9e371b0ffe7842ca2ea10edd8d05b07d24e3c01ec0a17b5ba3d` |

This check holds one request at a known point. It cannot establish uninterrupted availability under load or isolation between overlapping coroutines.
