# Changesets

Run `php tools/release.php changeset patch "Describe the user-visible change"`.
Use `minor` for additions and `major` for breaking changes. Each JSON file has
`package: "0x15f/elide"`, `type: "patch" | "minor" | "major"`, and a one-line
`summary`. Commit it with the code. Filenames determine stable ordering.

`php tools/release.php prepare` updates Compiler::VERSION, CHANGELOG.md and
`.release/release.json` and consumes pending changesets. The initial release keeps
the already-unreleased source version alpha.2. Subsequent alpha/beta/rc versions
increment their sequence; stable versions use the highest requested bump.
Use `prepare --version=0.1.0` to promote a prerelease explicitly.
FORMAT remains independently maintained for artifact compatibility changes.
