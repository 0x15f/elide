# Installed CLI defaults on Octane

This manual [workflow](../../../.github/workflows/octane-defaults.yml) installs the untagged format 97 version rehearsal `17e105212a4ebbfcbc61d7b527e051ab79809270` derived from [0a7cbc8](https://github.com/0x15f/elide/commit/0a7cbc8cb3a50ee45583b406433e9c68d504712f) as `1.0.0-rc.1` from its Git archive. The version belongs to the rehearsal. It has no release tag. The native and compiled applications both install Rawdog 0.1.0, Laravel 13.46.0 and Octane 2.27.0 with identical shared package versions and references. The candidate adds Elide and its parser.

The candidate runs `vendor/bin/elide init`, `compile --json` and `verify --json` without editing the config or enabling boot discovery. Only `container` and `facades` are enabled. Constructor resolution remains native. The verifier pins all 134 installed production file hashes as a sorted JSON object digest, the config hash, both framework overlays and four application overlays. Both arms must retain all three Rawdog call sites and expose the loaded helper function.

[The original lifecycle oracle](../lifecycle.py) checks four fresh workers per extension with one HTTP worker per server. Each worker completes three sequential cycles of clean state, facade swap and live service binding, a handled 409 and recovery. Each response must match the expected body digest, HTTP status, worker generation, request count and source location. The [fixture](../fixture/Lifecycle.php) verifies the declaring files of facade dispatch, container resolution and resolving callbacks in the worker. This proves method ownership and observed behavior. Internal shortcut counts, concurrent requests and throughput are outside this test.

## Format 97 results

[Run 49079511613](https://github.com/0x15f/elide/actions/runs/49079511613) used protocol [73a22cd](https://github.com/0x15f/elide/commit/73a22cdfa8260d29713a02d3af5b4ef7a52e9158) on Linux x64 with PHP 8.5.13, CLI OPcache and tracing JIT. Both jobs reconstructed the same preview ZIP in UTC with SHA-256 `863326f1b6526ec2cf315fd5fcfd3416a1f23035aa8d43def1bded8df645159c`. All 78 common lock entries matched. Both jobs completed all four worker launches.

Across eight worker generations, the oracle checked all 96 lifecycle responses, including 24 handled HTTP 409s and their recoveries. Both service identities matched before and after every dispatch. Each worker passed health checks before and after its sequence. Each extension's retained records include the original package locks, generated artifact digests, runtime identities, per-request checks and source manifest. Server and setup logs are omitted.

| Extension | Retained records | Original ZIP | SHA-256 |
| --- | --- | --- | --- |
| Swoole 6.3.1 | [73 files](ci49079511613/swoole/) | [16660779830](https://github.com/0x15f/elide/actions/runs/49079511613/artifacts/16660779830) | `2837d24c12148845242b8a1394d2e8c9aa0cbdb153889f0df158fe84ebf7ffd3` |
| OpenSwoole 26.11.1 | [73 files](ci49079511613/openswoole/) | [16661249325](https://github.com/0x15f/elide/actions/runs/49079511613/artifacts/16661249325) | `b9aee8ba09b4feb9ef450de53396675ae60db1ec90a0121dc1f11a1360e44b55` |

## Replay

Use one extracted archive per extension. The verifier regenerates its isolated copy of the fixture and health checks from this checkout. Keep the original locks, source manifest, dependency parity record and results. Server logs and setup output are unnecessary for replay.

```sh
python3 -B -m unittest discover -s benchmarks/octane/defaults
OCTANE_EXTENSION=swoole python3 -B benchmarks/octane/defaults/rehearse.py verify benchmarks/octane/defaults/ci49079511613/swoole
OCTANE_EXTENSION=openswoole python3 -B benchmarks/octane/defaults/rehearse.py verify benchmarks/octane/defaults/ci49079511613/openswoole
```

Offline replay verifies recorded results. Rechecking the deployed files and observing live worker ownership require a fresh run.

## Regression controls

A [middleware probe](AliasMiddleware.php.stub) deliberately declares a trait method and an unrelated accessor on one physical line. It imports the trait method as the facade accessor and primes two different service keys. The additional `X-Bench-Alias` header must identify the intended per-request service both before and after dispatch, including handled exceptions. The original body and controller are unchanged.

On local ARM64 Linux Docker with Swoole 6.3.1, the [format 95 native worker](control95/results/0-rawdog/) completed all twelve requests. The [first compiled response](control95/results/1-elide/01.json) from the untagged `23b0c4a` build had status 200 and exactly the expected body. It returned `other-q0001,other-q0001` in place of `alias-q0001,alias-q0001`. The check stopped at this mismatch. The local run used a cached Swoole image, an offline Composer cache and the original lifecycle checks extended with the header. It predates the positive build hash checks for the new fixture. The control retains all received response records, environment metadata and lock digests. The unit tests replay the failure and check that changing only the alias header restores parity.

The [split-file probe](SplitMiddleware.php.stub) adds a [trait file](SplitAccessor.php.stub) containing an inactive declaration with the same name as the actual facade. The real facade lives in a separate file. The `X-Bench-Split` header must resolve the correct service before and after dispatch.

The untagged format 96 candidate `a1f221e8` passed the original alias probe. With the extra split-file check, the [native worker](control96/results/0-rawdog/) completed all twelve requests. On [compiled request one](control96/results/1-elide/01.json) the original alias was correct and the split-file alias selected the unrelated service twice. The response again had the expected body digest and status. The same offline Docker protocol stopped at that error. Both controls remain under test.

## Updating the candidate

Start from the full SHA of a reviewed commit on main. Recreate the release outside the checkout with PHP 8.5 and a full Git history.

```sh
work=$(mktemp -d)
python3 -B tools/stable/prepare_preview.py "$base" "$work/preview" 1.0.0-rc.1
PYTHONPATH=benchmarks/octane/defaults python3 -B -c 'import sys, rehearse; from pathlib import Path; print(rehearse.installed(Path(sys.argv[1])))' "$work/preview"
```

Set `BASE`, `REVISION`, `PRODUCTION` and the expected format in [rehearse.py](rehearse.py) using the main SHA, reproduced preview commit, printed digest and actual compiler format. Follow the workflow through setup in a new work directory. Review the generated outputs against the source and recorded decisions before updating any expected overlay hashes. Run the tests including the original negative control. Keep a separate record of any earlier run affected by the change. The workflow recreates the preview from the base on each runner and needs no remote preview branch.
