# Exploratory Linux HTTP comparison

This screen estimates the incremental effect of a new compiler revision over a previous Elide build. Both arms run stock mode. This cannot establish a gain over native Laravel or satisfy a formal confirmation gate.

The dedicated branch pins the previous and candidate commits before execution. Use the original workload, application export, persistent server and complete response checks from the confirmation source. Run 12 alternating pairs, fresh PHP workers, 1,024 internal warmups, 256 network warmups and 6,000 measured requests per worker over eight persistent connections. Each arm has the same 86 locked dependencies. The client and worker run in the same network-isolated container with the same PHP 8.5.13 tracing JIT and 64 MiB buffer.

Record every worker before aggregating. Stop on any failed check and retain partial output. Do not drop outliers. Compute candidate over prior throughput as prior time divided by candidate time within each pair, then report the geometric mean and a descriptive two-sided 95% paired log t interval with 11 degrees of freedom. Use this estimate to prioritize changes. Formal testing still requires a separate source freeze and preregistration.

[Run 49060367877](https://github.com/0x15f/elide/actions/runs/49060367877) failed workflow validation before any job started. The corrected workflow uses the checkout workspace for the scratch directory. Neither compiler revision nor the comparison changed.
