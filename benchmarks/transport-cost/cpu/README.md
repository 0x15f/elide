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
