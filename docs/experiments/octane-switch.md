# In-flight Octane release switch

Both jobs in the [live workflow](https://github.com/0x15f/elide/actions/runs/49065787212) passed on [7eb38f2](https://github.com/0x15f/elide/commit/7eb38f2296afda10679474283963923dabb0ed14). The two Linux x64 jobs used PHP 8.5.13 with OPcache and tracing JIT, Laravel 13.46, Octane 2.27 and format 91. All four installations used byte-identical Composer locks and ran without rawdog.

Each job started release A and held a request before its first load of a separate application class. After the deployment symlink switched to B, a fresh B worker served its own controller, cached configuration and cold class. The client checked that A had sent no bytes before allowing it to resume. A loaded the class from its original compiled overlay and returned the expected A response. B retained its generation and served the already loaded class after A stopped.

All ten application responses and six health checks matched across the two jobs. Each server received a stop signal after its last response. All four exited successfully within the 15-second limit with no listening socket or remaining process in their dedicated sessions. The live jobs also rechecked both release trees after shutdown.

| Runtime | Replay files | Original artifact SHA-256 |
| --- | --- | --- |
| [Swoole 6.3.1](https://github.com/0x15f/elide/actions/runs/49065787212/artifacts/16655628317) | [9 files](results/octane-switch-swoole-7eb38f2) | `638d78e63e65172ed9cf82c81a6f683e35ad9ff9a021fcf27bd82c0b56f6248b` |
| [OpenSwoole 26.11.1](https://github.com/0x15f/elide/actions/runs/49065787212/artifacts/16656140896) | [9 files](results/octane-switch-openswoole-7eb38f2) | `52d25dcf9e95b8be1666dd821fabffbe333bd0ea2ac832632709c890c4539779` |

Replay the recorded checks from the repository root.

```sh
for ext in swoole openswoole; do
  OCTANE_EXTENSION="$ext" python3 -B benchmarks/octane/switch_worker.py verify \
    "docs/experiments/results/octane-switch-$ext-7eb38f2"
done
```

The [test design](../../benchmarks/octane/switch/) uses physical release paths, separate loopback ports and ordinary verified activation. The client selects the destination. Replay checks the retained records. Process ownership, socket state and release files require the live workflow. In-place reloads, routing through a production load balancer, termination during an active request and coroutine overlap remain untested here. This is an untimed deployment check.
