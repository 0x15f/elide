# Preregistered Octane HTTP comparison with CLI defaults

This experiment asks how much the unmodified CLI configuration changes throughput for an application already using Rawdog. The [release proposal](https://github.com/0x15f/elide/commit/73d29254a70fe9063c3bcdd772ab6a70eb878c49) reports `0.1.0-alpha.5` and format 97. The [reconstruction](../../../tools/stable/restore_alpha5.py) recreates its exact Git object. Installation uses that archive. The experiment makes no claim about availability on Packagist.

## Fixed design

- One manual [workflow](../../../.github/workflows/octane-default-http.yml) dispatch on main runs one Linux x64 runner per extension. Analyze Swoole 6.3.1 and OpenSwoole 26.11.1 separately. Both use PHP 8.5.13 with CLI OPcache, tracing JIT and a 64 MiB buffer, Laravel 13.46.0, Octane 2.27.0 and SQLite. The load generator shares the server's host.
- Both arms require Rawdog 0.1.0 and retain all three helper calls. Require identical versions and source and distribution references for all 78 shared packages. The only added packages are Elide and its parser. Both use the same cached bootstrap steps. The candidate runs `elide init`, `compile --json` and `verify --json` with no config edits. The only passes are `container` and `facades`, with no intrinsics. Constructor resolution remains native.
- Reuse the [paired protocol](../README.md) with the original [workload](../fixture/Workload.php), [client](../client.py), [schedule and estimator](../analyze.py) and [runner](../run.py) byte-for-byte. The [adapter](experiment.py) checks their identities before creating a temporary copy. It adjusts installation, health expectations and post-timing reflection targets only.
- Use 20 pairs per extension, starting with native then Elide and reversing order in every subsequent pair. Use a fresh offline container and one HTTP worker per sample. Check 256 warmups and 5,000 measured responses each over eight connections. The request mix is 60% feeds with 20 rows, 20% item reads and 20% validated POSTs. Check 210,240 responses per extension, including warmups.
- After each timer, require the same PID and generation, exactly 5,256 requests, and the correct owner, location and file hash for facade dispatch, facade root lookup, container resolution and callback dispatch. Expect native framework files in the baseline and generated files matching the Elide manifest in the candidate. Method ownership cannot establish which internal branches executed.
- Report all pair ratios, the geometric mean of native elapsed time divided by candidate elapsed time, and the conservative one-sided 95% lower bound obtained by subtracting 1.96 sample standard errors from the mean log ratio and exponentiating. Claim improvement for an extension only when its bound exceeds 1.00. The inherited 0.95 noninferiority flag permits a 5% loss. A claim across both extensions requires both bounds to pass. Never pool the runners or infer gains for a different profile.
- Keep every attempt, including errors. No dropping samples, peeking before a job terminates, favorable reruns or timing claims from incomplete jobs. A local ARM64 single-pair Swoole smoke checked installation, both profiles and all four method sources before preregistration. Its timings are excluded.

## Verification

Run from a full checkout of the workflow commit. Use an extracted artifact root with the original locks, source manifest, parity report and results. Server and setup logs are unnecessary for offline replay.

```sh
python3 -B -m unittest discover -s benchmarks/octane/default-http
OCTANE_EXTENSION=swoole python3 -B benchmarks/octane/default-http/experiment.py verify /path/to/swoole
OCTANE_EXTENSION=openswoole python3 -B benchmarks/octane/default-http/experiment.py verify /path/to/openswoole
```

The verifier checks stored identities, status, aggregate response digests, worker ownership records and timing statistics. Rechecking the raw HTTP bodies and installed files requires a fresh execution.

## First Linux result

The [first dispatch](https://github.com/0x15f/elide/actions/runs/49124409375) used the [published plan](https://github.com/0x15f/elide/blob/df8ceb7fd6c3d3deb91fca84b9d0bd2d25d31054/benchmarks/octane/default-http/README.md). Native Laravel and the alpha.5 proposal both loaded Rawdog 0.1.0. Each runner used its own CPU, so the arm medians describe that runner only. Paired changes use all 20 paired throughput ratios per extension.

| Extension | Native median req/s | Defaults median req/s | Paired change | Conservative 95% lower bound | Pairs won |
| --- | ---: | ---: | ---: | ---: | ---: |
| [Swoole 6.3.1](ci49124409375/swoole/results/summary.json) | 458.30 | 456.54 | -0.71% | -1.38% | 7/20 |
| [OpenSwoole 26.11.1](ci49124409375/openswoole/results/summary.json) | 606.84 | 600.54 | -0.45% | -0.95% | 8/20 |


Both point estimates were slightly negative. Both lower bounds cleared the 5% noninferiority threshold. Neither extension demonstrated a throughput improvement.

All 400,000 measured responses and 20,480 warmups passed. The post-timer checks verified all four framework methods on each of 80 fresh workers. The CLI left constructor resolution native. These results cover this fixture and these two passes. The [experimental profile](../../../docs/experiments/octane-0a7cbc8.md) included additional passes and removed Rawdog from the candidate. Separate experiments cannot quantify the contribution of an individual pass.

Each bundle retains 212 original files, including package locks, protocol and source identities, health checks, response digests, method identities, elapsed times and the analyzer summary. Setup and server logs are omitted.

- [Swoole 6.3.1 artifact](https://github.com/0x15f/elide/actions/runs/49124409375/artifacts/16680448709) with ZIP SHA-256 `5befbae26389b2cfa0e5df91a25f4261e9a6aad3d17f9d42e2a25bb613486cc0`.
- [OpenSwoole 26.11.1 artifact](https://github.com/0x15f/elide/actions/runs/49124409375/artifacts/16680806932) with ZIP SHA-256 `a97ae8391f0718570a49fba62754bdf7e3ccddadea5177fb74d215522eacb52b`.

Replay the retained evidence from the repository root.

```sh
for ext in swoole openswoole; do
  OCTANE_EXTENSION="$ext" python3 -B benchmarks/octane/default-http/experiment.py verify \
    "benchmarks/octane/default-http/ci49124409375/$ext"
done
```
