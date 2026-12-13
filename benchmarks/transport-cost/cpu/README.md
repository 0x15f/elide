# Linux HTTP client and worker CPU diagnostic

Does an individual process already consume the entire time budget for 25× native throughput? This extends the [transport controls](../) with separate CPU clocks. It runs **no compiled application**. Neither the controls nor the diagnostic timings qualify as compiler throughput evidence.

The fixed plan uses the original native Laravel, transport and request-envelope controls from revision `3eb78bb`. All six orders run once. Each of the 18 samples starts fresh PHP client and worker processes. The worker completes one cold and 1,024 warmup cycles. The client checks 256 HTTP warmups and 20,000 measured responses over eight connections per sample. All 364,608 HTTP responses must pass the original status, body and scope checks. The verifier also checks normalized hashes and fixed sample order.

## Measurements

The [observer](cpu.py) generates a client from the original harness. The PHP code inside its existing timer is byte-identical. The two [counter snapshots](snapshot.php) bracket that timer, after warmup and before post-run validation. They read worker then client at entry, client then worker at exit. The worker has no new instrumentation.

- Linux `/proc/PID/schedstat` supplies scheduled CPU nanoseconds, runqueue wait nanoseconds and timeslices. Zero wait may indicate unavailable delay accounting. Time blocked on I/O differs from runqueue wait.
- `/proc/PID/stat` checks process identity, start ticks, thread count and user plus system CPU ticks. Linux x64 reports 100 ticks per second. Verification requires fresh, single-threaded processes and increasing CPU and timeslice counters. Four ticks of tolerance cover clock quantization and scheduler accounting at both boundaries. The outer counter window may exceed the measured interval by at most 100 ms. A missing counter or failed check invalidates the run.
- The summary gives each task's CPU and wait in microseconds per completed request. Each row also records the full window overhead in microseconds and timeslices for that sample. Wall cost is elapsed time divided by completions. Each median covers all six samples of its arm.

Compare each task separately with the native median wall cost divided by 25. Client and server can run simultaneously. Adding their CPU costs would overstate elapsed cost. Client CPU can change with server pacing and scheduling. The reduced controls replace application work with synthetic responses. These results cannot prove a throughput ceiling, an isolated framework cost or a production speedup.

## Reproduction

Use Linux x86-64, Docker, Bash, Python 3.10+, curl and full Git history. The launcher builds the pinned PHP 8.5.13 recipe and installs the original lock before measurement. Package repositories can change. Measurement uses an offline container without a CPU quota. The [manual workflow](../../../.github/workflows/transport-cpu.yml) requires the diagnostic checkbox and a new run on main.

```sh
python3 -B -m unittest discover -s benchmarks/transport-cost
python3 -B -m unittest discover -s benchmarks/transport-cost/cpu
work="$(mktemp -d)/cpu"
bash benchmarks/transport-cost/cpu/run.sh --cpu "$work"
python3 -B benchmarks/transport-cost/cpu/cpu.py verify "$work/results"
```

Retain all attempts including partial results. Replay from the recorded diagnostic commit and check its identity against the workflow. The launcher writes `completed` only after container and host checks. The verifier checks that marker, source and runtime witnesses, sample records and recomputed summary. The runner keeps raw PHP errors outside the public records.

## Linux x64 observations

[Run 49079001649](https://github.com/0x15f/elide/actions/runs/49079001649) completed all six orderings on PHP 8.5.13, Laravel 13.46.0 and tracing JIT. All 364,608 responses passed. The [18 measurements](evidence/linux-49079001649/summary.json) use 36 distinct processes. Each cell below gives the median microseconds per completion across six samples.

| Arm | Wall time | Client CPU | Worker CPU |
| --- | ---: | ---: | ---: |
| Native Laravel | 485.405 | 82.547 | 485.368 |
| Transport only | 23.741 | 23.743 | 13.962 |
| Request and response envelope | 24.101 | 24.084 | 21.984 |

The native median gives a **19.416 µs** budget for 25× throughput, about 51,500 requests/s. In every block, both reduced controls exceeded their own block's budget on wall time and client CPU alone. Worker CPU exceeded it in all six envelope samples and none of the transport-only samples. These checks compare each control to the native worker in the same block, separate from the [earlier transport run](../#linux-x64-feasibility-diagnostic).

The native worker used almost the entire timed interval on CPU. With the Laravel kernel removed, the client used nearly the full interval. The counter windows include boundary reads outside the timer, so CPU estimates can slightly exceed wall time. The largest excess window was under 0.37 ms for a whole 20,000-request sample. Process ticks and scheduled CPU differed by at most 13.31 ms per sample.

On this runner, even the transport-only client's median CPU cost would need to fall by about 18% to fit the target, assuming the same pacing. Client cost changed with the server workload. These controls give no hard limit on future measurements. Keep the original client for performance claims. To investigate the apparent client bottleneck, profile curl transfer and request setup separately in a diagnostic run.

The [retained files](evidence/linux-49079001649/) reproduce all eight members of [archive 16660907951](https://github.com/0x15f/elide/actions/runs/49079001649/artifacts/16660907951), SHA-256 `c78a8dc91c0f3439e85cde52b5aa51673972ceed6f8d813c3b41589efb6de550`. Replay with the [recorded diagnostic source](https://github.com/0x15f/elide/commit/e27b9988d152c4845683f1e4a256f7fdf2850ddf).

```sh
python3 -B benchmarks/transport-cost/cpu/cpu.py verify benchmarks/transport-cost/cpu/evidence/linux-49079001649
```
