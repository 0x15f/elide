# Variable arguments with the optional Rawdog helper

Compare the registered Elide implementation at 3eb78bb with the pinned 0x15f/rawdog 0.1.0 function on macOS arm64 with PHP 8.5.13. An identical imported call receives a variable alternating between two trusted SQL strings. Each iteration checks its expression value and accumulates a checksum. First-class callables receive a functional check before timing. Startup, registration, callables, generated code and HTTP are outside this estimate.

Run OPcache without JIT and then with tracing JIT using the existing [flags](../rawdog-expression/data/protocol.json). Each mode has 120 pairs of fresh processes, upstream first on even zero-based pairs and Elide first on odd pairs. Each process warms 4,096 calls and measures two million. Stop on any failure and preserve outputs. Keep all pairs, with no filtering or early decision. A ten-iteration Elide smoke check tested output before registration of this plan.

Estimate the geometric mean of paired Elide / upstream elapsed times. Compute a two-sided 95% interval on log ratios using sample standard deviation, divisor 119, and critical value 1.981. Report practical equivalence only if **both** intervals fall completely inside 0.95–1.05. This engineering margin is a choice for this checked loop. Exact equality cannot be inferred from finite timings. Report any advantage separately if an interval lies wholly below 1.

Run from the repository root with the matching dependencies, without an autoloaded rawdog function. Use a new output directory.

```sh
python3 -B benchmarks/rawdog-import/fallback.py --measure /tmp/fallback-new --helper /path/to/functions.php
```
