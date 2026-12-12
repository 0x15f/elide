# Official Laravel benchmark integration

This harness pins [Laravel's 2026 benchmark](https://github.com/laravel/laravel-framework-benchmarking-2026/tree/820bd6cde24f4b7cd7d0956874f724309ea0cb3e) and downloads its unchanged k6 workload into the private run directory. It compares its Laravel PHP application with native boot and with published Elide `0.1.0-alpha.2` activated. Both modes use the same application image, augmented Composer lock, MySQL database, cached configuration/routes, PHP settings, four Octane/FrankenPHP workers, and worker restart policy. Only `ELIDE_UPSTREAM_MODE` changes.

Prerequisites: Python 3, Git, Docker with Compose, public registry/network access, and enough free memory for an app (4 GiB), MySQL (4 GiB), and k6 (8 GiB) limits. Limits are ceilings rather than reservations. The runner creates a unique project, dedicated volumes, generated credentials and a random loopback-only HTTP port. It never reads a host `.env`, uses an existing database, or mounts a host project into a container.

```sh
python3 benchmarks/upstream-laravel/run.py prepare
# Use the printed state.json path in each following command.
python3 benchmarks/upstream-laravel/run.py setup --state /tmp/.../state.json
python3 benchmarks/upstream-laravel/run.py parity --state /tmp/.../state.json
python3 benchmarks/upstream-laravel/run.py preflight --state /tmp/.../state.json
python3 benchmarks/upstream-laravel/run.py freeze --state /tmp/.../state.json
# Run only while the benchmark host has exclusive CPU access.
python3 benchmarks/upstream-laravel/run.py run --state /tmp/.../state.json --profile steady --pairs 2
python3 benchmarks/upstream-laravel/run.py run --state /tmp/.../state.json --profile ramp --pairs 2
python3 benchmarks/upstream-laravel/run.py cleanup --state /tmp/.../state.json
```

Setup installs the pinned app lock, then adds the exact published Elide release from Packagist to the shared dependency graph. It records the original and augmented lock hashes, release reference, runtime versions, INI and seed counts. Activation requires release reference `3f99156d3a6e47edd0acbfb06f3b88b0ccbc7020`. Untimed parity checks verify the generated application actually activates and compare response status, JSON, gzip, content type and Vary across feed pages, detail reads and a missing ID. Compilation/verification logs and parity evidence remain in the private temporary run directory.

The unchanged profiles are 50 RPS for five minutes and a 20-minute ramp from 1 to 2,000 RPS. Runs alternate AB/BA order. Each invocation creates a fresh attempt directory; it never overwrites an earlier run. The generator bind-mounts only its dedicated output directory, so compressed samples, summary, stderr, version, timestamps and workload exit status are written directly to the host. Host attach stdout/stderr and terminal status are also retained. Optional telemetry is captured as raw bytes and cannot make primary evidence cleanup fail. Missing or corrupt request evidence, an OOM kill, a nonzero generator exit, or post-run protocol drift fails the attempt and preserves its container for recovery. Successful containers are removed only after evidence validation. Failed containers are outside Compose cleanup; use their recorded IDs for manual recovery and removal after retaining the evidence. The runner uses k6 `2.3.0`, an empty config, the original request mix and raw JSON output. Follow `protocol.json` for 10-second-window aggregation; report HTTP failures, failed checks and dropped arrivals separately. Two pairs are a reproduction starting point, not evidence of statistical confidence. Keep raw samples and increase paired trials before making a performance claim.

Local transport is HTTP over a private Docker network, with Caddy gzip enabled for all response sizes to satisfy the upstream compression preflight. Both modes receive identical transport settings. This differs from Laravel Cloud's public HTTPS, edge compression, separate physical load generator and managed database; local absolute numbers must not be compared with the historical Cloud table. Rust/Go source settings and current execution constraints are recorded in `baselines.json`; no Rust/Go measurements are implied by this harness.

PHP/Composer build bases are pinned by digest; runtime image tags are resolved at setup and their image identities are frozen before load. Retain the manifest with evidence when publishing results. Container images/toolchains may change independently of the pinned application. This benchmark is separate from Elide's synthetic benchmark evidence and makes no claim that its measured improvement transfers to this application.

The [official steady alpha.2 report](../../docs/experiments/official-laravel-steady-alpha2.md) records the completed fixed-rate pair and its retained latency outlier; it establishes no throughput gain. No ramp or cross-language result is available yet. Optional Rust/Go container helpers are preparation tools; those baselines remain unmeasured until their own payload and workload checks pass.

Docker diagnostic logs use the same `json-file` policy for the owned app, MySQL and generator containers: `max-size=10m`, `max-file=3` (about 90 MB nominal aggregate before rotation overshoot). Available app/database logs are archived before recreation. Older server diagnostics may rotate; they are not the source of HTTP failure counts. Primary host-bound k6 samples, summary, stderr, attach logs, exit/status and inspection evidence remain uncapped and retained. The primary validation record hashes its enumerated workload files; publication manifests separately inventory exported evidence. This logging-only profile change requires fresh parity/preflight, effective log-driver proof and a new frozen manifest; it does not alter the workload or runtime optimization settings.

For an existing owned setup, `prepare-logging --state ...` stages a unique private Compose candidate without changing live configuration. After the exclusive setup slot is granted, `apply-logging --state ... --logging-config ...` archives existing logs, verifies that only logging policy changed, and recreates only the owned services. Then run parity, preflight and freeze before any load. Prior evidence and original manifests remain retained.
