# Linux confirmation checks

Before dispatch, check the proposed preregistration commit locally in a checkout with full Git history. This command reads committed Git objects without executing the candidate. Use the full preregistration SHA.

```sh
python3 -B benchmarks/confirmations/preflight.py eb3b38203ab9e5eb8d4657c5a894fc38351da650
```

The command checks the entire frozen tree, the source manifest and the workflow's formal plan. It prints the three identifiers to compare with the intended workflow inputs. It cannot grant approval, launch a run or verify the hosted runtime. The hosted workflow independently enforces the freeze.

All changes under `benchmarks/` count, including evidence, replay scripts and documentation. Freeze the candidate **after** those commits. To reproduce the [v3 source rejection](https://github.com/0x15f/elide/actions/runs/49069715460), pass `e2d586d4356c2ebfdcf0888fde063e6220fc7988`. It must fail and list exactly the two stock screen files. The [v4 plan](../../tools/confirmation/plans/linux-formal-v4.json) includes that existing evidence in the frozen commit. The production code is identical.

After publication, run `python3 -B benchmarks/confirmations/verify_linux.py` for offline verification. Acceptance requires both unrounded lower bounds to reach 1.60 on the same candidate and run.
