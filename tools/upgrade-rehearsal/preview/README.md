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
