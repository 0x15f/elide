# Linux compatibility and performance confirmation tooling

This experimental tooling prepares the public synthetic Laravel application in a fresh Linux x64 environment. The workflow defaults to **readiness**: it compiles and verifies artifacts, checks native/compiled behavior without measured requests, freezes source/runtime evidence, uploads the scoped evidence, and exits. Explicit confirmation additionally requires a published fixed-sample plan and exact approval bound to the prepared proof before any timer runs. Source tests alone establish neither runtime readiness nor throughput.

The runtime derives from an exact official PHP 8.5.13 NTS linux/amd64 image. Its actual image ID, package inventory, PHP binary, extensions and shared libraries are retained. The derived apt installation is not a bit-reproducible rebuild unless its package repository and package bytes are separately pinned. A fresh GitHub-hosted VM is not dedicated physical hardware.

The default workflow is `.github/workflows/synthetic-confirmation-linux.yml`. It requires full published tooling and candidate commits and a unique experiment ID. The adapter deliberately accepts one source-reviewed candidate; update and review that exact pin after freezing a new candidate. Do not dispatch a different candidate by weakening the identity checks.

Source tests use temporary files and simulated subprocess/API responses:

```sh
python3 -m unittest discover -s tools/confirmation -p 'test_*.py'
python3 -m unittest discover -s tools/confirmation/prepare-adapter -p 'test_*.py'
python3 -m unittest discover -s tools/confirmation/oci -p 'test_*.py'
```

The separate confirmation components require a published preregistration and exact root approval bound to the run, source, workflow, prepared proof and uploaded artifact. They preserve the original independently written workload and native baseline, fixed sample counts, response checks and acceptance rule. Readiness never authorizes measurement. Historical ARM results must remain separate from any future Linux experiment; no universal application gain is implied.

Uploads use exact frozen file inventories and verified generated-artifact lists. They include public synthetic source and hidden Elide artifacts, and exclude checkout Git internals, Composer authentication, operational caches and private application configuration. All recoverable failed attempts must remain visible; missing correctness or evidence prevents acceptance.

The canonical files in `originals/` and the historical `prepare-adapter/helper-proof-original.php` verifier are immutable source fixtures. Their exact bytes are checked by the source manifest and protocol; narrowly scoped Pint exclusions preserve that identity. Other PHP tooling, including the current helper proof and runtime inventory, remains subject to formatting checks.
