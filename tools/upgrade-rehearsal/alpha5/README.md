# Installed facade regression check for alpha.5

The [release PR snapshot](https://github.com/0x15f/elide/commit/73d29254a70fe9063c3bcdd772ab6a70eb878c49) passed both trait alias checks using the CLI defaults. Composer installed the published [alpha.4](https://packagist.org/packages/0x15f/elide#v0.1.0-alpha.4) from Packagist. The proposed alpha.5 came from an exact local Git archive of the PR revision. This checks an untagged candidate. Publication and any later PR revisions require separate verification.

All six fresh installations ran on PHP 8.5.13 with CLI OPcache enabled. Both [Laravel 12.77.0](php8.5-laravel12.json) and [Laravel 13.46.0](php8.5-laravel13.json) showed the following outcomes. Within each framework, all three arms had matching versions and source and distribution references for 75 shared packages.

| Configuration | Loaded facade dispatch | Same-line neighbor | Split-file duplicate |
| --- | --- | --- | --- |
| Native control in each install | Laravel | Correct | Correct |
| Alpha.4 defaults | Generated | Wrong service | Wrong service |
| Alpha.4 container only | Laravel | Correct | Correct |
| Alpha.5 defaults | Generated | Correct | Correct |

All three configurations passed `vendor/bin/elide verify --json`. The [runtime probe](probe.php) checked the source paths of the loaded facade and container methods and the file digests of generated owners. It ran the [Octane alias middleware fixtures](../../../benchmarks/octane/defaults/) with real Laravel request and response objects, comparing both service identities before and after middleware dispatch. Native and compiled probes ran in separate PHP processes. Each used two successive containers with distinct service identifiers and explicit root clearing. These CLI checks do not measure HTTP performance or live server isolation.

On alpha.4, remove `facades` and `managers` from the enabled passes, rebuild in a clean release directory and replace existing workers. The workaround tested here uses only `container`.

## Offline replay

Run from the repository root with full Git history, Git, PHP 8.5 and Python 3.10+. Reconstruct the immutable candidate so a later refresh of the PR branch does not change the source being checked.

```sh
set -eu
work="$(mktemp -d)"
suite=tools/upgrade-rehearsal/alpha5
python3 -B tools/stable/restore_alpha5.py "$work/source"
ELIDE_ALPHA5_SOURCE="$work/source" python3 -B -m unittest discover -s "$suite"
```

The six tests pin both reports by SHA-256, compare their production inventories against Git and check the identities, observations and expected failures. Offline replay cannot re-inspect the original installations.

## Repeat fresh installations

Continue in the same shell with network access, Composer 2.11.4 and PHP 8.5 with the framework extensions. The runner checks Composer's SHA-256 before invoking it. The first restricted local attempt could not resolve Packagist and stopped before installing anything. Both network-enabled runs used new work directories.

```sh
curl -fsSL --proto '=https' https://getcomposer.org/download/2.11.4/composer.phar -o "$work/composer.phar"
for version in 12.77.0 13.46.0; do
  python3 -B "$suite/compare.py" --source "$work/source" run "$work/$version" "$version" --composer "$work/composer.phar"
  python3 -B "$suite/compare.py" --source "$work/source" verify "$work/$version/proof.json"
done
```

The runner verifies the installed production files against Git and each source ZIP, checks the framework commit, runs CLI initialization, compilation and verification, then checks service behavior and ownership. It resolves transitive dependencies afresh and rejects mismatches within a comparison. Future archive bytes or dependency resolutions may differ. Retain failures and keep work directories, logs and lock files private. Only the bounded reports belong in this directory.
