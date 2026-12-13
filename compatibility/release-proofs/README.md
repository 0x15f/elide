# Matching release evidence to the prepared package

Changing the compiler version changes the production inventory. A successful test of the development checkout cannot establish release eligibility by itself. Each descriptor here pairs a reviewed production proof with three installed scenario manifests for the same source commit.

## Alpha.5

The untagged [rehearsal](https://github.com/0x15f/elide/commit/a0964f9b459cbafdfa03a7f3300d727e4de003a9) and [original PR 10 snapshot](https://github.com/0x15f/elide/commit/73d29254a70fe9063c3bcdd772ab6a70eb878c49) both have Git tree `d9207622556205dd823c6b1bbda46c400075a81d`. They contain the same 37 changesets in the release record, compiler version `0.1.0-alpha.5` and artifact format 97. The release bot refreshes the proposal as main advances. Later evidence and documentation changes can change the archive bytes. The validator requires all 134 production files and the release metadata to match.

| Check | Scope |
| --- | --- |
| [Repository](https://github.com/0x15f/elide/actions/runs/49124016466) | PHP 8.5 with Laravel 12 and 13, PHP 8.6 with Laravel 13 |
| [Installed package](../installed-current-a0964f9.json) | Baseline, branch counters, lazy controllers, security, events and cached boot |
| [Full and selected Laravel comparisons](https://github.com/0x15f/elide/actions/runs/49124016434) | The selected Laravel 12 suites have the same 20 errors in both arms |
| [Installed scenarios](../../tools/stable/#format-97-alpha5-rehearsal) | CLI defaults, web, transactions and asynchronous SQLite queue |
| [Facade regressions](../../tools/upgrade-rehearsal/alpha5/) | Both trait aliases across fresh Composer installations on PHP 8.5 |

## Rehearse before merging

Use a disposable full clone of main while the changesets are pending. The first command below retrieves the historical source if the clone only tracks main. Keep the rehearsal branch available for future replays.

```sh
git fetch origin refs/heads/rehearsal/alpha5-a0964f9:refs/remotes/origin/rehearsal/alpha5-a0964f9
php tools/release.php prepare
python3 -B tools/stable/stage_release_proof.py
php tools/release.php check
python3 -B tools/installed-integration/validate_current_proof.py
git diff --stat
```

The [release workflow](../../.github/workflows/releases.yml) makes these changes on the proposed release branch. Preparation checks the release record, changelog, compiler, proof origins and installed scenarios. It changes only the current proof, its link in the compatibility map and the option matrix's scenario index in addition to the standard release files. The script restores the prior pointers on validation failure. New versions without a descriptor still require fresh evidence before publication.

Review the exact proposed changes, including the three pointer updates. Bot-created PR workflows may require a maintainer to approve them in GitHub. A successful separate branch run leaves those approvals outstanding. Merging the release PR can trigger publication after the merged commit passes CI and the full production validator. Rehearsal alone never creates a tag.
