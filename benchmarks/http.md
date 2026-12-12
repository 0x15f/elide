# Socket HTTP benchmark

`http.php` sends real HTTP/1.1 JSON POST requests over loopback to the same synthetic Laravel application `application.php` uses. It needs PHP's curl extension.

```sh
php -d opcache.enable_cli=1 -d opcache.file_update_protection=0 -d opcache.jit=tracing -d opcache.jit_buffer_size=64M benchmarks/http.php --smoke
php -d opcache.enable_cli=1 -d opcache.file_update_protection=0 -d opcache.jit=tracing -d opcache.jit_buffer_size=64M benchmarks/http.php --mode=stock > /tmp/elide-http.json
```

**The server is a custom single persistent PHP worker.** The application and kernel survive between requests, and requests run one at a time behind a small socket loop. It is not FPM, Octane or a production web server, and its results only describe this lifecycle.

## How a run works

Each pair starts fresh native and compiled workers and alternates which goes first. Each worker runs its activation and graph checks and internal warmup, then takes 256 network warmup requests and 5,000 measured requests at concurrency 8. The defaults are `stock` mode and 20 pairs; override them with `--mode`, `--pairs`, `--requests`, `--concurrency` and `--warmup`. `--smoke` uses tiny counts and can never pass the acceptance check.

The client's wall clock covers scheduling, TCP and HTTP transfer, the full kernel, middleware termination and scope reset. Response checks run after timing: every response needs status 200 and the full expected JSON, scoped counters must advance exactly once, and job and event values must match their scope. Latencies are curl transfer times, including time queued behind the serial worker.

## Results

The JSON keeps every sample and paired throughput ratio, their geometric mean, and a conservative one-sided lower bound on the log ratios (1.96 standard errors, from ten pairs up). The 30% acceptance field needs that bound at 1.30 or above, outside smoke mode. Look at the raw samples, latency and variability too. Nothing extends or stops a run early to pick a good result.

## Safety

Workers bind only to `127.0.0.1` on an OS-chosen port, and a `finally` block stops the worker and deletes the temporary fixture. A filesystem sandbox may ask before allowing the local socket. `application.php --cached-graphs --export-fixture` exports the fixture without measuring it; if you call it directly, you clean up.
