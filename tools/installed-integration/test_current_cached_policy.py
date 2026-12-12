"""Current cached-boot claims require actual retained mode evidence."""
import copy
import json
from pathlib import Path
import tempfile
import unittest

from validate_current_proof import cached_boot_gate, installed_features

ROOT = Path(__file__).resolve().parents[2]


class CachedCurrentPolicy(unittest.TestCase):
    def setUp(self):
        matrix = json.loads((ROOT / 'compatibility/installed-current-d891a12.json').read_text())
        self.declared = matrix['pairs'][0]['extensions']['cached-boot']
        self.report = json.loads((ROOT / matrix['pairs'][0]['report']).read_text())

    def test_retained_complete_real_modes_are_accepted(self):
        cached_boot_gate(self.report, self.declared)

    def test_reviewed_protocol_is_bound_to_recorded_git_bytes(self):
        from validate_cached_boot import validate_protocol
        commit = 'd891a128fe60ed6d3f32eef7d875c8ca9b6514a6'
        entry = self.report['extensions']['cached-boot']
        validate_protocol(ROOT, commit, entry)
        entry['protocol_sha256']['compare.py'] = '0' * 64
        with self.assertRaises(ValueError):
            validate_protocol(ROOT, commit, entry)

    def test_missing_snapshot_or_deployment_cache_is_rejected(self):
        for field in ('source_snapshot_sha256', 'cache_inventory_sha256'):
            report = copy.deepcopy(self.report)
            report['extensions']['cached-boot'][field] = '' if field == 'source_snapshot_sha256' else {}
            with self.subTest(field=field), self.assertRaises(ValueError):
                cached_boot_gate(report, self.declared)

    def test_wrong_actual_runtime_is_rejected(self):
        for field, value in [('php', '8.6.0'), ('framework', '13.46.0')]:
            report = copy.deepcopy(self.report)
            report['extensions']['cached-boot']['observed_evidence']['native'][field] = value
            with self.subTest(field=field), self.assertRaises(ValueError):
                cached_boot_gate(report, self.declared)

    def test_missing_extension_cannot_reuse_baseline_success(self):
        del self.report['extensions']['cached-boot']
        with self.assertRaises(ValueError):
            cached_boot_gate(self.report, self.declared)

    def test_fallback_only_cannot_claim_specialized_execution(self):
        self.report['extensions']['cached-boot']['observed_evidence']['diagnostic']['diagnostic_counters']['controller:show'] = 0
        with self.assertRaises(ValueError):
            cached_boot_gate(self.report, self.declared)

    def test_exercised_map_claim_cannot_drop_current_cached_requirement(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            (root / 'compatibility').mkdir()
            (root / 'compatibility/map.json').write_text(json.dumps({'features': [{'id': 'cached-boot-providers', 'coverage': ['exercised_compiled']}]}))
            with self.assertRaises(ValueError):
                installed_features(root, {'required_installed_features': ['controllers.lazy']})
            self.assertEqual(installed_features(root, {'required_installed_features': ['controllers.lazy', 'cached-boot']}), ['controllers.lazy', 'cached-boot'])
