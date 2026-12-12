# Contributing

Use a supported PHP version (8.5–8.6) and Composer 2. Run `composer install`, `composer validate --strict` and `composer verify`. Use `composer format` to apply the Laravel formatting preset. Static analysis targets the declared PHP 8.5 minimum. In environments that forbid local worker sockets, run PHPStan with `--debug --memory-limit=512M` to use its sequential mode.

Each optimization needs an independently reproducible fixture, original/generated behavioral comparison, and a benchmark when performance is its purpose. Cover object identity, callback order, mutation, scope reset, SQL plus ordered bindings, defaults and failure paths where applicable. Do not put timing assertions in CI.

Use synthetic applications or public upstream reproductions. Never submit proprietary application source, production dumps/traces, private identifiers, configuration, credentials, generated application builds or customer data. Generated output belongs in a local ignored directory, not in release artifacts. Dependencies remain Composer dependencies; do not copy vendor trees into the source distribution.

Keep compiler passes explicit and report unsupported cases. An unchanged call is preferable to an undocumented semantic change. Document the assumptions of opt-in intrinsics and frozen contracts.

The test matrix covers Laravel 12 on PHP 8.5 and Laravel 13 on PHP 8.5–8.6. Record what ran locally separately from what is merely configured in CI.

## Changesets and pull requests

Use a Conventional Commit PR title, such as `feat(validation): compile eligible rules` or `fix(container): preserve callback order`. Add a changeset for each user-visible change:

```sh
php tools/release.php changeset patch "Preserve callback order for custom containers."
php tools/release.php status --json
```

Choose patch, minor or major for its stable-version impact. Commit the generated `.changeset/*.json` with the implementation and meaningful tests. Summaries describe behavior for package users and include migration guidance for breaking changes. Release automation aggregates changesets into a version/changelog PR and publishes only after the exact main commit passes required checks. See the [release workflow](docs/RELEASING.md).
