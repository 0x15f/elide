# Linux HTTP confirmation for 1c86a9a

Elide increased loopback HTTP throughput by **48.3%** over native Laravel on the synthetic persistent worker. The conservative one-sided 95% lower bound was **46.7%**. Both the socket and in-process kernel stages missed the 60% threshold. All 1,520,000 measured responses passed verification.

The [full report and original results](results/linux-confirmation-1c86a9a/REPORT.md) cover this candidate and worker only. The [preregistered plan](../../tools/confirmation/plans/linux-formal-v1.json) fixes the sample size, order, and acceptance rule. Octane and Swoole require separate measurements.

Run `python3 -B benchmarks/confirmations/verify_linux.py` from the repository root to check the 185 original records against their manifest and recompute both estimates from the paired worker rows. A successful verification reproduces the failed performance decision.
