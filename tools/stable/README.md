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
