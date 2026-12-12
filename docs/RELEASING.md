# Release process

Elide releases are driven by changesets, Conventional Commit pull request titles and an automated release pull request. Users install tagged versions from Packagist:

```sh
composer require '0x15f/elide:^0.1@alpha'
```

Composer derives versions from immutable Git tags, so `composer.json` has no `version` field. A GitHub release alone doesn't prove Packagist has indexed a version; check each one.

## Changesets

Give each pull request a Conventional Commit title, such as `feat(validation): specialize eligible wildcard rules` or `fix(container): preserve callback ordering`. A check enforces this.

For every user-visible change, add a changeset alongside the code and tests:

```sh
php tools/release.php changeset patch "Preserve callback order for custom containers."
php tools/release.php status --json
```

Pick `patch`, `minor` or `major` for the change's impact on a stable version. The generated `.changeset/*.json` file records the package, type and summary:

```json
{"package":"0x15f/elide","type":"patch","summary":"Preserve callback order for custom containers."}
```

Write summaries for package users. Spell out breaking changes and migration steps, and never include private application details.

## Automated releases

After the Tests workflow passes on `main`, release automation opens or updates a release pull request from the pending changesets. It consumes them, updates the compiler version and changelog, and writes the release version record. Alpha, beta and RC versions advance within their channel; stable versions take the highest requested bump. The release pull request gets an explicit Tests workflow dispatch so token restrictions can't leave its checks unrun.

To preview the same preparation locally, in a disposable checkout:

```sh
php tools/release.php status --json
php tools/release.php prepare --version=0.1.0-alpha.3
php tools/release.php check
```

The version above is only an example. Review the release pull request and merge it through the normal checks. Tag creation and the GitHub release require the merged version record and compiler version at that exact green `main` commit. Prereleases are marked as such on GitHub.

Tags are immutable: never move, reuse or overwrite a published tag. Don't tag an unverified commit by hand to bypass the release pull request, and don't treat automation as a substitute for a gate below.

## Required gates

Every gate applies to the exact release candidate, including its final version and documentation. Record the candidate SHA and the CI run URL.

1. **Checks.** Run `composer validate --strict`, `composer verify` and `composer test:distribution`. The CLI, compiler and manifest versions must agree. Change the artifact `FORMAT` only when compatibility requires it, and document the rebuild or migration.
2. **Supported matrix.** All three supported combinations must pass: Laravel 12 on PHP 8.5, and Laravel 13 on PHP 8.5 and 8.6. Pending, canceled or failed jobs are not passes, and a green older commit doesn't validate newer changes. Keep the OPcache/JIT differential and HTTP smoke coverage, including native diagnostic behavior.
3. **Distribution audit.** Audit the Composer distribution and a production-only synthetic consumer (`--no-dev --no-scripts --no-plugins`) that exercises activation. Exclude vendor, development tests and benchmarks, Git metadata, workflows, caches, generated application artifacts, environment files, credentials and private code. Keep the public source, package metadata, executable, license and notices.
4. **Release notes.** Review the changelog, changesets and release notes against the evidence. Keep application source and profiles private. SDK-derived templates need the applicable notices.
5. **Performance claims.** A numerical claim needs the exact measured SHA, runtime and SDK versions, flags, host, workload, lifecycle, timing boundaries, fixed trial order and counts, response verification, raw samples and an independent acceptance calculation. Lock a confirmation plan before measuring. Don't edit source during measurement, pool attempts or pick favorable samples. Keep failed attempts published, and never substitute kernel or DI results for socket HTTP.

The first two locked 60% attempts ([1](experiments/elide-60-attempt1.md), [2](experiments/elide-60-attempt2.md)) failed on historical PHP 8.4. [Attempt 3](experiments/elide-60-attempt3.md) passed on PHP 8.5, with +69.93% socket throughput and a +64.40% conservative lower bound. All remain published separately. No universal, PHP-FPM or Octane gain is established.

## Packagist

The repository is registered on Packagist. Updates come from the Packagist GitHub hook, or the release workflow can request one using the `PACKAGIST_USERNAME` and `PACKAGIST_TOKEN` repository secrets. Keep those credentials in GitHub secrets only, never in source, changesets or logs. See Packagist's [publishing guide](https://packagist.org/about) and [API reference](https://packagist.org/apidoc).

After publishing, confirm that Packagist exposes the new tag and source reference, then install it in a clean synthetic consumer:

```sh
composer require '0x15f/elide:^0.1@alpha'
composer show 0x15f/elide
vendor/bin/elide version
```

For a reproducible check, also require the exact version and confirm the lock entry resolves the reviewed commit. Record the Packagist and GitHub release URLs.

## Optional audit assets

A separately attached archive with a `SHA256SUMS` file can serve as an extra integrity record; it isn't the normal install path. Build it from the immutable release commit, audit its inventory and privacy exclusions, verify an extracted production-only consumer and publish the checksum alongside it. Never attach a working-directory ZIP, a vendor tree or a generated application build. GitHub's automatic source archives are separate downloads with their own checksums.

## Release record

For each release, record the version and tag, candidate SHA, CLI/manifest agreement, full check results, each supported CI result, the distribution and privacy audit, Packagist indexing and a clean Composer install, migration notes, and any measured performance result. If a gate fails, leave the release unpublished and report the blocker.
