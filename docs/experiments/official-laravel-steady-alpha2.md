# Released Elide alpha.2 on the official Laravel steady workload

**Both modes completed the fixed 50 requests/second workload without failures. This single pair does not demonstrate a throughput gain.** Elide's whole-run p50, p95 and p99 latencies were higher in this observation, and its busiest completion window included substantial latency outliers. The evidence supports reporting completion and observed latency, without a peak-capacity or causal speedup claim.

This uses the [official Laravel benchmarking application and k6 workload at revision 820bd6c](https://github.com/laravel/laravel-framework-benchmarking-2026/tree/820bd6cde24f4b7cd7d0956874f724309ea0cb3e), locally deployed on Docker/OrbStack. It is not a Laravel Cloud reproduction. The released Packagist package is **0x15f/elide v0.1.0-alpha.2**, source [`3f99156d3a6e47edd0acbfb06f3b88b0ccbc7020`](https://github.com/0x15f/elide/commit/3f99156d3a6e47edd0acbfb06f3b88b0ccbc7020), not an unpublished development candidate.

## Completed pair

The completed attempt is `attempt-steady-e37ba65e406f`: one native run followed by one Elide run. Each offered 50 requests/second for five minutes. Native ran on 2026-12-12 from 17:54:35.799 to 17:59:36.264 UTC; Elide ran from 17:59:44.806 to 18:04:45.121 UTC. These are command boundaries, including completion overhead, rather than exactly 300-second arrival windows.

| Whole-run load evidence | Native | Elide |
| --- | ---: | ---: |
| Successful requests | 15,000 | 15,000 |
| Failed HTTP requests | 0 | 0 |
| Failed response checks | 0 / 30,000 | 0 / 30,000 |
| Dropped arrivals, all phases | 0 | 0 |
| HTTP 5xx | 0 | 0 |
| Timeout code 1050 | 0 | 0 |
| Load latency p50, ms | 9.541451 | 9.888619 |
| Load latency p95, ms | 18.445227 | 18.714847 |
| Load latency p99, ms | 89.309793 | 128.843573 |

The independent audit recomputed these latency percentiles from all phase=load duration samples, including failures if present; there were none. The native and Elide request generators each completed the offered 15,000 requests. Because the input rate is capped at 50 RPS, this experiment does not measure maximum sustainable throughput, provide a throughput improvement percentage or establish a 60% target. It contains one ordered pair, with no repeated-pair confidence interval or counterbalanced order.

## Selected ten-second windows and outliers

The frozen reporting rule selects the full ten-second window with the most successful completions, choosing the earliest tied window. Windows are aligned to each recorded start timestamp. It does not select the window with the best latency.

| Selected-window result | Native | Elide |
| --- | ---: | ---: |
| Window index, zero based | 1 | 4 |
| Start UTC | 17:54:45.799 | 18:00:24.806 |
| End UTC | 17:54:55.799 | 18:00:34.806 |
| Successful completions | 500 | 571 |
| Successful completion rate, RPS | 50.0 | 57.1 |
| Failed HTTP / checks / dropped arrivals | 0 / 0 / 0 | 0 / 0 / 0 |
| Latency p50, ms | 9.093195 | 10.074287 |
| Latency p95, ms | 17.776108 | 1,001.934783 |
| Latency p99, ms | 24.328926 | 1,313.950735 |

**57.1 completion RPS is not a 14.2% throughput gain.** Elide's preceding full window contained 429 completions (42.9 RPS), followed by 571: together they contain 1,000 completions over 20 seconds, exactly 50 RPS. The completion-time redistribution and high tail latencies remain part of the reported result; they are not excluded. This does not identify the cause of the delay.

Native's first full window contained 486 completions and its other 29 windows each contained 500. Elide's first contained 491; indices 3 and 4 contained 429 and 571; all other full windows contained 500. Fourteen native and nine Elide load outcomes lie outside the 30 full windows and remain included in whole-run totals. No partial window enters selected-window competition.

The original k6 summary also records the following rounded duration statistics. These summaries include the two setup requests as well as load, so their aggregate percentile values differ slightly from the audited load-only table above. All reported tails are retained.

| k6 duration summary | Native | Elide |
| --- | --- | --- |
| Aggregate mean / min / max | 12.62 / 1.38 / 710.49 ms | 19.57 / 1.35 / 1,830 ms |
| Aggregate p90 / p99.9 | 15.29 / 499.36 ms | 15.77 / 1,360 ms |
| Detail mean / p50 / p95 / p99 / p99.9 / max | 7.77 / 4.18 / 13.57 / 35.03 / 438.42 / 619.26 ms | 15.18 / 4.61 / 14.16 / 108.99 / 1,430 / 1,510 ms |
| Latest feed mean / p50 / p95 / p99 / p99.9 / max | 13.09 / 9.62 / 17.48 / 82.58 / 504.92 / 710.49 ms | 19.96 / 9.83 / 17.24 / 132.49 / 1,330 / 1,830 ms |
| Next feed mean / p50 / p95 / p99 / p99.9 / max | 14.83 / 10.95 / 20.41 / 94.53 / 563.48 / 621.59 ms | 21.42 / 11.02 / 20.14 / 121.57 / 1,430 / 1,550 ms |
| Previous feed mean / p50 / p95 / p99 / p99.9 / max | 15.50 / 11.48 / 21.36 / 96.29 / 489.55 / 631.50 ms | 22.72 / 13.16 / 21.67 / 111.19 / 1,250 / 1,330 ms |

The full summaries retain additional p90/min and HTTP blocked/connect/send/wait/receive components. k6 `http_req_duration` measures sending, waiting and receiving, rather than including connection setup or blocked time. The transport is plain private Docker HTTP with gzip; TLS latency is absent.

## Runtime, settings and application

Both modes use the same PHP **8.5.13**, Laravel **13.42.0**, Octane **2.24.0**, MySQL **8.4**, k6 **2.3.0**, dependency lock and application. FrankenPHP has four workers, `max_requests=500`; OPcache and OPcache CLI are enabled, and JIT is disabled. The Docker VM reports arm64/aarch64 Linux on OrbStack, five CPUs and 8,393,412,608 bytes total VM memory. These are VM resources, not measured per-process utilization.

The application is seeded with ten authors and 200 chirps. The official request mix is latest feed 50%, next feed 20%, previous feed 10% and chirp detail 20%. The official script checks HTTP status, response schema, gzip encoding and detail ID. These checks do not establish exact payload equality, feed ordering, uniqueness or the correct page for every load response. A separate untimed canonical parity check compared native and Elide responses across six endpoints; it does not extend exact-payload verification to all 30,000 load responses. The application, database and load generator share the local host, so resource contention and transport differ from separately hosted infrastructure.

Elide uses its released alpha.2 default configuration: sources `app`, output `.elide`; passes `container`, `methods`, `controllers`, `routes`, `pipelines`, `events`, `jobs`, `validators`, `resolution`, `graphs`, `eloquent`, `models`, `serializers`, `helpers`, `facades`, `config`; intrinsics `framework.stock-helpers`, `graphs.stages`, `graphs.pure`, `graphs.instances`, `http.middleware`. Compilation and serving are separate, with compilation outside load timing. This is not a hand-selected subset of compiler passes. The mode switch chooses native Laravel or Elide's generated application while keeping the upstream dependency graph authoritative.

**CPU and memory results are unavailable.** Optional Docker stats were retained, but lack per-sample timestamps, preventing exact-window coverage validation. No CPU savings, memory savings or efficiency conclusion can be derived from them. Post-run read-only diagnostics found the generated application and framework dispatcher overlay. The app container had no recorded container restart or OOM, but container lifecycle and absent worker log events do not prove PHP workers never recycled or explain the latency outliers.

## Prior infrastructure failure remains disclosed

An earlier attempt using the original harness did not complete a pair. Its native k6 process returned, but the harness encountered a telemetry JSON decoding error and then `subprocess.TimeoutExpired` in `stats.wait(timeout=10)`. Cleanup removed the k6 container before `/results` export. **The native raw request samples and workload exit code were lost; the Elide trial never started.** The missing evidence prevents independently reconstructing or reporting that attempt's performance. It is an infrastructure failure, not a successful native result, and contributes no samples to this completed pair.

The repaired harness exports and verifies primary k6 evidence before telemetry cleanup and makes telemetry nonfatal. A newly frozen attempt retained both completed runs. This disclosure preserves the earlier failure rather than treating the completed pair as the only launch.

## Evidence and audit

The [independent audit, with two private directory strings redacted](results/official-laravel-steady-alpha2/independent-steady-audit.path-only-redacted.DERIVED.json), at 18:11:43.243125 UTC matched the public summarizer exactly, validated primary durability checks/status and recomputed all window counts and whole-run results. [Pre-run](results/official-laravel-steady-alpha2/prerun-freeze.json) and [post-run](results/official-laravel-steady-alpha2/postrun-freeze.json) freeze records retain source/configuration identity. The [evidence manifest](results/official-laravel-steady-alpha2/evidence-manifest.json) inventories all 38 original files with SHA-256 and byte length: 32 are published verbatim and six original bodies are withheld: four contain private paths and two are upstream workload source copies whose redistribution is prohibited by the harness notice. The upstream source is identified by its linked revision and workload hash instead. It also links the clearly labeled derived audit to the exact original. Only its two `run_directory` strings were replaced; the derived file is not represented as the original bytes. Evidence links point to the published bundle below.

| Evidence | SHA-256 |
| --- | --- |
| [Native raw request samples](results/official-laravel-steady-alpha2/steady-00-native/samples.json.gz) | `8bd99b9a02b1d5fef4c85c9917e972896ee4ed30884a6b710b6f17d237e0d268` |
| [Elide raw request samples](results/official-laravel-steady-alpha2/steady-00-elide/samples.json.gz) | `2099565d6e669bd02967cbb8ab23c2d416d485b72268009aa1cd8f7c6d90e351` |
| Official workload | `29e9c9deea8cf5d71d650011139c5f516e92e4a97418e78d97a6c0bcaa8c0ead` |
| Installed dependency lock | `1d00eed2f6b0baba6e5608b521282295a0dcf7b06240b539f56f680a4989d9dd` |
| Original upstream lock | `6e32c7b2e27d5de550a6f0b99bcd0cbecd269448c81e4bace08ebcc2780c54bf` |
| Frozen common configuration | `11314060d137280914a0732bde542769112176b61f30ba88865c78a5451f5e54` |
| Independent auditor script | `cbe429c1ae088d4b42f40b100841e77578b57579297838089b98f9076ded1d44` |

The withheld original bodies remain identifiable without publishing private directories or redistributing upstream workload source:

| Withheld original | Original bytes | Original SHA-256 |
| --- | ---: | --- |
| `attempt-status.json` | 632 | `134ef0e4983baa14fad0a75f99f61ece8a1d491d6ea63a8a14c4dd801c91b265` |
| `independent-steady-audit.json` | 20,031 | `5c9fbbb5a9587e780736160bd348a2b3b9c3ded2be5ca1d7d84f33b723dd5d15` |
| `steady-00-native/generator-inspect.json` | 8,009 | `bcb894b59e3874ac20a3e6e58fd2386a06ba8056850c7aebc1eb4d799f7539a2` |
| `steady-00-elide/generator-inspect.json` | 8,007 | `478fb4c692a15bc7cc6319b32160e6ebce364758b62c356464d0eda17628695f` |

| `steady-00-native/benchmark.js` | 6,862 | `29e9c9deea8cf5d71d650011139c5f516e92e4a97418e78d97a6c0bcaa8c0ead` |
| `steady-00-elide/benchmark.js` | 6,862 | `29e9c9deea8cf5d71d650011139c5f516e92e4a97418e78d97a6c0bcaa8c0ead` |

The manifest supplies the original-to-derived linkage and derived checksum. Additional published evidence includes the [protocol manifest](results/official-laravel-steady-alpha2/protocol-manifest.json), [auditor script](results/official-laravel-steady-alpha2/independent-steady-audit.py), [native summary](results/official-laravel-steady-alpha2/steady-00-native/summary.txt), [Elide summary](results/official-laravel-steady-alpha2/steady-00-elide/summary.txt), [native status](results/official-laravel-steady-alpha2/steady-00-native/status.json) and [Elide status](results/official-laravel-steady-alpha2/steady-00-elide/status.json). The [prior infrastructure failure record](../../benchmarks/upstream-laravel/failed-attempts.json) is retained separately; it does not add load samples to this pair. This evidence concerns the fixed steady profile only; no ramp, peak-capacity or cross-runtime result is implied.
