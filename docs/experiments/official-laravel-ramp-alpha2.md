# Released Elide alpha.2 on the official Laravel ramp workload

**Both variants were heavily overloaded across the full ramp. Elide completed fewer successful requests overall.** Its selected ten-second window had more successful completions and lower latency, but that window does not establish sustained capacity or a causal speedup. The full-run failures and dropped arrivals are essential to interpreting the result.

This is one native-then-Elide pair using the [official Laravel workload at revision 820bd6cde24f4b7cd7d0956874f724309ea0cb3e](https://github.com/laravel/laravel-framework-benchmarking-2026/tree/820bd6cde24f4b7cd7d0956874f724309ea0cb3e), locally hosted on shared Docker/OrbStack infrastructure. The official ramp increases offered load from 1 to 2,000 RPS over 1,200 seconds with a five-second request timeout. This is not a Laravel Cloud reproduction.

## Whole-run outcome

| Audited load evidence, including late completion samples | Native | Elide |
| --- | ---: | ---: |
| Successful HTTP requests | 59,598 | 59,326 |
| HTTP failures, all timeout code 1050 | 268,931 | 272,244 |
| Failed response checks | 537,862 | 544,488 |
| Dropped arrivals | 872,067 | 869,027 |
| HTTP 5xx | 0 | 0 |
| Observed load HTTP outcomes | 328,529 | 331,570 |
| Response checks performed | 657,058 | 663,140 |
| Observed HTTP outcomes + dropped arrivals | 1,200,596 | 1,200,597 |
| Command wall time, seconds | 1,205.639 | 1,205.582 |
| Whole-load latency p50, ms | 5,000.812319 | 5,000.862560 |
| Whole-load latency p95, ms | 5,005.784206 | 5,003.853393 |
| Whole-load latency p99, ms | 5,145.053090 | 5,012.173542 |

Elide recorded **272 fewer successes** and **3,313 more timeouts**, alongside 3,040 fewer dropped arrivals. Zero HTTP 5xx does not imply a healthy run: timeout responses have status zero, while successful responses have status 200. Most attempted requests timed out; whole-run duration percentiles include failures and are dominated by the five-second timeout. The data do not support describing the full ramp as an Elide performance win.

The nominal continuous ramp integral is 1,200,600 arrivals per variant. The observed request-plus-drop counters above differ slightly and are retained as measured rather than replaced by that theoretical integral. Dropped arrivals represent work the generator could not start; they are separate from requests that started and timed out. Neither failures nor drops are discarded.

Native command timestamps were **2026-12-12 18:46:07.740–19:06:13.379 UTC**; Elide timestamps were **19:06:40.391–19:26:45.973 UTC**. These boundaries include setup and completion/drain time. They do not independently establish the exact start of the load scenario.

## Selected completion windows

The frozen rule chooses the full ten-second command-anchored window with the most successful completions among windows with zero HTTP failures; ties select the earliest. Failed checks and dropped arrivals are reported separately and do not disqualify a window. It is therefore possible for the selected window to contain dropped arrivals, as native does here.

| Selected window | Native | Elide |
| --- | ---: | ---: |
| Zero-based index | 10 | 10 |
| Elapsed time from command start | 100–110 s | 100–110 s |
| Start UTC | 18:47:47.740 | 19:08:20.391 |
| End UTC | 18:47:57.740 | 19:08:30.391 |
| Successful completions | 1,528 | 1,667 |
| Successful completion rate, RPS | 152.8 | 166.7 |
| HTTP failures | 0 | 0 |
| Failed checks | 0 | 0 |
| Dropped arrivals | 112 | 0 |
| Latency p50, ms | 3,583.682306 | 473.022313 |
| Latency p95, ms | 4,159.435421 | 819.711136 |
| Latency p99, ms | 4,184.125186 | 870.901219 |

The observed completion-window ratio is **166.7 / 152.8 = 1.090969**, about **9.10%**. This is a descriptive ratio of two selected windows, not sustainable throughput, maximum capacity, a paired confidence interval or a causal estimate. Requests may start before the window and complete inside it. The selection optimizes completion count under its eligibility rule rather than measuring a stable load level or common latency target. Its local advantage coexists with Elide's lower whole-run success count.

All complete ten-second windows were candidates, including any completion/drain windows permitted by the frozen method. Both winners fall within the nominal command-anchored 1,200-second interval; no late window was removed after seeing results. Each command supplies 120 full windows. **All late partial-tail evidence remains included in whole-run totals:** native has 1,520 late HTTP outcomes, 3,040 late checks and 280 late drops; Elide has 1,552 late HTTP outcomes, 3,104 late checks and 193 late drops. There are no early out-of-window samples. Late outcomes also retain their duration and other HTTP/iteration metrics. Partial windows do not compete in selection.

## Runtime and verification scope

Both variants use PHP **8.5.13**, Laravel **13.42.0**, Octane **2.24.0**, four FrankenPHP workers, `max_requests=500`, OPcache and OPcache CLI enabled, JIT disabled, MySQL **8.4** and k6 **2.3.0**. Elide is the released **v0.1.0-alpha.2** package pinned to [`3f99156d3a6e47edd0acbfb06f3b88b0ccbc7020`](https://github.com/0x15f/elide/commit/3f99156d3a6e47edd0acbfb06f3b88b0ccbc7020), with its default passes and intrinsics. Compilation precedes the load test. The same application and dependency lock are used in both modes.

The seeded application contains ten authors and 200 chirps. The official mix is latest feed 50%, next feed 20%, previous feed 10% and detail 20%, over private Docker HTTP with gzip. The application, database and generator share one host/VM: arm64 Linux on OrbStack with five VM CPUs and 8,393,412,608 bytes VM memory. This setup can introduce shared resource contention.

The official script verifies status, response schema, gzip encoding and detail ID. It does not compare exact payloads or establish feed ordering, uniqueness or correct page selection for every load response. A separate untimed six-endpoint canonical native/Elide parity check passed before these load runs; it is not exact-payload verification of every response during the ramp. Reported failed checks count individual check failures and are distinct from failed HTTP requests. Whole-run check totals reconcile at two per HTTP outcome; individual timestamp windows can straddle check and HTTP events.

**CPU and memory metrics are unavailable.** Optional stats lack timestamps sufficient to validate exact-window coverage. VM resource capacity is not measured utilization; no CPU, memory or efficiency advantage is claimed. The ramp used a frozen Docker diagnostic logging policy (`json-file`, 10 MiB × three files); server diagnostics may rotate, while uncapped primary k6 evidence supplies outcomes, checks and drops. Diagnostic log gaps do not change those primary counts. The retained k6 stderr logs are roughly 35 MB per variant and contain extensive timeout warnings consistent with the overloaded primary outcomes. They are part of the disclosure; large warning logs and raw samples are intended as external evidence assets rather than bulk Git content.

## Relationship to the other results

The earlier synthetic experiment's **+69.93% paired geometric mean** applies to its custom persistent single-worker synthetic loopback workload and configuration. It cannot be transferred to this database-backed official FrankenPHP/Octane workload. The separate [official steady report](official-laravel-steady-alpha2.md) also showed higher observed whole-run p50/p95/p99 latency with Elide at fixed 50 RPS, with no throughput-gain inference possible at that offered rate. Neither result is pooled with this ramp.

Only one ordered ramp pair was run; there is no counterbalanced repeat, confidence interval or basis to attribute differences solely to Elide. The previous failed steady infrastructure attempt remains disclosed in the steady report: its native raw samples were lost before export, and Elide never started. It contributes no samples here.

## Evidence and provenance

The independent audit recomputed every full window and whole-run metric from privately retained raw data, matched the public summarizer and validated primary evidence durability, hashes and statuses. Public aggregates, audit metadata and checksums are available; the four large raw sample and warning-log files are not available for public download pending explicit publication approval. Its audit timestamp is **2026-12-12 19:29:45.471312 UTC**. Original raw samples retain all failures, drops and partial-tail metrics.

| Original evidence | SHA-256 |
| --- | --- |
| Native compressed raw samples | `4c12bef0a5844c14f62d413b360d7b6854be2688d8ddeaf49114767e99ee2e9c` |
| Elide compressed raw samples | `5eb52ce08e6191e9e4f8c14781c5824df499bbaef404875d747bdad30b35ba8e` |
| Official upstream workload | `29e9c9deea8cf5d71d650011139c5f516e92e4a97418e78d97a6c0bcaa8c0ead` |
| Dependency lock | `1d00eed2f6b0baba6e5608b521282295a0dcf7b06240b539f56f680a4989d9dd` |
| Frozen common configuration | `02a85d86ea80b4d0c568bce1d9e342c776b88e8c744f7fed008244211b0e11d5` |
| Independent auditor script | `08b49eec43f890970868be7eb0304ee8174b9978b19bc43d899da556f880e4ad` |

The [evidence manifest](results/official-laravel-ramp-alpha2/evidence-manifest.json), [path-only redacted derived audit](results/official-laravel-ramp-alpha2/independent-ramp-audit.path-only-redacted.DERIVED.json), [auditor script](results/official-laravel-ramp-alpha2/elide-official-ramp-independent-audit.py) and [protocol manifest](results/official-laravel-ramp-alpha2/protocol-manifest.json) accompany the reviewed report. The [frozen benchmark harness](https://github.com/0x15f/elide/tree/ca95c3db8af8b8a1bbcc3afe2102f142ed6bc034/benchmarks/upstream-laravel) documents reproduction; its source and the pinned upstream revision enable rerunning the experiment, but they do not substitute for downloading the original raw data. No raw-download link is presented because none of the four files has been uploaded. Any path-redacted audit is a labeled derivative linked to the original hash, not represented as original bytes. Private generator mount paths and upstream workload source bodies are withheld; the [upstream workload source](https://github.com/laravel/laravel-framework-benchmarking-2026/blob/820bd6cde24f4b7cd7d0956874f724309ea0cb3e/k6/benchmark.js) remains identified by its revision and hash. Any later approved external publication must preserve these exact hashes and the manifest's original-file linkage.

The following exact originals are retained privately pending explicit publication approval. Their hashes identify retained bytes; they do not indicate public availability.

| Pending original | Bytes | SHA-256 |
| --- | ---: | --- |
| Native `samples.json.gz` | 62,591,360 | `4c12bef0a5844c14f62d413b360d7b6854be2688d8ddeaf49114767e99ee2e9c` |
| Elide `samples.json.gz` | 63,460,118 | `5eb52ce08e6191e9e4f8c14781c5824df499bbaef404875d747bdad30b35ba8e` |
| Native full `k6.stderr.txt` warning log | 34,663,230 | `9487bb48cad3066935b82f793d32381b63dee462fed4062cde081cedc1b3ec95` |
| Elide full `k6.stderr.txt` warning log | 35,088,668 | `0995a5f8f41628a0a36eb29a2bf64c5c5b71a2b023058670d46e742953f15b45` |

These four data files await publication authorization and have not been uploaded. Published aggregate and metadata files remain useful for inspecting reported counts and provenance, while independent public recomputation from the original raw samples remains unavailable until publication is approved and completed.
