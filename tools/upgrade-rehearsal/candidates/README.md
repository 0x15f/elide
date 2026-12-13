# Reusable version rehearsal

The [manual workflow](../../../.github/workflows/upgrade-rehearsal.yml) accepts one full preview commit ID through `candidate`. Leave both historical switches unchecked. All three PHP and Laravel pairs rebuild the named preview from its pinned parent. This requires full Git history through the parent. No preview branch, release tag or published RC is needed.

```sh
gh workflow run upgrade-rehearsal.yml --ref main -f candidate=17e105212a4ebbfcbc61d7b527e051ab79809270
```

Each [reviewed descriptor](pins/) records the exact parent, preview commit, compiler version and artifact format. Add a descriptor named after the full preview SHA to rehearse another prerelease. Never change an existing pin. The runner regenerates the release via the [standard preparation script](../../stable/prepare_preview.py), checks the sole parent, compiler bytes, release metadata and permitted paths, then invokes the original hash-checked [upgrade and rollback protocol](../README.md). The proof records the selected descriptor digest. Adding a descriptor preserves earlier proofs.

## Local observations

| Unpublished rehearsal | Format | macOS arm64, PHP 8.5.13 and Laravel 13.46.0 |
| --- | --- | --- |
| [23b0c4a](pins/23b0c4a2d70e265f641011058d3b15d2e973dcab.json) | 95 | [Passed](local/23b0c4a.json) |
| [17e1052](pins/17e105212a4ebbfcbc61d7b527e051ab79809270.json) | 97 | [Passed](local/17e1052.json) |

Both previews use `1.0.0-rc.1` in separate Composer installations. The SHA identifies which build ran. Each pair used the published `v0.1.0-alpha.4` baseline, verified 75 shared dependency references, rejected both mixed-format combinations and returned to the original release after two held workers loaded cold classes across symlink changes. Both installation fingerprints remained intact. The first setup attempt could not resolve Packagist and stopped before installation. These CLI results do not establish live HTTP deployment safety or schema rollback.

## Replay and reproduce

```sh
set -e
export PREVIEW_SHA=17e105212a4ebbfcbc61d7b527e051ab79809270
work=$(mktemp -d)
export ELIDE_REHEARSAL_SOURCE="$work/preview"
suite=tools/upgrade-rehearsal/candidates
rehearse() {
    python3 -B "$suite/candidate.py" "$PREVIEW_SHA" "$ELIDE_REHEARSAL_SOURCE" "$@"
}
rehearse prepare
python3 -B -m unittest discover -s "$suite"
rehearse verify "$suite/local/$(printf %.7s "$PREVIEW_SHA").json"
```

For fresh installations in the same shell, use Composer 2.11.4. The runner checks its digest.

```sh
curl -fsSL --proto '=https' https://getcomposer.org/download/2.11.4/composer.phar -o "$work/composer.phar"
rehearse run "$work/releases" 13.46.0 --composer "$work/composer.phar"
rehearse verify "$work/releases/proof.json"
```

## Hosted format 97 upgrade and rollback

The [Linux matrix](https://github.com/0x15f/elide/actions/runs/49079626778) passed three runtime pairs on the first attempt. Each job used the [pinned workflow](https://github.com/0x15f/elide/blob/0cfe732a018cc2ccdaad29a06f1399e3c01f15bd/.github/workflows/upgrade-rehearsal.yml) to rebuild untagged commit `17e105212a4ebbfcbc61d7b527e051ab79809270`. Both distribution ZIPs matched the local archives by SHA-256. Each installation pair shared 75 identical dependency references. Across all jobs the six mixed-format loads failed before overlay activation, six held workers loaded cold classes from their original directories, and three fresh workers restored the alpha after rollback. All six release directories retained their fingerprints.

| PHP | Laravel | Workflow archive | ZIP SHA-256 |
| --- | --- | --- | --- |
| 8.5.13 | [12.77.0](ci49079626778/php8.5-laravel12.json) | [16661905484](https://github.com/0x15f/elide/actions/runs/49079626778/artifacts/16661905484) | `b9d55657eeff7edadc6528d4383d4c1baf8c2195039184d974125313e409dda1` |
| 8.5.13 | [13.46.0](ci49079626778/php8.5-laravel13.json) | [16661960457](https://github.com/0x15f/elide/actions/runs/49079626778/artifacts/16661960457) | `5a6bf545747692236c8ad734b3491c30439d8a27d731f4ee7c089c2a93708046` |
| 8.6.0 | [13.46.0](ci49079626778/php8.6-laravel13.json) | [16661930886](https://github.com/0x15f/elide/actions/runs/49079626778/artifacts/16661930886) | `edb7ebc30120e4a4c395c0d38a6345c2e51c989ae517ef674048742c15d8c469` |

The replay command above checks all three retained reports by digest and verifies their runtime, distribution and worker observations. Each JSON file is the original `proof.json` from its linked workflow archive.
