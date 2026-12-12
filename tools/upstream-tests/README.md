# Upstream Laravel compatibility runner

This runs unchanged upstream Laravel tests twice, once with native framework classes and once with Elide's generated framework overlays. Both modes use the same isolated upstream checkout, Composer dependencies, PHPUnit configuration, test selection and PHP executable. No workspace `vendor` mutation is required.

```sh
git clone --depth=1 --branch v13.46.0 https://github.com/laravel/framework.git /tmp/framework
composer --working-dir=/tmp/framework install --no-interaction --prefer-dist
python3 tools/upstream-tests/run.py \
  --framework-root /tmp/framework --output-dir /tmp/upstream-results \
  --php /absolute/path/to/php \
  --expect-commit 7129f8a374a0fa604800440050edb827a3d9113e
```

Use a fresh output directory. `--scope selected` runs Container, Pipeline, Routing, Validation and Support, including facade tests. `--scope full` selects the complete upstream `tests` directory. Full runs retain unavailable-service failures and upstream skips. The runner does not configure existing databases, Redis or cloud services. Each process has an allowlisted environment and fresh empty home directory. Earlier retained results explicitly identify their previous environment policy.

Outputs retain commands, timestamps, exit statuses, stdout/stderr, JUnit, per-process activation sidecars and a combined `results.json`. Failed, skipped and missing tests remain visible. Native and Elide test IDs and new/shared failures are compared; a shared failure is not a passing run. The timeout applies separately to preparation and each PHPUnit process.

The default `--gate strict` requires both upstream processes to pass and complete matching evidence. Explicit `--gate differential` permits a failing native baseline only when preparation/artifact checks pass, processes complete, JUnit and activation evidence are present, test IDs/outcomes and whole-class skips match, aggregate error/failure/skip and warning counts match, and shared failures retain the same kind/type/semantic message. Instrumented runs also require positive generated method invocation evidence. Native errors and failures remain recorded with `native_suite_passed: false` and `baseline_failures_retained: true`; differential success never means the native upstream suite passed. Assertion totals remain visible but can differ because upstream includes a random-boolean test with a variable assertion count.

Compilation runs in a separate process before tests. Only generated copies inside the output artifact are instrumented. Method entry and generated helper return counters preserve expressions and reference returns; original and instrumented hashes are retained. Reflection identifies the file defining each loaded overlay class. These instrumented tests establish compatibility and execution coverage, not performance.

Generated definition loading alone does not prove optimization use. For validation, literal `__elide_builtinSuccess` true returns prove its success fast path; false returns show its native fallback. Other helper counters require interpretation according to their own contracts. Tests instantiate upstream containers/applications directly, so generated subclass constructor and method plans are not substituted. An empty application fixture does not exercise Pipeline or Facade application-specialization plans, even when their upstream tests pass. Preserve those distinctions in any compatibility claim.

The **Upstream differential compatibility** workflow defaults to the full upstream suite, with a separately labeled unmodified-production-overlay selected run. It checks pinned Laravel 12.77.0 (`13b943329224ce9908dc72fadf34c1d4f90c07b9`) and 13.46.0 (`7129f8a374a0fa604800440050edb827a3d9113e`) on the supported three PHP/Laravel pairs. Each CI summary displays the retained native status and counts. Local PHP 8.5 results do not establish PHP 8.6 execution.

For a public summary, run `python3 tools/upstream-tests/export.py /tmp/upstream-results/results.json tools/upstream-tests/results/NAME.json`. This omits passing case details, hashes sorted test IDs and original raw evidence, retains nonpassing details and replaces local roots with markers. Inspect the exported file before publishing it. Raw evidence hashes refer to original local bytes, not path-redacted exports.
