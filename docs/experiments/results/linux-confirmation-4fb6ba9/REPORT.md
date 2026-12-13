# Linux x64 confirmation for 4fb6ba9

**The experiment missed the preregistered 60% target.** Candidate `4fb6ba95e49addd28e7bf213641c9a05ab390b3b` completed both stages in [run 49055824526](https://github.com/0x15f/elide/actions/runs/49055824526). The only failed workflow step was the final requirement that both lower bounds reach 1.60.

| Stage | Paired geometric mean of Elide/native throughput | Conservative one-sided 95% lower bound | Required lower bound | Result |
| --- | ---: | ---: | ---: | --- |
| In-process HTTP kernel | 1.603471438448 (+60.3471%) | 1.599012419920 (+59.9012%) | 1.60 | Fail |
| Loopback socket HTTP | 1.523466630872 (+52.3467%) | 1.509232563812 (+50.9233%) | 1.60 | Fail |

The independently written synthetic workload used a single persistent PHP worker against native Laravel. The results apply to this commit on this Linux x64 VM. Octane, Swoole, FPM and the rawdog replacement comparison require separate measurements.

## Design and correctness

The [fixed plan](pinned/proof_plan.json) at commit `21a470aa7b8e693854836e0f316f9a73829176e1` required 20 pairs of 18,000 kernel cycles per arm followed by 20 pairs of 20,000 real HTTP responses per arm at concurrency eight. Order alternated between native first and Elide first. Each worker completed 1,024 internal warmups. Socket workers also received 256 network warmups. There were no retries, exclusions or replacement samples. All 720,000 kernel cycles and 800,000 socket responses passed the original checks.

Both stages finished before statistical acceptance was evaluated. Each stage uses the mean log of the 20 paired throughput ratios and the sample standard deviation with denominator 19. The critical values are 1.7291328 for the kernel and 1.96 for socket HTTP. The [decision](attempt/result/formal-decision.json) requires both full-precision bounds to reach 1.60. The socket harness's separate 30% check does not decide this experiment.

The original [kernel](attempt/result/kernel.json) and [socket](attempt/result/socket.json) records retain all 80 worker aggregates. Each worker has a distinct process ID, correct request count, ordered latency percentiles and the same response hash as its peers within the stage. The original kernel harness reports aggregate records only. Independent arithmetic from those records reproduced the [paired estimates](audit/independent-audit.json). Socket request counts and elapsed times independently reproduced throughput.

## Runtime and source identity

All workers used PHP 8.5.13 NTS, Laravel 13.46.0, CLI OPcache, tracing JIT with a 64 MiB buffer and file update protection set to zero. The prepared proof recorded the exact image, runtime and package hashes. The [preparation audit](audit/prepared-independent-audit.json) verified the original workload, unchanged timed harness regions, 86 dependency references and matching response hashes in both 1,025-cycle untimed workers. It confirmed all 37 helper checks. The [approval record](attempt/result/approval-record.json) binds this one execution to its exact prepared artifact, workflow, source and plan.

After execution, 124 production files still matched candidate Git blobs. Every compiled worker matched all 14 expected loaded Elide source owners and retained the original constructor, method, graph, callback, validation and result checks. The compiled artifacts kept the models pass, pure graphs and cached graph factories off. The outer kernel harness used its original `--cached-graphs` setup flag. The 58 retained generated files matched the before and after worker hashes for both fixtures, including the transient, CORS, router and validator overlays. Artifact presence does not quantify method invocations or attribute a speedup to any particular optimization.

The host detached external networking before execution. Preflight confirmed loopback access. Both quiet checks found only loopback, no external routes and no unexpected processes. The prepared, measured and cleanup journals represent separate phases. The owned container was stopped and removed successfully. These checks cannot establish dedicated physical hardware or rule out all host scheduling interference.

## Original records and limits

The original [artifact](https://github.com/0x15f/elide/actions/runs/49055824526/artifacts/16651684805) contains 101,122,496 bytes and has SHA-256 `35cc01543ef30fbcf733b5917e116849ef393fc974862fc36de2cfe67741744d`. The independent audit verified all 15,575 ZIP members, 15,568 export manifest entries and 7,664 frozen inventory entries after execution. The [compact manifest](manifest.json) identifies every original record retained here. The compact export omits dependency trees, package archives and executable binaries. Runtime binary and library hashes are metadata only because the original ZIP excludes those binaries.

The [earlier failed Linux confirmation](https://github.com/0x15f/elide/actions/runs/49050621321), [first readiness failure](https://github.com/0x15f/elide/actions/runs/49049263944) and [older successful readiness](https://github.com/0x15f/elide/actions/runs/49049640600) remain separate records. No historical trials enter these estimates.
