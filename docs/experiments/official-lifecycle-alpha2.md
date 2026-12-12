# Official Laravel workload CPU and lifecycle diagnosis

The [audited report](results/official-lifecycle-alpha2/REPORT.md) describes a fixed historical alpha.2 diagnostic schedule. It does not establish HTTP throughput improvement or current release performance.

Both arms verified 1,200 paired workload responses plus one successful readiness request. Carbon formatting dominated sampled CPU work; worker recycling remained enabled and verified. Failed preparation and collection attempts remain identified separately.

The [evidence manifest](results/official-lifecycle-alpha2/manifest.json) links normalized CPU stacks, response hashes, lifecycle records and failure history to original hashes. The export excludes application source, response bodies, configuration and credentials. It passed independent privacy and provenance review before publication.
