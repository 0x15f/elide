# Compatibility evidence map

`map.json` tracks bounded transformation coverage, native fallback boundaries,
runtime pairs, test files and evidence provenance. `schema.json` describes its
format. It does not assert that every Laravel feature is optimized or that an
unexecuted upstream suite passes.

Run from the repository root:

```sh
php tools/compatibility.php validate
php tools/compatibility.php report
php tools/compatibility.php report --json
```

Validation checks the schema, registered test inventory, all configured compiler
passes, exact-source successful CI provenance and evidence paths. Upstream
summaries are hash-pinned; validation also checks production-source hashes,
native/Elide test identity, paired outcomes, generated activation and invocation
counters. The Markdown
report links tests relative to this directory. JSON output preserves the full
machine-readable map.

`exercised_compiled` means the cited repository tests exercise eligible generated
behavior. `exercised_native_fallback` means they exercise guarded/native behavior
at the stated boundary. These labels describe the bounded cases represented by
the cited tests; they are not coverage percentages or universal feature claims.
Artifact safety and profiling instrumentation have separate categories.
`unverified` identifies a surface without the claimed execution evidence;
`excluded` identifies an explicit scope exclusion. Upstream
`paired_no_new_failures` means both modes ran the same selected test IDs without
introduced failures/errors. It does not mean all tests passed: shared baseline
failures/errors remain recorded. Generated definitions being loaded, generated
helpers being invoked and native fallback being exercised are reported
separately for each applicable feature.

Repository test evidence is distinct from upstream Laravel test execution and
from benchmarks. There are 127 Composer `test` invocations, including one
application benchmark smoke command: 126 synthetic test invocations reference
107 distinct scripts. Distribution is checked separately. These counts are
derived and checked against `composer.json`, rather than presented as 127
distinct tests or assertions.

Update the map when a pass, supported pair, test registration or boundary
changes. An exercised feature needs registered tests and successful repository
CI evidence for `source_revision`. Keep native behavior and unverified areas
visible when broadening a claim. The map includes selected and full upstream
Laravel 12/13 results on PHP 8.5, plus an uninstrumented Laravel 13 selected
confirmation. It retains shared baseline failures/errors, whole-class skips
and differences in assertion counts. PHP 8.6 upstream execution and fully
provisioned all-pass conformance remain separate gates.
The validator reserves an unqualified upstream `passed` status: paired results
are reported with their narrower outcome. Adding a runner or CI job alone
does not establish upstream compatibility.
