# Installed release scenarios

The [workflow](../../.github/workflows/stable-consumers.yml) creates an official Laravel application, installs the candidate from a Composer distribution archive and runs the existing installed baseline first. Every scenario receives a separate copy with the original dependency lock and installed Elide source. Generated baseline overlays stay out of those copies. Test data is synthetic.

| Scenario | What the check establishes |
| --- | --- |
| [CLI defaults](defaults/) | Exact init configuration, generated facade dispatch, callback selection, live replacements and fallback. Only a separate diagnostic copy contains counters. |
| [Web](web/) | Two simulated browsers through the HTTP kernel, encrypted cookies, session authentication, CSRF, policy decisions and database writes. |
| [Transactions](transactions/) | SQLite savepoints, rollback, deferred work, events, serialized synchronous jobs and durable state on a second connection. |
| [Queue](queue/) | An actual asynchronous SQLite worker processing serialized jobs, runtime binding changes, retry, failure and recovery. |

A passing report covers its specific observations. It cannot establish equivalence across arbitrary accessors, session stores, external drivers, coroutine overlap or crash recovery. The CLI defaults test uses a conventional string accessor. Opt-in passes in other scenarios remain separate from defaults.

## Replay the format 97 candidate

From a full checkout of the matching production source, install development dependencies and run the following with Python 3.10+ and PHP 8.5.

```sh
python3 -B tools/stable/replay_candidate.py
```

The replay checks the current compatibility records and option matrix, regenerates an untagged version in a temporary clone and verifies the [reviewed CI summary](results/rehearsal-17e1052.json), installed scenarios, [rollback](../upgrade-rehearsal/candidates/) and both Octane profiles. It checks the digest of the versioned CI summary and the source and workflow identities it records. Repeating the full hosted test suites or timing HTTP requests requires separate runs. The [release gates](../../compatibility/release-gates.md) describe the tested scope.

## Run locally

Use a clean checkout, PHP 8.5 with SQLite and Composer 2. The following example uses the Laravel 13 pair. The workflow also runs PHP 8.5 with Laravel 12.77 and PHP 8.6 with Laravel 13.46.

```sh
work=$(mktemp -d)
python3 -B tools/installed-integration/run.py --package-root . \
  --output-dir "$work/baseline" --composer "$(command -v composer)" \
  --php-version 8.5 --framework-version 13.46.0 --skeleton-version v13.11.0
python3 -B tools/stable/run.py "$work/baseline" "$work/scenarios"
python3 -B tools/stable/verify.py --commit "$(git rev-parse HEAD)" "$work/scenarios/proof"
```

Only the five files in the proof directory are intended for review and publication. Keep application copies, environment files and raw process logs private. A failure retains per-scenario stdout, stderr and the error in its private working directory. Use a fresh output path for each attempt.

The verifier checks the installed production inventory against the current checkout and runs the scenario oracles over saved observations. Use the tested source for historical replays. Supply `--matrix` with all three proof directories to reject duplicate or missing pairs. Verify archive provenance separately before trusting a downloaded report.

## Format 97 alpha.5 rehearsal

The [installed run](https://github.com/0x15f/elide/actions/runs/49124021498) passed all four scenarios on all three pairs at [`a0964f9`](https://github.com/0x15f/elide/commit/a0964f9b459cbafdfa03a7f3300d727e4de003a9). This untagged `0.1.0-alpha.5` build has the same Git tree as [`73d2925`](https://github.com/0x15f/elide/commit/73d29254a70fe9063c3bcdd772ab6a70eb878c49). The checks used a local Composer archive and do not establish Packagist availability.

| PHP / Laravel | Original archive | SHA-256 of ZIP |
| --- | --- | --- |
| [8.5 / 12.77.0](results/ci49124021498/8.5-12.77.0/) | [16680455992](https://github.com/0x15f/elide/actions/runs/49124021498/artifacts/16680455992) | `345697bbf3b539f5ad0251ac2473df1177d6ff34f79e3139231124e76cde2dc2` |
| [8.5 / 13.46.0](results/ci49124021498/8.5-13.46.0/) | [16680760419](https://github.com/0x15f/elide/actions/runs/49124021498/artifacts/16680760419) | `62725366e22fc58900fa3de557bd8da5baa084a0cdaf01554f70178db338ae70` |
| [8.6 / 13.46.0](results/ci49124021498/8.6-13.46.0/) | [16679504407](https://github.com/0x15f/elide/actions/runs/49124021498/artifacts/16679504407) | `969e9bfc2eaab86e85a0f6ce7638cadf528d659c4fae3e55b09ba13d27989b29` |

Recreate the source from full Git history and verify the reports against that tree.

```sh
work=$(mktemp -d)
candidate=$(python3 -B tools/stable/prepare_preview.py 73fe59ffd49d4ff4f8aacb54238485e242d1f2a4 "$work/alpha" 0.1.0-alpha.5)
test "$candidate" = a0964f9b459cbafdfa03a7f3300d727e4de003a9 &&
  python3 -B "$work/alpha/tools/stable/verify.py" --matrix --commit "$candidate" tools/stable/results/ci49124021498/*
```

## Format 97 evidence

[Normal archive](https://github.com/0x15f/elide/actions/runs/49079339525) and [version rehearsal](https://github.com/0x15f/elide/actions/runs/49079340695) both passed all four scenarios on all three pairs. Both jobs used [0a7cbc8](https://github.com/0x15f/elide/commit/0a7cbc8cb3a50ee45583b406433e9c68d504712f) as their starting point. All three version rehearsals produced the same detached commit from 37 changesets. It has a test-only version string and has never been published. The [additional Octane probes](../../benchmarks/octane/defaults/) check service identity for both trait alias regressions. The four scenarios here also passed on [format 96](https://github.com/0x15f/elide/actions/runs/49079147951) and [its preview](https://github.com/0x15f/elide/actions/runs/49079147226), which missed the split-file case.

| Build, PHP / Laravel | Original archive | SHA-256 of ZIP |
| --- | --- | --- |
| [normal 8.5 / 12.77.0](results/ci49079339525/8.5-12.77.0/) | [16661037703](https://github.com/0x15f/elide/actions/runs/49079339525/artifacts/16661037703) | `ab5ff7b07b9289b55a9df9fa2a75ad46e193c21f6c65b9f83e8258527010dea5` |
| [normal 8.5 / 13.46.0](results/ci49079339525/8.5-13.46.0/) | [16661792191](https://github.com/0x15f/elide/actions/runs/49079339525/artifacts/16661792191) | `33496c83dec742690fba3f9cbbf1aa11013025fb0d11e34055c0a9c71479baff` |
| [normal 8.6 / 13.46.0](results/ci49079339525/8.6-13.46.0/) | [16660979620](https://github.com/0x15f/elide/actions/runs/49079339525/artifacts/16660979620) | `6c46c443f68afdcb0786fb3a12f41726d1226559c079d4221cbbdc0e5cb5f363` |
| [preview 8.5 / 12.77.0](results/ci49079340695/8.5-12.77.0/) | [16661124036](https://github.com/0x15f/elide/actions/runs/49079340695/artifacts/16661124036) | `21b23d6e06a3bfeca5368103a36ca231d1f5562d989aa9cd2c53e0f61cb008fe` |
| [preview 8.5 / 13.46.0](results/ci49079340695/8.5-13.46.0/) | [16661009528](https://github.com/0x15f/elide/actions/runs/49079340695/artifacts/16661009528) | `ae3ba054f500c26af71275b9b89b501b4af90e54b719fcbd53d0e4e6d06ee61d` |
| [preview 8.6 / 13.46.0](results/ci49079340695/8.6-13.46.0/) | [16661676644](https://github.com/0x15f/elide/actions/runs/49079340695/artifacts/16661676644) | `a11d1c01bce3d2e0aa4d3b4de6b5cc4b17092cb6981cbb71ee4da3a7d0a9335a` |

Run the first command on a checkout with matching production files. Recreate the versioned candidate separately to check the same observations against its exact source.

```sh
base=0a7cbc8cb3a50ee45583b406433e9c68d504712f
python3 -B tools/stable/verify.py --matrix --published --commit "$base" tools/stable/results/ci49079339525/*
work=$(mktemp -d)
preview=$(python3 -B tools/stable/prepare_preview.py "$base" "$work/preview" 1.0.0-rc.1)
test "$preview" = 17e105212a4ebbfcbc61d7b527e051ab79809270 &&
  python3 -B "$work/preview/tools/stable/verify.py" --matrix --commit "$preview" tools/stable/results/ci49079340695/*
```

## Format 95 evidence (historical)

[Normal archive](https://github.com/0x15f/elide/actions/runs/49077765073) and [version rehearsal](https://github.com/0x15f/elide/actions/runs/49077766742) both passed all four scenarios on all three pairs. Both jobs used [26517c5](https://github.com/0x15f/elide/commit/26517c5a1bf069ff3cb114245507d68f5e1b5f1f) as their starting point. All three version rehearsals produced the same detached commit from 35 changesets. It has a test-only version string and has never been published. These checks do not establish execution of the optional Carbon specialization.

| Build, PHP / Laravel | Original archive | SHA-256 of ZIP |
| --- | --- | --- |
| [normal 8.5 / 12.77.0](results/ci49077765073/8.5-12.77.0/) | [16660559307](https://github.com/0x15f/elide/actions/runs/49077765073/artifacts/16660559307) | `c4b9c1cf26bcea1bacf39d4c0847c12644edc925ebfe0fcd22ac4af06bc57301` |
| [normal 8.5 / 13.46.0](results/ci49077765073/8.5-13.46.0/) | [16661145301](https://github.com/0x15f/elide/actions/runs/49077765073/artifacts/16661145301) | `9c05463100f484c77f5483cb1c2892521585c9f3fcc3f137180ecb47d7a5b588` |
| [normal 8.6 / 13.46.0](results/ci49077765073/8.6-13.46.0/) | [16660459815](https://github.com/0x15f/elide/actions/runs/49077765073/artifacts/16660459815) | `6fe83294664d8d8612c1914fbcfbbbaa71fabfd92be5cbc1a0bb5fdb700f13e9` |
| [preview 8.5 / 12.77.0](results/ci49077766742/8.5-12.77.0/) | [16659904496](https://github.com/0x15f/elide/actions/runs/49077766742/artifacts/16659904496) | `df37ab2c331c263a3ee90194db7d8adfe7890ded5548caa8624092a83e56b882` |
| [preview 8.5 / 13.46.0](results/ci49077766742/8.5-13.46.0/) | [16660604114](https://github.com/0x15f/elide/actions/runs/49077766742/artifacts/16660604114) | `2d606c87208a76e81406af3828be3e8d10d1a99a6063dbbec1bd7da7b3ec7253` |
| [preview 8.6 / 13.46.0](results/ci49077766742/8.6-13.46.0/) | [16660693791](https://github.com/0x15f/elide/actions/runs/49077766742/artifacts/16660693791) | `fe9249f4c255d0159be4de123d31a0d8dcea9f0ba254e65c81263fec44ca4d83` |

Run the first command on a checkout with matching production files. Recreate the versioned candidate separately to check the same observations against its exact source.

```sh
base=26517c5a1bf069ff3cb114245507d68f5e1b5f1f
python3 -B tools/stable/verify.py --matrix --published --commit "$base" tools/stable/results/ci49077765073/*
work=$(mktemp -d)
preview=$(python3 -B tools/stable/prepare_preview.py "$base" "$work/preview" 1.0.0-rc.1)
test "$preview" = 23b0c4a2d70e265f641011058d3b15d2e973dcab &&
  python3 -B "$work/preview/tools/stable/verify.py" --matrix --commit "$preview" tools/stable/results/ci49077766742/*
```

## Format 94 evidence (historical)

[Run 49075312149](https://github.com/0x15f/elide/actions/runs/49075312149) passed all four scenarios in all three jobs on the first attempt at [fd37cc5](https://github.com/0x15f/elide/commit/fd37cc58190e9729d04c0572aeeae1a89d7718d9). The archived package was built from that commit. This check does not install a newly released version from Packagist.

| Pair | Original artifact | ZIP SHA-256 |
| --- | --- | --- |
| [PHP 8.5.13 / Laravel 12.77](results/ci49075312149/8.5-12.77.0/) | [16659915924](https://github.com/0x15f/elide/actions/runs/49075312149/artifacts/16659915924) | `5844ea1ae7fd813ba2cbbbd855c18b80ef897bba2ad66b7e7375e658efe7bcde` |
| [PHP 8.5.13 / Laravel 13.46](results/ci49075312149/8.5-13.46.0/) | [16659841455](https://github.com/0x15f/elide/actions/runs/49075312149/artifacts/16659841455) | `d3cd869b23cda98df62f93011a3cb3b057be5a68371cd99447e9301aa40e091b` |
| [PHP 8.6.0 / Laravel 13.46](results/ci49075312149/8.6-13.46.0/) | [16658874120](https://github.com/0x15f/elide/actions/runs/49075312149/artifacts/16658874120) | `a532c1842e1a8e141423423a0982570ca683043ae3e479752a32661ad110fb31` |

The 15 retained JSON files include one manifest and four reports per runtime. The default configuration exercised callback filtering and dispatch, warm and cold facade resolution, literal and dynamic method calls and preloaded framework fallback. Web checks covered 27 requests per arm per pair. The SQLite transaction oracle preserves the native version difference for rollback callbacks on a committed child savepoint. Each queue worker handled five attempts across three jobs, including two releases, one terminal failure and successful recovery.

```sh
python3 -B tools/stable/verify.py --published --matrix --commit fd37cc58190e9729d04c0572aeeae1a89d7718d9 \
  tools/stable/results/ci49075312149/*
```

## Rehearse the version change

The manual workflow's optional `preview` setting runs the same four checks on a detached, untagged `1.0.0-rc.1` build. It uses the ordinary release tooling to consume pending changesets **in a separate local clone**. The only production difference allowed is the compiler version string. The rehearsal fails if release metadata disagrees, if there are no changesets or if the requested version would go backwards. It does not authorize a release.

Reconstruct a specific test tree in a fresh checkout with Git history. Replace `base` with the full source commit used in the workflow to replay historical reports. Git creates a local detached commit using the parent timestamp and a fixed rehearsal identity. No branch or tag moves.

```sh
base=$(git rev-parse HEAD)
work=$(mktemp -d)
preview=$(python3 -B tools/stable/prepare_preview.py "$base" "$work/preview" 1.0.0-rc.1)
git diff "$base" "$preview" -- src bin composer.json
```

[The initial preview](https://github.com/0x15f/elide/actions/runs/49076728991) failed the archive check on all three pairs before installation. Composer included the linked worktree's `.git` pointer. No scenario ran and no archive was published. The preview now uses a full local clone with its remote removed. The archive gate still rejects Git metadata.

### Recorded version rehearsal

[Run 49076890853](https://github.com/0x15f/elide/actions/runs/49076890853) started at [94da5c4](https://github.com/0x15f/elide/commit/94da5c4e3638a88221b951288e86bf46f4606f3d). All three runners independently produced the same detached commit `692a66ab20315d02cf86d828cd5f498190bab018`. It consumed 33 changesets and changed only the version string within the production inventory. All 12 installed scenarios passed. This preview used the label `1.0.0-rc.1` solely for testing. No tag or package was published.

| Reports | Artifact | ZIP SHA-256 |
| --- | --- | --- |
| [PHP 8.5.13 / Laravel 12.77](results/ci49076890853/8.5-12.77.0/) | [16660084240](https://github.com/0x15f/elide/actions/runs/49076890853/artifacts/16660084240) | `c68bef433dd87abe5c291e94ea96bb6bd24060baa04a27c24bb09c763ab66b1b` |
| [PHP 8.5.13 / Laravel 13.46](results/ci49076890853/8.5-13.46.0/) | [16659989777](https://github.com/0x15f/elide/actions/runs/49076890853/artifacts/16659989777) | `c1015336adbb737cdd41260b02fac2fb4f18c735e643b8be20c95e479919ccdb` |
| [PHP 8.6.0 / Laravel 13.46](results/ci49076890853/8.6-13.46.0/) | [16660099218](https://github.com/0x15f/elide/actions/runs/49076890853/artifacts/16660099218) | `a2baaf5fc5a6b56f08fbc57d75570e812c672981f095c8e64c3f39c1c7d33386` |

Replay in a checkout with complete Git history. The verifier must run from the preview tree because it compares all installed production hashes.

```sh
work=$(mktemp -d)
base=94da5c4e3638a88221b951288e86bf46f4606f3d
preview=$(python3 -B tools/stable/prepare_preview.py "$base" "$work/preview" 1.0.0-rc.1)
test "$preview" = 692a66ab20315d02cf86d828cd5f498190bab018 &&
  python3 -B "$work/preview/tools/stable/verify.py" --matrix --commit "$preview" \
    tools/stable/results/ci49076890853/*
```

The three jobs cover the installed baseline and four scenarios. Broader upstream compatibility and HTTP throughput for a signed-off release still require their own measurements against that exact build.
