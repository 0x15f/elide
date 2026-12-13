# Stability recommendations for public compiler options

The [matrix](stability.json) covers all 19 passes and 14 intrinsics. It records default behavior, hard prerequisites, conditions for specialization, bounded evidence and a remaining gate per option. No profile is certified stable. The recommendations concern a future release.

## Scope for a first stable profile

The two defaults, `container` and `facades`, are **stable candidates**. Keep the remaining 17 passes and all 14 intrinsics **experimental**, including specializations that require `framework.stock-helpers`.

The [installed defaults scenario](../../tools/stable/defaults/) uses an unmodified CLI initialization with no intrinsics. A native run, an untouched production artifact and a run with preloaded framework declarations must agree on outcomes. A separate diagnostic copy records callback selection, facade root lookup and reuse, literal and dynamic dispatch. The probe covers root swaps, rebinding, parameter overrides and namespace helper effects. Default construction inherits Laravel’s own implementation. The fixture uses a conventional string accessor. It cannot certify arbitrary accessors, worker reset behavior or the speed of constructor plans that require stock helpers.

Three additional [installed scenarios](../../tools/stable/) cover two simulated browsers, SQLite transactions and a SQLite queue worker. They use larger sets of passes with stock helpers. Treat behavior on these opt-in profiles separately from the default profile. The [existing installed integration suite](../README.md) also uses seven passes with `framework.stock-helpers`, `graphs.stages` and `graphs.pure`. Its lazy profile adds `controllers.lazy`. None of these broader fixtures demonstrates that every eligible branch ran.

## Facade aliases and method ownership

**Avoid artifacts from formats 95 and 96, including the default profile.** In format 95, a trait method aliased to `getFacadeAccessor` could share source lines with a neighboring accessor. A warm facade could then resolve the wrong service. Format 96 closed the neighboring-method case but could still read an inactive declaration of the consuming class in a separate trait file.

Format 97 checks the reflected file and requires a unique owner declaration when identifying methods and defaults. It follows trait aliases and nested traits. SDK methods also need a matching declared name and source span. An unproven facade accessor keeps Laravel’s own lookup. Rebuild into a fresh artifact directory, verify it and replace workers before switching traffic.

The [facade regression](../../tests/facade-roots.php) exercises the same-line alias, warm cache changes, substitute definitions and unavailable or replaced builtins. The [method ownership regression](../../tests/sdk-method-ownership.php) checks split files, inactive declarations, nested traits and default expressions. The [three-version replay](../facade-alias/) reproduces both earlier failures and the corrected result. These are repository checks. The installed three-pair defaults scenario uses a conventional string accessor.

A separate [Octane rehearsal](../../benchmarks/octane/defaults/) tested an untagged format 97 version candidate on PHP 8.5.13 and Laravel 13.46. Both service identities matched across 96 sequential responses on Swoole and OpenSwoole. That check covers one runtime pair. It does not count shortcut hits or measure throughput.

## Evidence levels

| Label | Count | What the verifier checks |
| --- | ---: | --- |
| `installed-defaults` | 2 | The installed CLI defaults scenario, including native construction and diagnostic dispatch traces, plus the broader selector tests below. |
| `installed-selectors` | 4 | A named positive and fallback were counted separately in an instrumented copy on each runtime pair. The untouched production fixture passed behavior parity. Only the indicated categories are covered. |
| `installed-positive` | 2 | Selected event and job paths executed in the synchronous fixture. Separate SQLite scenarios add behavior checks but cannot count individual asynchronous branches. |
| `installed-profile` | 5 | Configuration, diagnostics or generated files establish inclusion. These checks cannot attribute a runtime branch hit to the option. |
| `installed-lazy` | 1 | Generated controller visibility and first use were checked in normal and cached boots. |
| `repository` | 19 | At least one relevant synthetic test is in the Composer test inventory. Other evidence may exist. This level grants no installed selector claim. |

The `route:show` selector belongs to controller parameter handling. It cannot establish execution of the separate `routes` pass. The installed fixture on Laravel 12.77 compiled two action methods but retained native signature and exclusion metadata. Laravel 13.46 compiled all four targets. Likewise, seeing a generated validator file does not demonstrate a particular rule shortcut.

## Carbon immutable conversions

The experimental `models` pass can specialize `CarbonImmutable::instance()` for exact mutable Carbon or Laravel Carbon inputs with only the UTC timezone setting. It still creates the immutable value and reads the live settings. The first eligible call applies settings normally. Later calls may skip a discarded timezone conversion when the dependency, helper, clock, formatter, parser and year guards all pass. This change is independent of the `release.immutable` deployment option.

The [date comparison](../../tests/carbon-laravel-dates.php) checks native and generated results for repeated UTC conversions, other zones, additional settings and a changed formatter. When the Creator overlay is emitted, the test also checks that the guard warmed and that replacement helpers and clone hooks remain observable. These checks do not count warm shortcut hits in installed applications. The release scenarios do not enable `models`.

## Dependency semantics

- `configuration_requires` lists direct requirements enforced when constructing the configuration.
- `compiler_requires` lists additional direct requirements enforced during compilation.
- `activation_requires` and `activation_any` describe the additional choices needed for this specialization to have an effect. An option can be accepted and have no eligible targets. For example, `attributes.noop` needs `container` to compile and also needs stock helpers for specialized constructor code. The `macros` pass and `macros.static` are co-requisites for macro specialization.
- The three Data contracts are mutually exclusive. The two SQL expression contracts can be enabled together. Neither sanitizes SQL.
- Framework helper promises, immutable releases and direct `DB::raw` replacement can give up observable behavior if their assumptions are violated. Do not rely on a runtime guard for those assumptions.

## Recheck

From the checkout root, with development Composer dependencies installed and Git history for the reviewed commits, run the following commands.

```sh
python3 -B compatibility/options/test_validate.py
python3 -B compatibility/options/validate.py
```

The local verifier compares the actual option inventory against the matrix, initializes a temporary CLI project and probes 33 minimal valid builds, 12 missing requirements and three conflicting Data pairs. The 48 build probes use empty sources and the local PHP runtime to test acceptance and rejection only. Behavior checks use the retained reports from the supported three-pair CI matrix.

The verifier checks the [current proof pointer](../current-proof.json), the independently reviewed release scenario manifest digests, matching production Git trees and the compiler version and format in the installed defaults reports. It replays the four release scenario oracles with `tools/stable/verify.py --published --matrix`. Evidence for earlier source trees, including older Octane results, cannot substitute for a current claim. A production change requires fresh reports. New option names, promotions or changed route decisions require explicit policy review.

Human review remains necessary for behavior descriptions, the adequacy of individual tests, archive provenance and publication scope.
