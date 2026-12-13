# Format 93 passed the Linux HTTP confirmation

Elide delivered **63.58% higher TCP HTTP throughput** on the original synthetic Laravel workload. The conservative one-sided 95% lower bound was **62.94%**. Both stages cleared the preregistered 60% threshold at full precision.

| Stage | Native median | Elide median | Paired gain | One-sided 95% lower bound | Verified |
| --- | ---: | ---: | ---: | ---: | ---: |
| TCP HTTP, requests/s | 1,603.19 | 2,627.50 | 63.58% | 62.94% | 800,000 |
| Kernel, cycles/s | 1,776.60 | 3,104.24 | 74.12% | 73.28% | 720,000 |

The [fixed plan](../../tools/confirmation/plans/linux-formal-v4.json) specified 20 alternating pairs per stage. Each pair used fresh workers on the same Linux x64 hosted VM with PHP 8.5.13, Laravel 13.46, OPcache and 64 MiB tracing JIT. The kernel ran first. Each worker warmed 1,024 internal requests. The socket client used eight connections and 256 additional warmups per worker. The client and server shared the VM. Every measured response or cycle passed verification. There were no exclusions or retries.

The gain is the geometric mean of paired throughput ratios. The two columns of medians describe the arms individually. Lower bounds use paired log ratios with sample variance divisor 19 and critical values 1.96 for HTTP and 1.7291328 for the kernel. The median of the worker HTTP p95 latencies fell from 8.66 ms to 5.27 ms.

## What this measures

The [workload](../../tools/confirmation/originals/Workload.php) exercises constructor injection, middleware, controller dispatch, scoped services, request validation, a synchronous job and an event listener. It uses a custom persistent worker. It has no database query or Rawdog call. The [separate Octane comparison](octane-30a8a4f.md) includes SQLite, Eloquent and Rawdog. Neither experiment predicts a particular application's throughput.

The kernel workers also ran DI diagnostics **after** the request loop. The medians below describe this fixture with a cached dependency. Each worker ran nine rounds of 5,000 iterations per case. These diagnostics do not isolate an individual compiler pass and were outside the acceptance criteria.

| Operation | Native ns/iteration | Elide ns/iteration |
| --- | ---: | ---: |
| Resolve transient graph | 4,531 | 2,495 |
| Resolve nested graph | 6,447 | 3,872 |
| Forget and rebuild singleton root with callback | 5,187 | 4,090 |
| Resolve warm singleton | 177 | 150 |

## Reproduce the decision

Run `python3 -B benchmarks/confirmations/verify_linux.py` from the repository root. It checks the [retained records](results/linux-confirmation-3eb78bb/manifest.json) and recalculates the [combined decision](results/linux-confirmation-3eb78bb/attempt/result/formal-decision.json). See the [report](results/linux-confirmation-3eb78bb/REPORT.md) for evidence scope. Rebuilding on other hardware can change the result.

- [Candidate](https://github.com/0x15f/elide/commit/3eb78bb6d0137dceaca165ffe070c0244fbf45bc), [preregistration](https://github.com/0x15f/elide/commit/eb3b38203ab9e5eb8d4657c5a894fc38351da650) and [one-run approval](../../benchmarks/confirmations/approvals/linux-x64-3eb78bb-confirm-v4/49069856423-v1.json)
- [Run 49069856423](https://github.com/0x15f/elide/actions/runs/49069856423) and [terminal archive](https://github.com/0x15f/elide/actions/runs/49069856423/artifacts/16658326887) with SHA-256 `198d7390606cd423195180186166127c99074b310b6cffd0c5c7ed7c68027ba9`

The [first](linux-confirmation-1c86a9a.md) and [second](linux-confirmation-4fb6ba9.md) measured Linux attempts failed. [Attempt three](results/linux-confirmation-37445a6/manifest.json) stopped before runtime creation because the frozen benchmark directory omitted two stock screen evidence changes. The fourth plan pinned the complete tree with identical format 93 production code. It preserved the workload, native baseline, correctness checks and acceptance rules. No previous sample entered this result.
