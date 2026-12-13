# Octane release switching

The [manual workflow](../../../.github/workflows/octane-switch.yml) runs an untimed HTTP deployment check on Swoole and OpenSwoole. It installs the same candidate archive and dependency versions in two physical directories. Each gets a distinct application marker, configuration cache and compiled overlay. The workflow verifies the files before startup and after shutdown. The release trees are read-only at runtime except for Laravel storage. Both use ordinary Elide activation.

1. Start A through the deployment symlink and serve a request without loading the late marker.
2. Start a second request in A. The worker writes its generation to a file and waits before the first marker load.
3. Atomically replace the symlink and start B on another loopback port. Check that B loads its own configuration, controller and late marker from the expected files while A has sent no response bytes.
4. Allow A to continue. Its first marker load must still use A’s overlay. Verify the full response before asking its Swoole master to stop. Require a clean exit within 15 seconds, a closed listener and no remaining processes in its dedicated session.
5. Check that the original B worker serves its already-loaded marker and retains the same health response. Drain B and verify both releases again.

The launcher resolves the symlink to a physical working directory before starting each server. The client chooses the port. This check covers two independent worker generations and an in-flight cold autoload across a switch. It does not assess a load balancer, hot reload, forced shutdown during a request, concurrent coroutines, or the separate immutable release mode.

Run the workflow and replay a downloaded, unpacked artifact with the matching extension from the tested checkout.

```sh
gh workflow run octane-switch.yml --ref main
OCTANE_EXTENSION=swoole python3 -B benchmarks/octane/switch_worker.py verify /path/to/artifact
```

The replay verifies release identities, event order, worker generation, request counters, response digests and the recorded shutdown outcomes. Only the live run can inspect the process table, socket state and on-disk vendor files. Failed attempts retain available records separately.
