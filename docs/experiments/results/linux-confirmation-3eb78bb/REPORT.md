# Linux x64 confirmation for 3eb78bb

**The experiment met the preregistered 60% target.** Candidate `3eb78bb6d0137dceaca165ffe070c0244fbf45bc` completed both stages in [run 49069856423](https://github.com/0x15f/elide/actions/runs/49069856423). All workflow steps required for the comparison passed.

| Stage | Paired geometric mean of Elide/native throughput | Conservative one-sided 95% lower bound | Required lower bound | Result |
| --- | ---: | ---: | ---: | --- |
| In-process HTTP kernel | 1.741177991277 (+74.1178%) | 1.732822606302 (+73.2823%) | 1.60 | Pass |
| Loopback socket HTTP | 1.635757147188 (+63.5757%) | 1.629381036000 (+62.9381%) | 1.60 | Pass |

The independently written synthetic workload used a single persistent PHP worker against native Laravel. The results apply to this commit on this Linux x64 VM. Octane, Swoole, OpenSwoole, FPM and the rawdog replacement comparison require separate measurements.

## Design and correctness

The [fixed plan](pinned/proof_plan.json) at commit `eb3b38203ab9e5eb8d4657c5a894fc38351da650` required 20 pairs of 18,000 kernel cycles per arm followed by 20 pairs of 20,000 real HTTP responses per arm at concurrency eight. Order alternated between native first and Elide first. Each worker completed 1,024 internal warmups. Socket workers also received 256 network warmups. There were no retries, exclusions or replacement samples. All 720,000 kernel cycles and 800,000 socket responses passed the original checks.

Both stages finished before statistical acceptance was evaluated. Each stage uses the mean log of the 20 paired throughput ratios and the sample standard deviation with denominator 19. The critical values are 1.7291328 for the kernel and 1.96 for socket HTTP. The [decision](attempt/result/formal-decision.json) requires both full-precision bounds to reach 1.60. The socket harness's separate 30% check does not decide this experiment.

The original [kernel](attempt/result/kernel.json) and [socket](attempt/result/socket.json) records retain all 80 worker aggregates. Each worker has a distinct process ID, correct request count, ordered latency percentiles and the same response hash as its peers within the stage. The original kernel harness reports aggregate records only. Independent arithmetic from those records reproduced the [paired estimates](audit/independent-audit.json). Socket request counts and elapsed times independently reproduced throughput.

## Runtime and source identity

All workers used PHP 8.5.13 NTS, Laravel 13.46.0, CLI OPcache, tracing JIT with a 64 MiB buffer and file update protection set to zero. The prepared proof recorded the exact image, runtime and package hashes. The [preparation audit](audit/prepared-independent-audit.json) verified the original workload, unchanged timed harness regions, 86 dependency references and matching response hashes in both 1,025-cycle untimed workers. It confirmed all 37 helper checks. The [approval record](attempt/result/approval-record.json) binds this one execution to its exact prepared artifact, workflow, source and plan.

After execution, 134 production files still matched candidate Git blobs. Every compiled worker matched all 14 expected loaded Elide source owners and retained the original constructor, method, graph, callback, validation and result checks. The compiled artifacts kept the models pass, pure graphs and cached graph factories off. The outer kernel harness used its original `--cached-graphs` setup flag. The 70 retained generated files matched the before and after worker hashes for both fixtures, including the container, CORS, router, validator, event dispatcher, controller dispatcher, array and string overlays. Artifact presence does not quantify method invocations or attribute a speedup to any particular optimization.

The host detached external networking before execution. Preflight confirmed loopback access. Both quiet checks found only loopback, no external routes and no unexpected processes. The prepared, measured and cleanup journals represent separate phases. The owned container was stopped and removed successfully. These checks cannot establish dedicated physical hardware or rule out all host scheduling interference.

## Original records and limits

The [prepared proof](https://github.com/0x15f/elide/actions/runs/49069856423/artifacts/16657681391) has SHA-256 `8cadd6ecf6df5de21882fa652668798997afc596f496436e092c692640c103a7`. The original [terminal artifact](https://github.com/0x15f/elide/actions/runs/49069856423/artifacts/16658326887) contains 102,231,207 bytes and has SHA-256 `198d7390606cd423195180186166127c99074b310b6cffd0c5c7ed7c68027ba9`. The independent audit verified all 15,711 ZIP members, 15,704 export manifest entries and 7,726 frozen inventory entries after execution. The [compact manifest](manifest.json) identifies every original record retained here. The compact export omits dependency trees, package archives and executable binaries. Runtime binary and library hashes are metadata only because the original ZIP excludes those binaries.

The [v1](https://github.com/0x15f/elide/actions/runs/49050621321) and [v2](https://github.com/0x15f/elide/actions/runs/49055824526) confirmations both missed the target. The [v3 source check](https://github.com/0x15f/elide/actions/runs/49069715460) rejected two changed stock-screen evidence files before creating a runtime. This v4 commit includes those files and leaves the format 93 production code unchanged from v3. The [first readiness failure](https://github.com/0x15f/elide/actions/runs/49049263944) and [subsequent successful readiness](https://github.com/0x15f/elide/actions/runs/49049640600) remain separate records. No historical trials enter these estimates.
