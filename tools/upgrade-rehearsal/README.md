# Rehearse an immutable upgrade and rollback

A Composer application can safely select its compiled files only when the deployed SDK, application, dependency lock and final directory agree. Both tested packages report compiler version `0.1.0-alpha.4`, yet their artifact formats differ.

| Release | Distribution | Artifact format | Verified production files |
| --- | --- | ---: | ---: |
| [v0.1.0-alpha.4](https://github.com/0x15f/elide/commit/e799701a4302d696768024b88521693a0abcafbc) | Packagist ZIP | 83 | 110 |
| [fd37cc5](https://github.com/0x15f/elide/commit/fd37cc58190e9729d04c0572aeeae1a89d7718d9) | Locally archived public Git commit, installed as a Composer ZIP | 94 | 134 |

The candidate is unreleased. Each installation used production dependencies and authoritative Composer classmaps. All 75 shared dependency version and reference tuples matched within each local pair.

## Operator sequence

1. Create a separate permanent release directory. Install its own dependencies and application files. Keep the current release available.
2. Compile in the final path with the deployment PHP runtime. Run `vendor/bin/elide verify --no-autoload` before selecting the new directory. Check ordinary native and compiled behavior on that release.
3. Select the new release atomically. Resolve the physical path once at worker startup, before loading Composer or generated code. Start fresh workers there. Drain the previous generation while preserving access to all its files.
4. For rollback, select the unchanged previous directory, start fresh workers, then drain the failed generation. Keep each directory until all its workers have exited. Reusing an overlay with a different SDK can fail during startup. A failed release check should leave the known-good release selected.

This procedure requires a separate deployment plan for any persistent data or schema changes.

## Local evidence

Both [Laravel 12.77](evidence/php8.5-laravel12.json) and [Laravel 13.46](evidence/php8.5-laravel13.json) passed on PHP 8.5.13 with CLI OPcache on macOS arm64. Each test used a small independent Laravel application, the default container and facade passes, two fresh release directories and a `current` symlink. It compared native behavior with generated classes, including transient injection, cold and warm facade calls, swapping and rebinding.

The harness removed write permissions after building each tree and compared all file digests before and after the sequence. It held a CLI worker open on each side of the forward and reverse switches. After each switch the waiting worker loaded a previously unseen class from its own release and resolved the correct application binding. The final fresh worker reproduced the original release result. Reflection verified the loaded framework and application file paths and hashes against their expected owners. This establishes file ownership. It does not count optimized branch hits.

With either release's Composer loader, requiring the opposite release's generated autoloader failed with the precise format mismatch before activation. The app class remained loadable from native source. The test proves controlled rejection. Operations still need an explicit rollback or startup failure policy.

This test exercises real PHP CLI processes and atomic symlink replacement. It does not cover live server signals, concurrent traffic, OPcache preloading, shared databases, migrations, in-place deployment or arbitrary applications.

## Replay or run

Replay from a full Git checkout containing both pinned commits. Python's standard library and Git suffice. The test pins both local observation files by SHA-256 and rejects 14 mutations per report. Rehearsal replay checks recorded identities and outcomes. Rechecking the installations and actual file contents requires fresh execution.

```sh
python3 -B -m unittest discover -s tools/upgrade-rehearsal
python3 -B tools/upgrade-rehearsal/rehearse.py verify tools/upgrade-rehearsal/evidence/php8.5-laravel13.json
```

Use PHP 8.5 with the appropriate Laravel extensions, network access to public Composer distributions and a fresh private work directory on a POSIX host. The [manual workflow](../../.github/workflows/upgrade-rehearsal.yml) also defines PHP 8.6 with Laravel 13. The script verifies the Composer PHAR hash before use. Transitive releases may change between runs. Dependency identity must agree within each pair.

```sh
work=$(mktemp -d)
curl -fsSL https://getcomposer.org/download/2.11.4/composer.phar -o "$work/composer.phar"
python3 -B tools/upgrade-rehearsal/rehearse.py run "$work/releases" 13.46.0 --composer "$work/composer.phar"
python3 -B tools/upgrade-rehearsal/rehearse.py verify "$work/releases/proof.json"
```

Use a fresh directory per attempt. The trees are disposable and read-only after compilation, so cleanup can require restoring owner write permissions. Only the bounded proof or failure record should be considered for publication after review. Keep Composer logs, worker stderr, release trees and local paths private.

During local harness development a blocked dependency download stopped before installation. A second attempt correctly rejected a missing generated facade owner because the facade call lived outside the scanned application. Moving that call into [the fixture](Read.php.stub) let the compiler discover it. An intermediate Laravel 13 run passed before the final handoff evidence was added. Only the two complete runs under the current protocol are recorded above.

## Hosted upgrade and rollback

[Run 49075970864](https://github.com/0x15f/elide/actions/runs/49075970864) exercised the public alpha.4 distribution and unreleased format 94 on Linux x64. Each pair installed identical versions and references of 75 shared dependencies. Across three pairs, all six mixed-format activations failed before registration and all six old-process cold loads stayed in their original release. Each rollback restored the original application behavior.

| Report | Original archive | SHA-256 of ZIP |
| --- | --- | --- |
| [PHP 8.5.13 / Laravel 12.77](evidence/ci49075970864/php8.5-laravel12.json) | [16659926894](https://github.com/0x15f/elide/actions/runs/49075970864/artifacts/16659926894) | `81d23154b111ab2b4a3f45a4ba47dbc7ab609794cdbbe3abcfebfadb595b2af9` |
| [PHP 8.5.13 / Laravel 13.46](evidence/ci49075970864/php8.5-laravel13.json) | [16660550753](https://github.com/0x15f/elide/actions/runs/49075970864/artifacts/16660550753) | `750adca1f0c857c27564150c58e9233f42718c7661d60640c7d526375b9b4bc4` |
| [PHP 8.6.0 / Laravel 13.46](evidence/ci49075970864/php8.6-laravel13.json) | [16659762751](https://github.com/0x15f/elide/actions/runs/49075970864/artifacts/16659762751) | `e18e311802bd58ce43ae8d14a809cbc074a21abc71f54d95c78ec9f32084ecf4` |

```sh
for report in tools/upgrade-rehearsal/evidence/ci49075970864/*.json; do
  python3 -B tools/upgrade-rehearsal/rehearse.py verify "$report"
done
```
