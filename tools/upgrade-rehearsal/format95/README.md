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
