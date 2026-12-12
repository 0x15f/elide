# Official workload: descriptive CPU and worker lifecycle diagnosis

This diagnostic uses the historical Elide alpha 2 runtime with the official Laravel benchmark workload. It does **not** establish an HTTP throughput improvement or describe current Elide release performance.

A fixed sequential schedule ran native Laravel, then Elide. Each arm performed 200 warmup and 1000 captured requests using the same six-endpoint round robin, with four workers and max 500 requests per worker. All 1,200 workload response pairs matched in endpoint, status and body hash. Every readiness attempt is retained separately: native needed two transport attempts and Elide six; each produced one successful readiness request. Thus each arm completed 1,201 server request cycles.

The pinned runtime was PHP 8.5.13 ZTS, Laravel 13.42.0, Octane 2.24.0 and Elide 0.1.0-alpha.2 at `3f99156d3a6e47edd0acbfb06f3b88b0ccbc7020`. CLI OPcache was enabled, JIT disabled. The unchanged diagnostic provider used Excimer 1.2.6 with a 5 ms CPU sampling period. This configuration and its historical source are recorded in context.json.

| Capture-only observation | Native | Elide |
| --- | ---: | ---: |
| CPU sample events |687|744|
| Carbon::isoFormat leaf |24.60%|21.77%|
| All Carbon leaf samples |44.69%|42.07%|
| Eloquent inclusive samples |82.97%|80.65%|
| Container/Application inclusive samples |5.39%|4.17%|

These samples point toward date formatting and model serialization/attribute behavior as useful investigation targets for this workload. Inclusive categories overlap and must not be summed. Sample event counts are **not** a speed ratio. This one sequential, instrumented schedule cannot establish throughput, confidence bounds or a causal performance change. CPU sampling excludes database/network waiting; stack attribution and the small sample budget limit precision.

The lifecycle record proves actual worker recycling. Each arm had six generations: four active workers before stop, plus two fully retired 500-request generations. Retired workers reported native_count 500 and max_requests, with complete ordered stopping, stopped and shutdown events. All 1,201 request/flush/completion cycles were accounted for with contiguous per-generation sequences and no reported sink failures. Complete externally observed active files were stable for two seconds. Closed files extended those exact prefixes; already retired files remained byte-identical.

Capture-only CPU data is the append tail after the verified warmup prefix. The provider flushes on RequestHandled, so this is an operational capture boundary, not proof that every nanosecond of the lifecycle was sampled. Worker recycling remains part of the unchanged workload. A final complete JSONL line cannot prove the return value of its own subsequent fflush; the evidence demonstrates externally visible complete records and no reported preceding sink failures.

Failed attempts are retained and summarized in attempt-history.json. Schedule 1 completed native requests but its collector wrongly required four total generations, rejecting two legitimate retired workers. Elide did not run in that attempt. The repaired collector was tested against its retained data and negative controls, independently reviewed, and frozen before the separately authorized schedule 2. No failed samples were pooled into the successful schedule. Earlier preparation/transport/lifecycle failures are separately recorded with original terminal hashes.

All known owned benchmark/profiling projects were stopped after completion. Original application sources/resources were preserved. This export contains observed measurements, dependency stack symbols and response hashes; it contains no application source code, response bodies, configuration values or credentials. manifest.json identifies every original hash and explicitly describes normalization/redaction derivatives. Raw source paths, PIDs, timestamps and opaque worker identifiers are omitted or normalized. The upstream application source is not redistributed.
