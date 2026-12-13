# Upgrade from the published alpha to format 95

This supplemental [adapter](adapter.py) verifies the original rehearsal source hashes before loading an isolated copy of the runner. It changes only the candidate pin and adds its own source digest to the proof. The [original format 94 rehearsal](../README.md) remains the default. Select `format95` in the [manual workflow](../../../.github/workflows/upgrade-rehearsal.yml) to exercise format 95.

The [local observation](php8.5-laravel13.json) passed with PHP 8.5.13 and Laravel 13.46 on macOS arm64. The baseline used the real Packagist ZIP for v0.1.0-alpha.4, format 83. The candidate used the archived public [26517c5](https://github.com/0x15f/elide/commit/26517c5a1bf069ff3cb114245507d68f5e1b5f1f) source, format 95. All 75 shared package identities matched. Two incompatible combinations rejected activation. Both old and new CLI workers loaded cold classes from their original release across the switches. The final fresh process returned to the original release and both trees remained unchanged.

The [operator sequence and limitations](../README.md#operator-sequence) still apply. This test exercises CLI workers and symlinks. It does not test a rolling live HTTP server deployment or persistent schema changes.

Run from a checkout with full Git history.

```sh
python3 -B -m unittest discover -s tools/upgrade-rehearsal/format95
python3 -B tools/upgrade-rehearsal/format95/adapter.py verify tools/upgrade-rehearsal/format95/php8.5-laravel13.json
```

To exercise fresh installations, follow the parent rehearsal's Composer 2.11.4 instructions, replacing `tools/upgrade-rehearsal/rehearse.py` with `tools/upgrade-rehearsal/format95/adapter.py` in both commands.

## Linux upgrade and rollback

The [hosted matrix](https://github.com/0x15f/elide/actions/runs/49078195313) passed all three pairs on the first attempt with [the pinned adapter](https://github.com/0x15f/elide/commit/6d0f9d5c27717b0dbcca6d34bd7cb7675559a31c). Each Linux x86-64 job installed the Packagist format 83 release and the archived format 95 candidate. Both archives matched the local run by SHA-256. Dependency identities matched across the 75 shared packages within each pair. All six cross-format activation attempts failed as expected before overlay registration. All six workers held across a release switch loaded the correct cold class. Every release tree kept its original fingerprint.

| PHP | Laravel | Original workflow archive | ZIP SHA-256 |
| --- | --- | --- | --- |
| 8.5.13 | [12.77.0](ci49078195313/php8.5-laravel12.json) | [16661106744](https://github.com/0x15f/elide/actions/runs/49078195313/artifacts/16661106744) | `3e16ecd8ecadec0db78c613ba8deaf07afd92c185d4767a3b3cd54b080a3eb72` |
| 8.5.13 | [13.46.0](ci49078195313/php8.5-laravel13.json) | [16660704559](https://github.com/0x15f/elide/actions/runs/49078195313/artifacts/16660704559) | `2f9e2bb8ab1215eac6785e1c168c2bc78e503c1b495199ee2f4816bd788c1afc` |
| 8.6.0 | [13.46.0](ci49078195313/php8.6-laravel13.json) | [16660772687](https://github.com/0x15f/elide/actions/runs/49078195313/artifacts/16660772687) | `95887867278ccaceefa62dd9eb379371776dff5ec868dc5d923a9220c26c4c79` |

The discovery command above checks the three retained JSON file hashes, runtime pairs, distribution archive digests and the original rehearsal assertions.
