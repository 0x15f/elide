# Raw expressions: compiled Elide versus rawdog

The existing `raw` pass with the explicit `db.raw` intrinsic emits `new Illuminate\Database\Query\Expression($value)` at supported call sites. No new helper, shim or rawdog dependency is needed in that compiled path.

This isolated construction benchmark compares an actual compiler-generated and activated method with exact `0x15f/rawdog` v0.1.0 and a direct-constructor reference. It does **not** measure HTTP, Octane throughput, SQL execution or constructor-only latency.

| Configuration, reported separately | rawdog median checked-loop ns/op | Elide median | Paired geometric Elide/rawdog cost ratio, 95% interval |
| --- | ---: | ---: | --- |
| OPcache; JIT disabled (primary) | 100.70 | 75.08 | 0.7809 [0.7075, 0.8618] |
| OPcache; tracing JIT | 54.39 | 42.72 | 0.7527 [0.6192, 0.9151] |

Lower cost ratios are faster. The primary checked-loop rate estimate is **1.2806×** rawdog, with a 95% interval of **1.1603–1.4134×**. The tracing-JIT estimate is separate: 1.3285× [1.0928–1.6150×]. Both meet the predeclared 5% noninferiority condition versus rawdog and support an improvement in this benchmark.

Every timed iteration includes object creation/helper dispatch, `getValue`, equality checking, checksum and loop work. No overhead was subtracted. All outliers remain; the developer machine was not proven physically exclusive. **5% noninferiority versus the direct-constructor reference was not established**, despite identical generated method ASTs. Identical code proves the absence of an extra per-call wrapper; it does not prove statistical equivalence or a production gain.

## Verify the published data

```sh
python3 benchmarks/rawdog-expression/verify.py
```

The verifier checks all **180 compact worker observations / 180 million measured operations**, source identities, runtime settings, zero-error statuses, fixed ordering and checksums, then recomputes every paired estimate from those observations. The original protocol is retained verbatim. Raw record hashes remain in `data/provenance.json`; the compact views omit original absolute local paths and preserve every measured value. Original raw files remain separately retained. `data/preliminary-diagnostic.json` is a separate nonprimary activation diagnostic, not a sample added to the campaign.

Thirty blocks use all six arm orders five times. Every worker is fresh, warms 4,096 iterations, and measures 1,000,000. OPcache/JIT-off is primary; tracing JIT repeats the fixed design separately. There were no timing failures, retries or exclusions. Confidence intervals use paired log costs and the predeclared Student-t constants; these conditional intervals do not establish universal performance. Each interval is per comparison, not a simultaneous family-wise 95% guarantee.

## Reproduce as a separate experiment

Use PHP **8.5.13**, Python 3.9+, and isolated Composer dependencies exposing Elide and the recorded native Expression implementation. The measured production-code reference is `1c86a9aa85365d96454e21c4ef94d44f02039fac`; the raw-expression pass and Expression source hashes are pinned in `data/source-certificate.json`. Changes to the pinned raw-expression pass, native Expression implementation or reconstructed/generated loop fail closed. The entire compiler implementation/version is not pinned by this narrow check; a reproduction remains a separate experiment.

```sh
# Default: compile, verify and activate, with no timing.
python3 benchmarks/rawdog-expression/run.py --autoload /path/to/isolated/vendor/autoload.php

# Explicit fixed campaign; output must be new and outside this repository.
python3 benchmarks/rawdog-expression/run.py --autoload /path/to/isolated/vendor/autoload.php \
  --measure --output /tmp/elide-expression-new-run
```

The harness downloads the exact public helper at commit `610797b932b207f5347c78c2f6b03ebb03682345` into the external output directory and checks SHA-256 `94e84e9fd12239c96e6ac63539f7f096aaf733253097cdcdcac42c90aeae89aa`. An existing file can instead be supplied with `--rawdog-file`; the same hash remains mandatory. No upstream helper source is copied into this repository, no Composer VCS repository is required, and no server is started.

The authored loop template is the same for all arms except the expression operation. Preparation uses the real compiler/build/activation path and checks its method AST against the direct constructor. A functional child also runs the compiled class with the rawdog function absent. All measured arms load the same helper file to equalize setup; worker startup and warmup are excluded. New runs retain command, stdout, stderr, exit and status files and refuse an existing output directory. Keep each new experiment separate; do not replace this dataset or select a favorable rerun.

## Explicit semantic boundary

`db.raw` intentionally bypasses facade mocking, database connection selection and `Connection::raw` overrides. This is an explicit intrinsic contract, **not** a transparent rewrite of every mutable DB facade use. The current pass supports recognized canonical facade calls with one positional argument. Named/unpacked/zero/extra arguments and callable forms retain native syntax; existing `Rawdog\rawdog` calls are not automatically rewritten.

The recorded correctness witness covers 17 value/fresh-object cases, object/resource/closure non-coercion, argument effects/exceptions and five unsupported call forms retained. The raw-expression feature existed before this experiment; this change publishes its proof and reproduction harness rather than introducing another helper.
