"""Strict optional cached_boot_providers_v1 retained evidence validator."""
import re

from validate_results import require, strict_counters


def validate_protocol(root, commit, entry):
    from evidence_source import cached_protocol_inventory
    require(entry.get('protocol_sha256') == cached_protocol_inventory(root, commit), 'Cached reviewed protocol differs from recorded source commit')


def validate_cached_boot(entry, declared):
    require(entry.get('schema_version') == 'cached_boot_providers_v1', 'Unknown cached boot schema')
    require(isinstance(entry.get('source_snapshot_sha256'), str) and re.fullmatch(r'[a-f0-9]{64}', entry['source_snapshot_sha256']) is not None, 'Cached source snapshot digest is absent or invalid')
    caches = entry.get('cache_inventory_sha256', {})
    require(isinstance(caches, dict) and set(caches) == {'.gitignore', 'packages.php', 'routes-v7.php', 'config.php', 'services.php'}
            and all(isinstance(value, str) and re.fullmatch(r'[a-f0-9]{64}', value) is not None for value in caches.values()), 'Cached deployment inventory is incomplete or invalid')
    for key in ('copied_source_unchanged', 'composer_identity_unchanged_except_fixture',
                'vendor_bytes_unchanged_except_fixture_and_autoload', 'artifact_cache_unchanged'):
        require(entry.get(key) is True and declared.get(key) is True, 'Cached consumer integrity missing: ' + key)
    summary = entry.get('summary', {})
    require(summary == declared.get('summary'), 'Cached boot summary changed')
    for key in ('passed', 'behavior_parity', 'cached_real_bootstrap', 'authoritative_loader',
                'discovered_deferred_provider_fixture', 'controllers_lazy_declaration_activation',
                'generated_branch_invocation_counter_claim', 'counter_removal_ast_exact'):
        require(summary.get(key) is True, 'Cached boot assertion missing: ' + key)
    require(strict_counters(summary.get('actual_selector_counts')) == {'controller:show': 2, 'controller:fallback': 1}, 'Cached boot branch count mismatch')
    instrument = entry.get('instrumentation', {})
    require(strict_counters(instrument.get('selectors')) == {'controller:show': 1, 'controller:fallback': 1}, 'Cached boot selector injection mismatch')
    require(instrument.get('counter_removed_ast_exact') is True and instrument.get('normal_verification') is True, 'Cached diagnostic proof absent')
    prep = entry.get('preparation', {})
    require(set(prep) == {'production', 'lazy-production', 'diagnostic'} and len({p['controller_sha256'] for p in prep.values()}) == 1, 'Cached lazy target coverage changed')
    require(entry['production_pair']['passed'] is True and entry['diagnostic_pair']['passed'] is True and entry.get('cache_inventory_sha256'), 'Cached independent parity/inventory missing')

    observed = entry.get('observed_evidence', {})
    require(set(observed) == {'native', 'production', 'lazy-production', 'diagnostic'}, 'Cached independent observations absent')
    for mode, row in observed.items():
        require(row['mode'] == mode and all(row.get(k) is True for k in ('authoritative', 'config_cached', 'routes_cached')), 'Cached actual mode/state mismatch')
        expected = {'controller:show': 2, 'controller:fallback': 1} if mode == 'diagnostic' else {}
        require(strict_counters(row.get('diagnostic_counters')) == expected, 'Cached observed positive/fallback counts mismatch')
    original, derived = entry['diagnostic_pair']['original_artifact_sha256'], entry['diagnostic_pair']['derived_artifact_sha256']
    require(set(original) == set(derived) and instrument['original_manifest_sha256'] == original['manifest.json'] and instrument['derived_manifest_sha256'] == derived['manifest.json'], 'Cached diagnostic manifest provenance mismatch')
    require(instrument['original_file_sha256'] == original['ControllerDispatcher.php'] and instrument['derived_file_sha256'] == derived['ControllerDispatcher.php'], 'Cached diagnostic byte provenance mismatch')
    require(all(original[k] == derived[k] for k in original if k not in ('ControllerDispatcher.php', 'manifest.json')), 'Unreviewed cached diagnostic artifact mutation')

    fingerprints = entry.get('behavior_fingerprints', {})
    require(set(fingerprints) == set(observed) and len(set(fingerprints.values())) == 1 and all(isinstance(v, str) and re.fullmatch(r'[a-f0-9]{64}', v) is not None for v in fingerprints.values()), 'Cached actual behavior fingerprints differ')
    for mode, row in observed.items():
        for stage in ('after_bootstrap', 'after_kernel_boot', 'after_dispatcher_resolution'):
            visible = mode != 'native' if stage == 'after_dispatcher_resolution' else mode == 'production'
            require(row['declaration_visibility'][stage] == {'definitions': visible, 'dispatcher': visible}, 'Cached actual declaration visibility changed')
        expected_dispatcher = 'Illuminate\\Routing\\ControllerDispatcher' if mode == 'native' else 'Elide\\Generated\\ControllerDispatcher'
        require(row.get('dispatcher') == expected_dispatcher, 'Cached actual dispatcher changed')
        if mode != 'native':
            artifact = row.get('artifact', {})
            require(artifact.get('normal_verified') is True, 'Cached normal verification missing')
            intrinsics = set(artifact.get('intrinsics', []))
            eager_intrinsics = set(observed['production']['artifact']['intrinsics'])
            require(intrinsics == (eager_intrinsics if mode == 'production' else eager_intrinsics | {'controllers.lazy'}), 'Cached actual intrinsic mismatch')
            expected_hash = derived['ControllerDispatcher.php'] if mode == 'diagnostic' else prep[mode]['controller_sha256']
            require(artifact.get('controller_sha256') == expected_hash, 'Cached actual controller hash changed')

    for key in ('caches_frozen_before_producers', 'installed_fixture_inventory_matches_protocol'):
        require(entry.get(key) is True, 'Cached producer integrity proof absent: ' + key)
    checkpoints = entry.get('producer_freeze_checkpoints', [])
    require([row.get('mode') for row in checkpoints] == ['production', 'lazy-production', 'diagnostic'], 'Producer freeze sequence absent')
    import hashlib
    import json
    frozen = {'bootstrap/cache': entry['cache_inventory_sha256']}
    expected_artifacts = entry['production_pair']['artifact_sha256']
    for checkpoint, artifact in zip(checkpoints, ('.elide-cached-boot', '.elide-cached-boot-lazy', '.elide-cached-boot-diagnostic')):
        frozen[artifact] = original if artifact.endswith('diagnostic') else expected_artifacts[artifact]
        expected_hashes = {name: hashlib.sha256(json.dumps(inventory, sort_keys=True).encode()).hexdigest() for name, inventory in frozen.items()}
        require(checkpoint.get('frozen_inventory_sha256') == expected_hashes, 'Producer freeze checkpoint differs from preserved inventories')
