# Linux HTTP confirmation for 4fb6ba9

The original synthetic persistent worker delivered **52.35% higher HTTP throughput** over native Laravel. Its conservative one-sided 95% lower bound was **50.92%**. The in-process kernel estimate was 60.35%, with a 59.90% lower bound. **Both stages missed the required 60% lower bound.** All 1,520,000 measured responses passed verification.

The [full report](results/linux-confirmation-4fb6ba9/REPORT.md) and [fixed plan](../../tools/confirmation/plans/linux-formal-v2.json) cover this candidate only. Run `python3 -B benchmarks/confirmations/verify_linux.py` to verify the published records for this and the [previous confirmation](linux-confirmation-1c86a9a.md). Both failed decisions are reproducible.

The [Swoole comparison against rawdog](octane-swoole-5f28fb5.md) uses a different baseline, workload and compiler revision.
