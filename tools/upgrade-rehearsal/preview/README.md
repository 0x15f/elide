# Versioned upgrade and rollback rehearsal

The [local run](php8.5-laravel13.json) exercised the real Packagist `v0.1.0-alpha.4` ZIP and an untagged `1.0.0-rc.1` rehearsal ZIP built from `23b0c4a2d70e265f641011058d3b15d2e973dcab`. Composer locked the preview at that exact version and revision. The rehearsal uses an isolated Composer package definition. There is no RC tag or published RC distribution.

On PHP 8.5.13 and Laravel 13.46.0 on macOS arm64, the 75 shared dependencies matched. Both incompatible artifact combinations failed activation. Each CLI worker loaded a previously unused class from its own immutable release after the symlink changed. A fresh worker returned to the original alpha after rollback. Both release trees retained their original hashes. An earlier setup attempt stopped before installation because Packagist DNS was unavailable in the sandbox.

The [format 95 protocol](../format95/) is unchanged except for the pinned version, commit and extra adapter digest. The verifier checks both the release metadata and compiler constant in Git. It rejects the development build even with a substituted version and commit. The [operator sequence and limitations](../README.md#operator-sequence) still apply. This check does not model an HTTP rollout or migrations.

## Replay

From a full checkout, regenerate the untagged commit locally. This works even after removal of the temporary rehearsal branch.

```sh
set -e
work=$(mktemp -d)
export ELIDE_REHEARSAL_SOURCE="$work/preview"
revision=$(python3 -B tools/stable/prepare_preview.py 26517c5a1bf069ff3cb114245507d68f5e1b5f1f "$ELIDE_REHEARSAL_SOURCE" 1.0.0-rc.1)
test "$revision" = 23b0c4a2d70e265f641011058d3b15d2e973dcab
suite=tools/upgrade-rehearsal/preview
python3 -B -m unittest discover -s "$suite"
python3 -B "$suite/adapter.py" --source "$ELIDE_REHEARSAL_SOURCE" verify "$suite/php8.5-laravel13.json"
```

For a fresh run in the same shell, use the Composer 2.11.4 PHAR. The parent runner checks its SHA-256 before use.

```sh
curl -fsSL --proto '=https' https://getcomposer.org/download/2.11.4/composer.phar -o "$work/composer.phar"
python3 -B "$suite/adapter.py" --source "$ELIDE_REHEARSAL_SOURCE" run "$work/releases" 13.46.0 --composer "$work/composer.phar"
python3 -B "$suite/adapter.py" --source "$ELIDE_REHEARSAL_SOURCE" verify "$work/releases/proof.json"
```

Select only `preview` in the [manual workflow](../../../.github/workflows/upgrade-rehearsal.yml) to run all three supported runtime pairs.

## Hosted version rehearsal

The [Linux matrix](https://github.com/0x15f/elide/actions/runs/49078577860) passed three runtime pairs on the first attempt. Each job used the [pinned workflow](https://github.com/0x15f/elide/blob/d55ea780d7f1fefc5e20d3aaa31ada3f0bdb385f/.github/workflows/upgrade-rehearsal.yml) to rebuild the same untagged commit. Both distribution ZIPs matched the local archives by SHA-256. Each installation pair shared 75 identical dependency references. Across all jobs the six mixed-format loads failed before overlay activation, six held workers loaded cold classes from their original directories, and three fresh workers restored the alpha after rollback. All six release directories retained their fingerprints.

| PHP | Laravel | Workflow archive | ZIP SHA-256 |
| --- | --- | --- | --- |
| 8.5.13 | [12.77.0](ci49078577860/php8.5-laravel12.json) | [16660986809](https://github.com/0x15f/elide/actions/runs/49078577860/artifacts/16660986809) | `72543fc5aadeea7ca01494e4dddcb25157f72c4bb9dfe031f1823d9158d77443` |
| 8.5.13 | [13.46.0](ci49078577860/php8.5-laravel13.json) | [16660628821](https://github.com/0x15f/elide/actions/runs/49078577860/artifacts/16660628821) | `e6a031668143951cbd3e016b0860fd0f89848e38a1445060d537527946608d7b` |
| 8.6.0 | [13.46.0](ci49078577860/php8.6-laravel13.json) | [16661455955](https://github.com/0x15f/elide/actions/runs/49078577860/artifacts/16661455955) | `4e527cd557ad21af45b82cba5bbcdcd20a4a27f2104d0a3694ff08f0d44cd6e8` |

The replay command above checks all three retained reports by digest and verifies their runtime, distribution and worker observations. Each JSON file is the original `proof.json` from its linked workflow archive.
