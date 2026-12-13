# Synthetic kernel CPU diagnostic

Run only on a Linux x86-64 host with Git history, Bash, curl and Docker. From the checkout root, use `bash benchmarks/kernel-profile/run.sh --profile /tmp/kernel-profile-001` with a new directory. The separate manual workflow requires the profile box to be checked and the workflow to exist on the default branch. It never runs on push. Results include public synthetic symbols, so use a private runner or the local command if artifacts must remain private.

The application worker, SDK source and Composer lock come from a7e952c017fa1eacbd1c47b7aa8d67f56e8212d0. The build extends the original screen image recipe with the SHA-256 pinned PECL Excimer 1.2.6 release. The extension loads only in the two profiled CLI processes. The apt repository can change between builds. Compare input hashes and the resulting Docker image ID in results.

An offline export creates the original cached-graphs fixture. Each arm starts in a fresh PHP process using the original worker through its readiness checks. Only the two profiled processes share a 175-second timeout. Each runs 1 cold cycle, 1,024 warmups and 50,000 sampled cycles. Every cycle checks the HTTP status and exact payload including the scope sequence. Each cumulative SHA-256 must equal the independently constructed expected digest. A failed stage invalidates the diagnostic. Only trust both arms if stage is completed and status.json has completed set to true.

The 5 ms CPU timer brackets the original application loop, including request creation, termination, scope reset, response verification and hash updates. OPcache and tracing JIT are checked before, during and after sampling. No DI microbenchmarks, socket clients, transport, confirmations or acceptance rules run here.

The two mode files contain event-weighted root-to-leaf collapsed stacks and leaf and inclusive counts. Recursion counts once per event for inclusive attribution. An event can overrun its timer, so event counts may exceed sampled stack entries. PHP safepoints, JIT and internal callees affect attribution. Names are filtered and closure locations merged. Never infer HTTP throughput, relative speed, latency or production impact from these counts.

## Run history

[Run 49067119181](https://github.com/0x15f/elide/actions/runs/49067119181) failed before Python could open the profiling script. With Linux capabilities dropped, the container user lacked access to the runner-owned private directory. The [three retained files](../../docs/experiments/results/kernel-profile-49067119181) record the image, inputs and failed stage. The [ZIP](https://github.com/0x15f/elide/actions/runs/49067119181/artifacts/16656207417) SHA-256 is `84bcbe567cef5c3fe21016e5ded31ad37f3934d3f3f1de14c811eb61df4c64a1`. No CPU samples were collected.

The corrected launcher runs the dependency installation and sampler under the directory owner's UID and GID. The sampling container retains its read-only filesystem, isolated network and dropped capabilities.
