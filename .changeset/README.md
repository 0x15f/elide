# Changesets

Add one for every user-visible change and commit it with the code:

```sh
php tools/release.php changeset patch "Describe the user-visible change"
```

Use `minor` for additions and `major` for breaking changes. Each JSON file has `package: "0x15f/elide"`, `type: "patch" | "minor" | "major"` and a one-line `summary`. Filenames determine stable ordering.

`php tools/release.php prepare` consumes pending changesets and updates `Compiler::VERSION`, `CHANGELOG.md` and `.release/release.json`. The first automated release keeps the already-unreleased source version, alpha.2. Later alpha, beta and RC versions increment their sequence; stable versions use the highest requested bump. Use `prepare --version=0.1.0` to promote a prerelease explicitly.

The artifact `FORMAT` is maintained separately, for artifact compatibility changes.
