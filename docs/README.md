# Documentation

Elide is an experimental CLI that transpiles supported Laravel application paths ahead of time. The Composer package is `0x15f/elide` and the command is `vendor/bin/elide`.

## Guides

| Document | What it covers |
| --- | --- |
| [Getting started](getting-started.md) | Install, configure, analyze, compile, activate and rebuild |
| [Technical reference](reference.md) | Every pass, intrinsic contract, profiling and integration boundary |
| [Coverage and roadmap](coverage.md) | What's implemented, what falls back and what's next |
| [Architecture](architecture.md) | Source analysis, generated code, artifacts and runtime guards |

Common reference entry points:

- [Compiler passes](reference.md#compiler-passes)
- [Fresh-process activation](reference.md#activate-in-a-fresh-process) and the [immutable release contract](reference.md#immutable-release-contract)
- [Profiling](reference.md#profile-actual-resolutions)
- [Dependency graphs](reference.md#dependency-graphs)
- [SDK helper namespace contract](reference.md#sdk-helper-namespaces)
- [Data serialization](reference.md#data-serialization)
- [Configuration paths](reference.md#literal-configuration-paths), [helper calls](reference.md#helper-calls) and [macros](reference.md#optional-macro-materialization)

## Performance evidence

| Result | Socket lower bound | Kernel lower bound | Outcome |
| --- | --- | --- | --- |
| [Published alpha.1](experiments/http-throughput.md) | +42.8% | +49.0% | Passed the 30% target |
| [60% attempt 1](experiments/elide-60-attempt1.md) (format 81) | +59.80% | +64.23% | Socket failed the 60% target |
| [60% attempt 2](experiments/elide-60-attempt2.md) (format 82) | +59.39% | +71.10% | Socket failed the 60% target |
| [PHP 8.5 attempt 3](experiments/elide-60-attempt3.md) (format 82) | **+64.40%** | **+61.84%** | **Passed the 60% target** |

The first three rows ran on PHP 8.4.7 and predate the current minimum. Attempt 3 ran on PHP 8.5.13 and measured +69.93% socket throughput. All used Laravel 13.46 with OPcache and tracing JIT against the public synthetic application in a custom single persistent worker. Each result applies to its exact source and runtime; none establishes FPM, Octane or general application gains. Failed runs stay published next to passing ones, without pooling samples.

### Reports and audits

- [HTTP throughput report](experiments/http-throughput.md): alpha kernel and socket confirmations, earlier failures, methodology and raw samples.
- [60% attempt 1](experiments/elide-60-attempt1.md) and [attempt 2](experiments/elide-60-attempt2.md): independently audited confirmations with raw evidence.
- [PHP 8.5 attempt 3](experiments/elide-60-attempt3.md): passing 60% confirmation, independent audit and verbatim evidence.
- [Official Laravel steady workload](experiments/official-laravel-steady-alpha2.md): released alpha.2 on Laravel's database application; observed latency, raw samples and limitations, with no throughput gain established.
- [Official Laravel ramp](experiments/official-laravel-ramp-alpha2.md): audited completion windows and full overload counts; raw sample and warning-log publication remains pending.
- [Evidence audit](experiments/evidence-audit.md): recomputation of the alpha and historical results.
- [Socket harness](../benchmarks/http.md): how the loopback HTTP benchmark runs.

### Plans and protocols

Plans are committed before measurement and are not edited afterwards.

- [60% confirmation protocol](experiments/elide-60-plan.md): the fixed design all three 60% attempts follow.
- Locked plans: [attempt 1 (d936ad0)](experiments/elide-60-confirmation-d936ad0-plan.md) and [attempt 2 (893d6e0)](experiments/elide-60-confirmation-893d6e0-plan.md).
- [Attempt 3 (b4b856e, PHP 8.5)](experiments/elide-60-confirmation-b4b856e-php85-plan.md): committed before its fixed run.
- [Alpha confirmation plan](experiments/elide-confirmation-plan.md): the plan for the published alpha results.
- [Earlier confirmation plan](experiments/http-confirmation-plan.md): the plan for the first, partly failed confirmations.
- [60% exploration](experiments/elide-60-exploration.md): exploratory runs used to pick candidates. Not confirmation evidence.
- [Standard server feasibility](experiments/standard-server-plan.md): what an FPM or Octane measurement would need.

### Feature experiments

- [Validation success path](experiments/validation-success.md): eligibility, live guards and differential checks.
- [Cached application graphs](experiments/cached-application.md): cached service graphs and their measurements.
- [Pure graphs](experiments/pure-graphs.md): flattening eligibility and measured limits.
- [Class-attribute elision](experiments/class-attribute-elision.md): the optional no-op attribute intrinsic.

## Project

- [Support policy](experiments/compatibility-expansion.md): supported PHP and Laravel combinations, plus historical CI evidence.
- [Changelog](../CHANGELOG.md)
- [Contributing](../CONTRIBUTING.md)
- [Release process](RELEASING.md)
- [Security](../SECURITY.md)
- [GitHub releases](https://github.com/0x15f/elide/releases) and the [alpha.1 release notes](releases/v0.1.0-alpha.1-draft.md)
- [License](../LICENSE) and [third-party notices](../THIRD_PARTY_NOTICES.md)

The [Tests workflow](https://github.com/0x15f/elide/actions/workflows/tests.yml) is the source of truth for CI status.
