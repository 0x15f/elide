# Installed release scenarios

The [workflow](../../.github/workflows/stable-consumers.yml) creates an official Laravel application, installs the candidate from a Composer distribution archive and runs the existing installed baseline first. Every scenario receives a separate copy with the original dependency lock and installed Elide source. Generated baseline overlays stay out of those copies. Test data is synthetic.

| Scenario | What the check establishes |
| --- | --- |
| [CLI defaults](defaults/) | Exact init configuration, generated facade dispatch, callback selection, live replacements and fallback. Only a separate diagnostic copy contains counters. |
| [Web](web/) | Two simulated browsers through the HTTP kernel, encrypted cookies, session authentication, CSRF, policy decisions and database writes. |
| [Transactions](transactions/) | SQLite savepoints, rollback, deferred work, events, serialized synchronous jobs and durable state on a second connection. |
| [Queue](queue/) | An actual asynchronous SQLite worker processing serialized jobs, runtime binding changes, retry, failure and recovery. |

A passing report covers its specific observations. It cannot establish equivalence across arbitrary accessors, session stores, external drivers, coroutine overlap or crash recovery. The CLI defaults test uses a conventional string accessor. Opt-in passes in other scenarios remain separate from defaults.

## Run locally

Use a clean checkout, PHP 8.5 with SQLite and Composer 2. The following example uses the Laravel 13 pair. The workflow also runs PHP 8.5 with Laravel 12.77 and PHP 8.6 with Laravel 13.46.

```sh
work=$(mktemp -d)
python3 -B tools/installed-integration/run.py --package-root . \
  --output-dir "$work/baseline" --composer "$(command -v composer)" \
  --php-version 8.5 --framework-version 13.46.0 --skeleton-version v13.11.0
python3 -B tools/stable/run.py "$work/baseline" "$work/scenarios"
python3 -B tools/stable/verify.py --commit "$(git rev-parse HEAD)" "$work/scenarios/proof"
```

Only the five files in the proof directory are intended for review and publication. Keep application copies, environment files and raw process logs private. A failure retains per-scenario stdout, stderr and the error in its private working directory. Use a fresh output path for each attempt.

The verifier checks the installed production inventory against the current checkout and runs the scenario oracles over saved observations. Use the tested source for historical replays. Supply `--matrix` with all three proof directories to reject duplicate or missing pairs. Verify archive provenance separately before trusting a downloaded report.

## Format 94 evidence

[Run 49075312149](https://github.com/0x15f/elide/actions/runs/49075312149) passed all four scenarios in all three jobs on the first attempt at [fd37cc5](https://github.com/0x15f/elide/commit/fd37cc58190e9729d04c0572aeeae1a89d7718d9). The archived package was built from that commit. This check does not install a newly released version from Packagist.

| Pair | Original artifact | ZIP SHA-256 |
| --- | --- | --- |
| [PHP 8.5.13 / Laravel 12.77](results/ci49075312149/8.5-12.77.0/) | [16659915924](https://github.com/0x15f/elide/actions/runs/49075312149/artifacts/16659915924) | `5844ea1ae7fd813ba2cbbbd855c18b80ef897bba2ad66b7e7375e658efe7bcde` |
| [PHP 8.5.13 / Laravel 13.46](results/ci49075312149/8.5-13.46.0/) | [16659841455](https://github.com/0x15f/elide/actions/runs/49075312149/artifacts/16659841455) | `d3cd869b23cda98df62f93011a3cb3b057be5a68371cd99447e9301aa40e091b` |
| [PHP 8.6.0 / Laravel 13.46](results/ci49075312149/8.6-13.46.0/) | [16658874120](https://github.com/0x15f/elide/actions/runs/49075312149/artifacts/16658874120) | `a532c1842e1a8e141423423a0982570ca683043ae3e479752a32661ad110fb31` |

The 15 retained JSON files include one manifest and four reports per runtime. The default configuration exercised callback filtering and dispatch, warm and cold facade resolution, literal and dynamic method calls and preloaded framework fallback. Web checks covered 27 requests per arm per pair. The SQLite transaction oracle preserves the native version difference for rollback callbacks on a committed child savepoint. Each queue worker handled five attempts across three jobs, including two releases, one terminal failure and successful recovery.

```sh
python3 -B tools/stable/verify.py --published --matrix --commit fd37cc58190e9729d04c0572aeeae1a89d7718d9 \
  tools/stable/results/ci49075312149/*
```

## Rehearse the version change

The manual workflow's optional `preview` setting runs the same four checks on a detached, untagged `1.0.0-rc.1` build. It uses the ordinary release tooling to consume pending changesets **in a separate local clone**. The only production difference allowed is the compiler version string. The rehearsal fails if release metadata disagrees, if there are no changesets or if the requested version would go backwards. It does not authorize a release.

Reconstruct a specific test tree in a fresh checkout with Git history. Replace `base` with the full source commit used in the workflow to replay historical reports. Git creates a local detached commit using the parent timestamp and a fixed rehearsal identity. No branch or tag moves.

```sh
base=$(git rev-parse HEAD)
work=$(mktemp -d)
preview=$(python3 -B tools/stable/prepare_preview.py "$base" "$work/preview" 1.0.0-rc.1)
git diff "$base" "$preview" -- src bin composer.json
```

[The initial preview](https://github.com/0x15f/elide/actions/runs/49076728991) failed the archive check on all three pairs before installation. Composer included the linked worktree's `.git` pointer. No scenario ran and no archive was published. The preview now uses a full local clone with its remote removed. The archive gate still rejects Git metadata.
