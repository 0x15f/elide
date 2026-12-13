# HTTP transport cost diagnostic

What fraction of a native request's wall-time budget might the existing HTTP harness consume? At 25× native throughput, the entire application and transport must fit inside 4% of native wall time per completion. The [Linux format 93 confirmation](../../docs/experiments/linux-confirmation-3eb78bb.md) recorded 1,603.19 native requests/s at the median. That example would require roughly 40,080 requests/s, or 24.95 µs of wall time per completion. This is a target calculation only.

**These controls are ineligible for any Elide performance claim.** None runs a compiled application. Two remove the timed Laravel kernel to study the measurement apparatus. They omit application work and cannot demonstrate an optimization. All published compiler comparisons must keep the original workload, baseline and acceptance rule.

## Design

The runner reads the [pinned client and server](../../tools/confirmation/originals/http.php) and verifies both the exporter and synthetic workload. All arms use the same native bootstrap, one cold request, 1,024 internal warmups and a single PHP server. Each runs 256 warmup then 20,000 measured HTTP/1.1 requests at concurrency eight. The original PHP curl client handles both phases. It validates every status, decoded body and scope sequence after each timed loop. Replay checks the independent normalized response digest. Each of the six orders runs once, with fresh workers for all 18 samples.

| Arm | Timed request handling |
| --- | --- |
| Native | Entire original server loop including request construction, Laravel kernel, termination and scoped reset |
| Transport | Identical loopback parsing and response framing, exact POST input check and a freshly encoded synthetic body with incrementing sequence |
| Envelope | Same transport plus Illuminate request creation, JSON reading and a new Illuminate JSON response, with synthetic values for omitted application work |

A cost is elapsed wall time divided by completions. It is distinct from individual request latency. Client and server work overlap. The controls have their own checking and body-generation costs. Context switching, queuing, allocator behavior, CPU availability and JIT paths also change. These estimates are neither additive component costs nor a mathematical throughput ceiling.

## Local observations

The first [smoke attempt](evidence/bind-failure.json) stopped at the sandbox loopback restriction before the first network request. The [permitted smoke run](evidence/smoke.jsonl) validated 816 responses. A single [full diagnostic](evidence/darwin-arm64.jsonl) validated 364,608 HTTP responses including warmups. PHP 8.5.13 on macOS arm64 used Laravel 13.46 with OPcache and 64 MiB tracing JIT. The machine was shared. All six blocks remain included.

| Arm | Median µs/completion | Range | Median within-block cost relative to native |
| --- | ---: | ---: | ---: |
| Native | 337.14 | 277.77–475.36 | 100% |
| Transport | 22.22 | 17.10–89.10 | 7.23% |
| Envelope | 19.07 | 16.66–183.98 | 6.58% |

The local native median gives a hypothetical budget of 13.49 µs at 25×. Both reduced controls exceeded 4% of their own block's native cost in every block. The transport control ranged from 4.29% to 24.96%. The envelope control ranged from 4.66% to 51.53%. The wide ranges and inverted medians prevent isolating the cost of request construction. Keep Linux and macOS results separate.

## Reproduction

From the repository root, use a checkout with matching Composer dependencies for local execution. Supply a fresh external directory for each run.

~~~sh
python3 -B -m unittest discover -s benchmarks/transport-cost
python3 -B benchmarks/transport-cost/diagnose.py --replay benchmarks/transport-cost/evidence/darwin-arm64.jsonl
python3 -B benchmarks/transport-cost/diagnose.py --smoke /tmp/elide-transport-smoke-new
python3 -B benchmarks/transport-cost/diagnose.py --measure /tmp/elide-transport-measure-new
~~~

The local run preceded the addition of the Linux before/after witness hooks. The worker and client generation, schedule and timings remain unchanged. For each within-block fraction, divide native throughput by control throughput in the same block, then take the median of the six fractions.

On Linux x86-64 with Docker and Git history, the [manual workflow](../../.github/workflows/transport-cost.yml) runs the following commands. It uses the original PHP base, pinned Composer and SDK lock, network-free measurement and no CPU quota. Package installation and image build happen before measurement. The apt packages can vary between image builds. Check the image ID and environment witnesses before comparing diagnostics.

~~~sh
bash benchmarks/transport-cost/run.sh --diagnostic /tmp/elide-transport-linux-new
python3 -B benchmarks/transport-cost/linux.py verify /tmp/elide-transport-linux-new/results
~~~

Keep stage markers and any failed or partial runs. A completed Linux diagnostic must have stage completed, both witnesses, all 18 verified rows and a matching summary. Replaying requires the diagnostic source revision used for that run. The Linux witnesses check actual full generated workers, native bootstrap, client source, PHP runtime and binary digest before and after all samples. No changes to the confirmation harness are needed.

## Linux x64 feasibility diagnostic

[Run 49075323736](https://github.com/0x15f/elide/actions/runs/49075323736) completed all six orders and checked all 364,608 responses. The [retained evidence](evidence/linux-49075323736/) includes all eight nonempty records in [artifact 16659509888](https://github.com/0x15f/elide/actions/runs/49075323736/artifacts/16659509888). Its original archive SHA-256 was `fac04dfaa328276f802188c78da615ee33c33885456094a373768b02f6549c14`.

| Control | Median wall time per completion | Minimum to maximum |
| --- | ---: | ---: |
| Native Laravel | 634.59 µs | 629.94–645.73 µs |
| Transport only | 34.42 µs | 32.49–43.98 µs |
| Request and response envelope | 33.03 µs | 32.84–33.23 µs |

A 25× improvement would require **25.38 µs** per completion at this measured native median. Even with the Laravel kernel removed, both controls exceeded 4% of their paired native cost in all six blocks. The experiment gives a reason to profile client and server CPU independently before pursuing a framework-only 25× goal. It cannot prove a hard speed limit. Client and server work can overlap, and the envelope median was lower than transport alone. Subtracting these medians would misstate framework cost.

Replay with `python3 -B benchmarks/transport-cost/linux.py verify benchmarks/transport-cost/evidence/linux-49075323736`.
