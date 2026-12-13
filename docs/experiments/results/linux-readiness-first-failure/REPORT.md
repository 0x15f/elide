# First Linux readiness attempt: failed before a complete freeze

**This untimed readiness attempt failed.** It provides no completed readiness/freeze, measured performance result, HTTP throughput improvement, confidence bound or acceptance of the 60% target.

The run was [GitHub Actions 49049263944](https://github.com/0x15f/elide/actions/runs/49049263944), executing preregistration/workflow source `d4a39bdaf0e1e5766d1d7b0b874a9406154d24aa` against candidate `3c6aff8e778191729673c1df6cb2bed8a51e0c8f`. Its plan explicitly authorized **readiness only**: no timing and no approval polling.

## Observed failure

The preparation adapter reached line 122 while combining native and stock source-owner metadata. Native output represented its empty owner collection as JSON `[]`, which Python decoded as a list. Applying mapping expansion to that list raised `TypeError: 'list' object is not a mapping`. The owned-runtime preparation `docker exec` exited 1, and the workflow reported `FAILED_RETAINED`.

The full available failure stderr is retained in the OCI journal and failed workflow-step log. This is a preparation-adapter failure. It is not a measured candidate performance failure, and successful earlier subprocesses do not make the complete readiness attempt successful.

| Retained partial observation | Result | Limit |
| --- | --- | --- |
| Native clockless subprocess | Exit 0; 1,025 correctness cycles; zero measured cycles | Partial check only; no completed source-owner merge/freeze |
| Stock clockless subprocess | Exit 0; 1,025 correctness cycles; zero measured cycles | Partial check only; no completed source-owner merge/freeze |
| Native/stock response hash | Identical | Correctness observation, not elapsed time or speed evidence |
| Helper specialization subprocess | Exit 0; ordered 37 helpers and qualified-method equivalence recorded | Helper proof only; not full readiness |
| Overall readiness status | `FAILED_RETAINED` | `timing_started=false`, `approval_polled=false` |
| Owned-container removal | Exact created CID removed; exit 0 | Cleanup command evidence, not an idle-host claim |

The retained runtime metadata reports PHP 8.5.13 NTS on Linux x86_64, Laravel 13.46.0, CLI OPcache and tracing JIT. These are partial runtime observations; no complete final runtime/source/artifact freeze was produced by this attempt. Native owner `[]` is retained exactly; it has not been silently replaced by a map in this evidence.

## Provenance and retention

[Artifact metadata](artifact-api.json) binds artifact `16648536796` to run `49049263944` and the exact workflow source. The original ZIP was independently downloaded and verified: **68,224 bytes**, SHA-256 `3087a79303509d5086eb099c161acc67186f3a91cb1bc6005bda23278f0b8626`. All **40 ZIP file members** matched the retained original bytes. The main evidence folder contains 39 files: its export manifest plus 38 manifest-bound records. One additional build-log file is present under `elide-runtime-build/`.

Both image-build logs are byte-identical, 16,401 bytes each, SHA-256 `2b09a19ac714c62ee7e1f38740ec40051a94c8298554757e07ed15c708b1289d`; both are preserved rather than deduplicated. The [public manifest](manifest.json) records every original and exported SHA-256 and byte size, including empty stderr files. Available command inputs, stdout, stderr, runtime data, statuses, partial proofs and the complete failed-step log remain verbatim.

Exact cleanup was independently checked against the OCI journal: the created container ID `94d6c2e5117494a3797ab8fc05003f603d9e60ec4221c72aee2b68db1696d2c8` is the same ID passed to successful stop and removal commands. The cleanup record concerns this owned runtime only.

Public GitHub-hosted runner paths and already-public Elide workflow/tooling code remain in the raw evidence. This export contains no company application code, private local workstation paths, credentials, authentication data or externally unlicensed benchmark application source. No path normalization was needed; all 40 artifact files and the failed-step log remain byte-verbatim. The original ZIP and all raw inputs remain privately retained as well. Any later attempt must be identified separately; this failure is not replaced, pooled or turned into a success by a subsequent run.
