"""Versioned cached boot/provider gate in a separate offline copied consumer."""
from __future__ import annotations
import hashlib
import importlib.util
import json
from pathlib import Path
import shutil
from extension_runner import digest, require, snapshot



def protocol_inventory(directory):
    require(not any(path.is_symlink() for path in directory.rglob('*')), 'Cached protocol cannot contain symlinks')
    return {str(path.relative_to(directory)): digest(path) for path in directory.rglob('*') if path.is_file() and '__pycache__' not in path.parts and path.suffix in ('.php', '.py', '.md')}

def package_identity(path, installed=False):
    data = json.loads(path.read_text())
    packages = data['packages'] if installed else data.get('packages', []) + data.get('packages-dev', [])
    return {p['name']: {k: p.get(k) for k in ('version', 'source', 'dist')} for p in packages}



def validate_vendor_changes(before, after, fixture_expected):
    def mutable(path):
        name = Path(path)
        return path == 'autoload.php' or path in ('composer/installed.json', 'composer/installed.php', 'composer/platform_check.php') or (name.parent == Path('composer') and name.name.startswith('autoload_') and name.suffix == '.php') or path.startswith('elide-fixture/discovery-probe/')
    require({k: v for k, v in before.items() if not mutable(k)} == {k: v for k, v in after.items() if not mutable(k)}, 'Unrelated vendor implementation/package bytes changed')
    actual_fixture = {k.removeprefix('elide-fixture/discovery-probe/'): v for k, v in after.items() if k.startswith('elide-fixture/discovery-probe/')}
    require(actual_fixture == fixture_expected, 'Installed synthetic fixture package differs from protocol inventory')


def prepare_artifacts(destination, script):
    # Cache generation is completed explicitly before producer execution. No
    # prepare/Compiler boot is permitted to rewrite these deployment caches.
    artifacts = ('.elide-cached-boot', '.elide-cached-boot-lazy', '.elide-cached-boot-diagnostic')
    frozen = {'bootstrap/cache': snapshot(destination / 'bootstrap/cache')}
    preparation = {}
    checkpoints = []
    def verify():
        for name, expected in frozen.items():
            require(snapshot(destination / name) == expected, 'Producer changed previously frozen artifact/cache: ' + name)
    for mode, artifact in zip(('production', 'lazy-production', 'diagnostic'), artifacts):
        verify()
        preparation[mode] = script('prepare-' + mode, 'prepare.php', mode)
        verify()
        frozen[artifact] = snapshot(destination / artifact)
        checkpoints.append({'mode': mode, 'frozen_inventory_sha256': {name: hashlib.sha256(json.dumps(values, sort_keys=True).encode()).hexdigest() for name, values in frozen.items()}})
    return preparation, artifacts, frozen, checkpoints

def run_cached_boot(candidate, entry):
    original = candidate.app
    require(not any(p.is_symlink() for p in original.rglob('*')), 'Copied consumer must have no symlinks')
    before = snapshot(original)
    destination = candidate.output / 'cached-boot-consumer'
    require(not destination.exists() and not destination.is_symlink(), 'Cached boot copy must be fresh')
    shutil.copytree(original, destination, ignore=shutil.ignore_patterns('.elide*', 'elide-integration-extensions'))
    (destination / '.cached-boot-owned').write_text('installed-cached-boot-v1')
    protocol = Path(__file__).parent / 'extensions/cached-boot'
    entry.update(schema_version='cached_boot_providers_v1', protocol_sha256=protocol_inventory(protocol), source_snapshot_sha256=hashlib.sha256(json.dumps(before, sort_keys=True).encode()).hexdigest())
    environment = candidate.environment.copy()
    candidate.app = destination
    candidate.environment = dict(environment, ELIDE_CACHED_BOOT_MODE='native', COMPOSER_DISABLE_NETWORK='1', DB_DATABASE=str(destination / 'database/database.sqlite'))
    prefix = 'extension-cached-boot-'
    def script(label, name, *args):
        return candidate.php_script(prefix + label, protocol / name, str(destination), *args, private_stdout=True)
    def unchanged(frozen):
        for name, expected in frozen.items():
            require(snapshot(destination / name) == expected, 'Cached consumer artifact/cache changed: ' + name)
    try:
        lock = package_identity(destination / 'composer.lock')
        installed = package_identity(destination / 'vendor/composer/installed.json', True)
        vendor_before = snapshot(destination / 'vendor')
        script('install', 'install.php')
        candidate.command(prefix + 'composer-local-package', [*candidate.composer_prefix, 'update', 'elide-fixture/discovery-probe', '--no-scripts', '--no-plugins', '--no-dev', '--no-audit', '--no-interaction', '--prefer-dist'], destination, private_stdout=True)
        for path, old, is_installed in [('composer.lock', lock, False), ('vendor/composer/installed.json', installed, True)]:
            new = package_identity(destination / path, is_installed)
            added = new.get('elide-fixture/discovery-probe')
            require(added is not None and new == dict(old, **{'elide-fixture/discovery-probe': added}), 'Unrelated Composer identity drift')
        candidate.command(prefix + 'authoritative-autoload', [*candidate.composer_prefix, 'dump-autoload', '--classmap-authoritative', '--no-dev', '--no-scripts', '--no-plugins', '--no-interaction'], destination, private_stdout=True)
        vendor_after = snapshot(destination / 'vendor')
        validate_vendor_changes(vendor_before, vendor_after, snapshot(destination / 'packages/discovery-probe'))
        entry['composer_identity_unchanged_except_fixture'] = True
        entry['vendor_bytes_unchanged_except_fixture_and_autoload'] = True
        for command in ('package:discover', 'config:cache', 'route:cache'):
            candidate.command(prefix + command.replace(':', '-'), [candidate.php, 'artisan', command, '--no-ansi', '--no-interaction'], destination, private_stdout=True)
        preparation, artifacts, frozen, checkpoints = prepare_artifacts(destination, script)
        require(len({v['controller_sha256'] for v in preparation.values()}) == 1, 'Lazy/diagnostic target coverage changed')
        original_diagnostic = frozen[artifacts[2]]
        instrument = script('instrument', 'instrument.php')
        unchanged({name: hashes for name, hashes in frozen.items() if name != artifacts[2]})
        derived = snapshot(destination / artifacts[2])
        require(set(original_diagnostic) == set(derived), 'Diagnostic inventory changed')
        require(instrument['original_manifest_sha256'] == original_diagnostic['manifest.json'] and instrument['derived_manifest_sha256'] == derived['manifest.json'], 'Diagnostic manifest proof mismatch')
        require(instrument['original_file_sha256'] == original_diagnostic['ControllerDispatcher.php'] and instrument['derived_file_sha256'] == derived['ControllerDispatcher.php'], 'Diagnostic file proof mismatch')
        require(all(original_diagnostic[k] == derived[k] for k in original_diagnostic if k not in ('ControllerDispatcher.php', 'manifest.json')), 'Unreviewed diagnostic mutation')
        frozen[artifacts[2]] = derived
        unchanged(frozen)
        rows = {}
        for mode in ('native', 'production', 'lazy-production', 'diagnostic'):
            rows[mode] = script('probe-' + mode, 'probe.php', mode)
            require(rows[mode]['php'].startswith(candidate.args.php_version + '.') and rows[mode]['framework'].lstrip('v') == candidate.args.framework_version, 'Actual cached consumer runtime mismatch')
            unchanged(frozen)
        spec = importlib.util.spec_from_file_location('cached_boot_compare', protocol / 'compare.py')
        module = importlib.util.module_from_spec(spec); spec.loader.exec_module(module)
        summary = module.compare_diagnostic(rows['native'], rows['production'], rows['lazy-production'], rows['diagnostic'], instrument)
        behavior_fingerprints = {mode: hashlib.sha256(json.dumps({k: row[k] for k in ('behavior', 'fallback', 'provider_trace')}, sort_keys=True, separators=(',', ':')).encode()).hexdigest() for mode, row in rows.items()}
        require(len(set(behavior_fingerprints.values())) == 1, 'Cached observation behavior fingerprints differ')
        entry.update(summary=summary, preparation=preparation, instrumentation=instrument, behavior_fingerprints=behavior_fingerprints,
                     observed_evidence={mode: {k: row[k] for k in ('mode', 'php', 'framework', 'authoritative', 'config_cached', 'routes_cached', 'declaration_visibility', 'artifact', 'diagnostic_counters', 'dispatcher')} for mode, row in rows.items()},
                     production_pair={'passed': True, 'artifact_sha256': {k: frozen[k] for k in artifacts[:2]}},
                     diagnostic_pair={'passed': True, 'original_artifact_sha256': original_diagnostic, 'derived_artifact_sha256': derived},
                     cache_inventory_sha256=frozen['bootstrap/cache'], artifact_cache_unchanged=True, producer_freeze_checkpoints=checkpoints, caches_frozen_before_producers=True, installed_fixture_inventory_matches_protocol=True)
    finally:
        candidate.app = original
        candidate.environment = environment
        entry['copied_source_unchanged'] = snapshot(original) == before
        require(entry['copied_source_unchanged'], 'Cached gate modified original consumer evidence')
