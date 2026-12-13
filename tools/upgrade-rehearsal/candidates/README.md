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
