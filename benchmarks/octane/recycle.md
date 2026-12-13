# Automatic Octane worker recycling

The manual [worker recycling workflow](../../.github/workflows/octane-recycle.yml) checks whether Octane replaces a worker after a handled exception and serves the next request with clean application state. It uses the [lifecycle fixture](lifecycle.md), cached production installs of rawdog and Elide, PHP 8.5.13 and Octane 2.27.0. Separate jobs run Swoole 6.3.1 and OpenSwoole 26.11.1. This check collects no throughput data.

Each arm starts one server in a network-isolated container with one HTTP worker, one task worker and a deliberately low limit of eight requests. The client opens a fresh connection for each request. An initial health check counts toward the server limit. Only lifecycle requests increment the fixture counter.

| HTTP worker | Lifecycle requests | Expected counter | Last request |
| --- | --- | --- | --- |
| First | 1–7 | 1–7 | Handled HTTP 409 |
| Second | 8–15 | 1–8 | Handled HTTP 409 |
| Third | 16–20 | 1–5 | Recovery followed by a final health check |

At both boundaries the client waits up to 15 seconds for the previous worker PID to disappear without sending a signal. Requests 8 and 16 must report a fresh PID and generation, a reset counter and the correct global request ID. Every lifecycle response must match the expected status, source or overlay header and exact body digest. Each extension requires 40 lifecycle responses across both arms, including 10 handled errors, plus four health checks.

The Artisan process, master, manager and server session must stay stable across replacement. Task workers may recycle independently. After the last health check the client signals the server master and checks that the listener closes and the entire session exits. This sequential test leaves concurrent requests, task state and production recycling intervals untested.

## Run and replay

Dispatch the manual workflow, download an individual extension artifact and use the matching checkout. Set `OCTANE_EXTENSION` to `openswoole` for the OpenSwoole artifact.

```sh
gh workflow run octane-recycle.yml --ref main
OCTANE_EXTENSION=swoole python3 -B benchmarks/octane/recycle.py verify /path/to/unpacked-artifact
```

Each attempt retains setup logs and available observations on failure. Replay checks recorded process identities, retirement and shutdown records, health, fixture and package hashes, response digests and the summary. Live session membership and process disappearance are checked inside the container. The artifact omits the Octane state file and its task secret.
