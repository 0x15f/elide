# Releasing Elide

Elide uses changesets, Conventional Commit pull request titles and automated release
pull requests. Users install tagged packages with Composer through Packagist:

```sh
composer require '0x15f/elide:^0.1@alpha'
```

The package is registered on Packagist. Verify each new tag is indexed before
claiming that version is available. A GitHub release alone does not prove indexing.
The package name is 0x15f/elide; Composer derives versions from immutable VCS tags.
Keep composer.json free of a manually maintained version field.

## Contributor changesets

Use a Conventional Commit PR title, for example
`feat(validation): specialize eligible wildcard rules` or
`fix(container): preserve callback ordering`. A title check runs on pull requests.
For a user-visible change, add a changeset alongside code and tests:

```sh
php tools/release.php changeset patch "Preserve callback order for custom containers."
php tools/release.php status --json
```

Choose patch, minor or major for the intended stable-version impact. The generated
.changeset JSON records package, type and summary:

```json
{"package":"0x15f/elide","type":"patch","summary":"Preserve callback order for custom containers."}
```

Keep summaries understandable to package users and describe breaking changes and
migration steps explicitly. Never put private application details in a changeset.

## Automated release flow

After the main Tests workflow succeeds, release automation creates or updates a
release PR from pending changesets. It consumes those changesets, updates the
compiler version and changelog, and writes the release version record. Existing
alpha.N versions advance within that prerelease channel; stable releases use the
highest changeset bump. The generated PR gets an explicit Tests workflow dispatch
so GitHub token restrictions do not leave its checks silently unrun.

Maintainers can inspect the same preparation locally in a disposable checkout:

```sh
php tools/release.php status --json
php tools/release.php prepare --version=0.1.0-alpha.3
php tools/release.php check
```

The version shown is an example, not an instruction to skip an existing release.
Review the release PR and merge through normal checks. A merged version record
and compiler version change at the exact green main commit gate tag creation and
GitHub release publication. Alpha/beta/RC releases are marked prereleases. Tags
are immutable: never move, reuse or overwrite a published tag.

Automation does not excuse a failed gate or manufacture a performance result.
Do not manually tag an unverified commit to bypass the release PR workflow.

## Required gates

Every gate applies to the exact release candidate, including its final version
and documentation changes. Record the candidate SHA and immutable CI run URL.

1. Run composer validate --strict, composer verify and composer test:distribution.
   Verify CLI/compiler/new manifest version agreement. Change artifact FORMAT only
   when compatibility requires it; document artifact rebuilds and migrations.
2. Require all three officially supported pairs: Laravel 12 with PHP 8.5,
   and Laravel 13 with PHP 8.5 and 8.6. Pending/canceled/failed jobs are not passes.
   Retain OPcache/JIT differential and HTTP smoke coverage, including native
   diagnostic behavior. A green older commit does not validate newer changes.
3. Audit the Composer distribution and a production-only synthetic consumer.
   Exclude vendor, development tests/benchmarks, Git metadata, workflows, caches,
   generated application artifacts, environment files, credentials and private
   code. Retain public source, package metadata, executable, license and notices.
   Consumer checks use --no-dev --no-scripts --no-plugins and exercise activation.
4. Review changelog, changesets and release notes against evidence. Keep application
   source and profiles private. SDK-derived templates need applicable notices.
5. Numerical performance claims need exact measured SHA, runtime/SDK versions,
   flags, host, workload, lifecycle, timing boundaries, fixed trial order/counts,
   response verification, raw samples and independent acceptance calculations.
   Preserve failed attempts; never substitute kernel or DI results for socket HTTP.

[Attempt 1](experiments/elide-60-attempt1.md) and
[attempt 2](experiments/elide-60-attempt2.md) both failed the preregistered 60%
socket lower-bound criterion on historical PHP 8.4. That runtime is below the
current PHP 8.5 minimum. Their correct responses and passing kernel results
do not change that outcome. No universal, PHP-FPM or Octane gain is established.
A new source-specific claim needs a separately locked confirmation; do not edit
source during measurement, pool attempts or select favorable samples.

## Packagist setup and verification

The package owner has registered https://github.com/0x15f/elide on Packagist.
Configure the Packagist GitHub service
hook for automatic updates. The release workflow can alternatively request an
update using repository secrets PACKAGIST_USERNAME and PACKAGIST_TOKEN; store
credentials only in GitHub secrets, never in source, changesets or logs.

These optional update credentials refresh an existing package; they do not replace
initial registration. See [Packagist's official publishing guidance](https://packagist.org/about)
and [API reference](https://packagist.org/apidoc). Registration is complete; verify each release version independently rather than
treating planned automation as an observed registry update.

After publishing, verify the package's official metadata exposes the intended tag
and source reference, then install it in a clean synthetic Composer consumer:

```sh
composer require '0x15f/elide:^0.1@alpha'
composer show 0x15f/elide
vendor/bin/elide version
```

For reproducible checks, also require the exact published version and confirm its
lock entry resolves the reviewed commit. Record the Packagist listing and GitHub
release URLs. Users should not need custom VCS entries or manual ZIP downloads.

## Optional audit assets

A separately attached archive and SHA256SUMS can provide an additional integrity
record; they are not the normal installation workflow. Build from the immutable
release commit, audit the actual inventory/privacy exclusions, verify an extracted
production-only consumer and publish a separate SHA-256 sidecar. Never attach a
working-directory ZIP, vendor tree or generated application build. GitHub's source
archives are separate downloads; distinguish their checksums from attached assets.

## Review record

Record version/tag, exact candidate SHA, CLI/manifest agreement, full checks,
each supported CI result, distribution/privacy audit, registry indexing and clean
Composer install, migration notes and any measured performance acceptance result.
If a gate fails, leave the release unpublished and report the concrete blocker.
