# Exploratory kernel comparison: no demonstrated gain

The [complete audited report](results/kernel-b22-vs-alpha4/REPORT.md) compares candidate `b22d5a3` against released alpha.4, using eight fixed paired runs and the unchanged independently written synthetic workload.

The geometric mean ratio was **0.9652×**, with a descriptive 95% interval of **0.9205–1.0120×**. This demonstrates neither a gain nor an established regression. All **80,000 measured cycles** passed correctness checks; every sample is retained. There was no retry or exclusion.

This is an in-process kernel comparison between Elide versions. It supplies no formal socket HTTP acceptance evidence and must not be multiplied by a historical native-Laravel result. The [manifest](results/kernel-b22-vs-alpha4/manifest.json) identifies verbatim records and declared path-only derivatives, including source, artifact, runtime and isolation evidence.
