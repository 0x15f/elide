"""Cached boot evidence rejection oracles; no PHP/Composer/app execution."""
import copy
import importlib.util
from pathlib import Path
import unittest

spec = importlib.util.spec_from_file_location('cached_boot_comparison', Path(__file__).parent / 'extensions/cached-boot/compare.py')
comparison = importlib.util.module_from_spec(spec)
spec.loader.exec_module(comparison)


def reports():
    result = []
    for mode in ('native', 'production', 'lazy-production', 'diagnostic'):
        visible = mode == 'production'
        row = {'mode': mode, 'authoritative': True, 'config_cached': True, 'routes_cached': True,
               'behavior': [{'synthetic': 'response'}], 'fallback': {'synthetic': 'fallback'},
               'provider_trace': ['eager.register', 'eager.boot', 'deferred.register', 'deferred.boot'],
               'dispatcher': 'Illuminate\\Routing\\ControllerDispatcher' if mode == 'native' else 'Elide\\Generated\\ControllerDispatcher',
               'declaration_visibility': {stage: {'definitions': visible, 'dispatcher': visible} for stage in ('after_bootstrap', 'after_kernel_boot')},
               'diagnostic_counters': {'controller:show': 2, 'controller:fallback': 1} if mode == 'diagnostic' else {},
               'artifact': None if mode == 'native' else {'normal_verified': True, 'controller_sha256': 'a' * 64, 'intrinsics': [] if mode == 'production' else ['controllers.lazy']}}
        row['declaration_visibility']['after_dispatcher_resolution'] = {'definitions': mode != 'native', 'dispatcher': mode != 'native'}
        result.append(row)
    instrument = {'selectors': {'controller:show': 1, 'controller:fallback': 1}, 'counter_removed_ast_exact': True, 'normal_verification': True}
    return result, instrument


class EvidenceBoundaries(unittest.TestCase):
    def test_complete_proof_passes(self):
        rows, instrument = reports()
        self.assertTrue(comparison.compare_diagnostic(*rows, instrument)['generated_branch_invocation_counter_claim'])

    def test_each_missing_invocation_rejected(self):
        for selector in ('controller:show', 'controller:fallback'):
            rows, instrument = reports(); rows[-1]['diagnostic_counters'][selector] = 0
            with self.assertRaises(ValueError): comparison.compare_diagnostic(*rows, instrument)

    def test_production_counter_contamination_rejected(self):
        rows, instrument = reports(); rows[1]['diagnostic_counters'] = {'controller:show': 1}
        with self.assertRaises(ValueError): comparison.compare_diagnostic(*rows, instrument)

    def test_lazy_target_reduction_rejected(self):
        rows, instrument = reports(); rows[2]['artifact']['controller_sha256'] = 'b' * 64
        with self.assertRaises(ValueError): comparison.compare_diagnostic(*rows, instrument)

    def test_deferred_activation_order_change_rejected(self):
        rows, instrument = reports(); rows[2]['provider_trace'].reverse()
        with self.assertRaises(ValueError): comparison.compare_diagnostic(*rows, instrument)

    def test_early_lazy_declaration_rejected(self):
        rows, instrument = reports(); rows[2]['declaration_visibility']['after_kernel_boot']['dispatcher'] = True
        with self.assertRaises(ValueError): comparison.compare_diagnostic(*rows, instrument)


class ProducerIntegrityBoundaries(unittest.TestCase):
    def test_diagnostic_prepare_cannot_mutate_production(self):
        import tempfile
        from cached_boot_runner import prepare_artifacts
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp); (root / 'bootstrap/cache').mkdir(parents=True)
            (root / 'bootstrap/cache/config.php').write_text('frozen-config')
            def prepare(label, file, mode):
                output = {'production': '.elide-cached-boot', 'lazy-production': '.elide-cached-boot-lazy', 'diagnostic': '.elide-cached-boot-diagnostic'}[mode]
                (root / output).mkdir(); (root / output / 'ControllerDispatcher.php').write_text('producer')
                if mode == 'diagnostic': (root / '.elide-cached-boot/ControllerDispatcher.php').write_text('corruption')
                return {'controller_sha256': 'same'}
            with self.assertRaisesRegex(ValueError, 'previously frozen'):
                prepare_artifacts(root, prepare)

    def test_first_prepare_cannot_rewrite_deployment_cache(self):
        import tempfile
        from cached_boot_runner import prepare_artifacts
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp); (root / 'bootstrap/cache').mkdir(parents=True)
            (root / 'bootstrap/cache/config.php').write_text('frozen')
            def prepare(*args):
                (root / 'bootstrap/cache/config.php').write_text('mutation')
                return {}
            with self.assertRaisesRegex(ValueError, 'previously frozen'):
                prepare_artifacts(root, prepare)

    def test_composer_classloader_bytes_cannot_change(self):
        from cached_boot_runner import validate_vendor_changes
        before = {'composer/ClassLoader.php': 'original', 'composer/autoload_real.php': 'old'}
        after = {'composer/ClassLoader.php': 'mutated', 'composer/autoload_real.php': 'new'}
        with self.assertRaisesRegex(ValueError, 'implementation'):
            validate_vendor_changes(before, after, {})

    def test_fixture_package_must_match_protocol(self):
        from cached_boot_runner import validate_vendor_changes
        after = {'elide-fixture/discovery-probe/src/EagerProvider.php': 'substituted'}
        with self.assertRaisesRegex(ValueError, 'protocol inventory'):
            validate_vendor_changes({}, after, {'src/EagerProvider.php': 'expected'})


class ProtocolInventoryBoundaries(unittest.TestCase):
    def test_bytecode_is_not_reviewed_protocol(self):
        import tempfile
        from cached_boot_runner import protocol_inventory
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp); (root / '__pycache__').mkdir()
            (root / 'compare.py').write_text('synthetic source')
            (root / '__pycache__/compare.pyc').write_bytes(b'generated-bytecode')
            self.assertEqual(set(protocol_inventory(root)), {'compare.py'})
