# Contributing

## Setup

Use PHP 8.5 or 8.6 and Composer 2:

```sh
composer install
composer validate --strict
composer verify
composer format   # Laravel Pint preset
```

Static analysis targets the PHP 8.5 minimum. Where local worker sockets are forbidden, run PHPStan with `--debug --memory-limit=512M` to use its sequential mode.

## Changes

Every optimization needs a reproducible fixture, a test comparing original and generated behavior, and a benchmark if speed is the point. Where it applies, cover object identity, callback order, mutation, scope reset, SQL with ordered bindings, defaults and failure paths. Don't put timing assertions in CI.

When Elide can't prove something, it should report it and leave the call unchanged. An unchanged call beats an undocumented behavior change. Document what every new intrinsic assumes.

Use synthetic applications or public upstream reproductions only. Never submit proprietary code, production dumps or traces, private identifiers, configuration, credentials, generated builds or customer data. Keep generated output in an ignored local directory, and don't vendor dependencies into the source tree.

CI runs Laravel 12 on PHP 8.5 and Laravel 13 on PHP 8.5 and 8.6. When you report results, say what you ran locally and what you're relying on CI for.

## Pull requests and changesets

Title pull requests as Conventional Commits, like `feat(validation): compile eligible rules` or `fix(container): preserve callback order`. Add a changeset for every user-visible change and commit it with the code and tests:

```sh
php tools/release.php changeset patch "Preserve callback order for custom containers."
php tools/release.php status --json
```

Use `patch`, `minor` or `major` for the impact on a stable release. Write the summary for package users, with migration steps for breaking changes. Release automation turns pending changesets into a release pull request; see the [release process](docs/RELEASING.md).
