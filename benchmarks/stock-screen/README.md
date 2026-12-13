# Exploratory Linux HTTP comparison

This screen estimates the incremental effect of a new compiler revision over a previous Elide build. Both arms run stock mode. This cannot establish a gain over native Laravel or satisfy a formal confirmation gate.

The dedicated branch pins the previous and candidate commits before execution. Use the original workload, application export, persistent server and complete response checks from the confirmation source. Run 12 alternating pairs, fresh PHP workers, 1,024 internal warmups, 256 network warmups and 6,000 measured requests per worker over eight persistent connections. Each arm has the same 86 locked dependencies. The client and worker run in the same network-isolated container with the same PHP 8.5.13 tracing JIT and 64 MiB buffer.

Record every worker before aggregating. Stop on any failed check and retain partial output. Do not drop outliers. Compute candidate over prior throughput as prior time divided by candidate time within each pair, then report the geometric mean and a descriptive two-sided 95% paired log t interval with 11 degrees of freedom. Use this estimate to prioritize changes. Formal testing still requires a separate source freeze and preregistration.

[Run 49060367877](https://github.com/0x15f/elide/actions/runs/49060367877) failed workflow validation before any job started. The corrected workflow uses the checkout workspace for the scratch directory. Neither compiler revision nor the comparison changed.

## Result for 13a40af

The [completed screen](https://github.com/0x15f/elide/actions/runs/49060423371) compared the [guarded compiler branch](https://github.com/0x15f/elide/commit/13a40af9782deb140b9cef3004263f2ca8b2efc8) with [4fb6ba9](https://github.com/0x15f/elide/commit/4fb6ba95e49addd28e7bf213641c9a05ab390b3b). Both used Elide. The branch won 7 of 12 pairs. Its paired throughput ratio was **0.988×**, with a descriptive 95% interval of **0.910–1.072×**. This result is inconclusive. No observations were removed. All 144,000 measured and 6,144 network warmup responses passed the same client checks. The stock workload exercises the container, validation, routing and termination changes. It does not enable the Eloquent model or raw expression passes.

Run `python3 -B benchmarks/stock-screen/verify.py` to verify the [152 records](../../docs/experiments/results/stock-screen-13a40af) and recalculate all ratios. The [workflow](https://github.com/0x15f/elide/blob/e7a7d5e/.github/workflows/stock-screen.yml) pins both revisions, uses a common lockfile and invokes [screen.py](screen.py) in the offline measurement container. The [original ZIP](https://github.com/0x15f/elide/actions/runs/49060423371/artifacts/16652879711) has SHA-256 `ca9c5eb6045c2eaa100f444e13f797cf55a59026b427dcbc6019b0d4ec6deebf`. The retained digest and count checks cannot replay individual response bodies after measurement.
