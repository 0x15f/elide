# Security

**Elide runs your code.** Configuration, Composer autoloading and (with `--boot`) your application bootstrap all execute PHP. Only compile applications you trust; Elide is not a sandbox.

**Builds contain your source.** A build holds rewritten application code and class and registration metadata. Keep it outside the web root, restrict file access, and never publish it in package fixtures or public build logs. Elide creates its files with restrictive permissions and adds a `.gitignore` to its build directories, though that won't untrack files already committed or stop a forced add. Elide has no telemetry or upload feature.

**Fingerprints aren't signatures.** Hash checks catch changed inputs and builds, but anyone who can rewrite the manifest can rewrite the hashes too. You still need immutable deployments and a trusted build pipeline.

**Raw SQL stays raw.** The `db.raw` intrinsic doesn't sanitize anything. Keep values in query bindings and validate dynamic identifiers yourself.

## Reporting a vulnerability

Send a minimal synthetic reproduction and the affected versions. Don't put secrets or proprietary code in a public issue.
