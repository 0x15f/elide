"""Negative checks for publication mistakes. Run from the source checkout root."""
import copy
from pathlib import Path
import tempfile
import unittest

from validate import HERE, inventory, read, release_scenarios


class MatrixTest(unittest.TestCase):
    def setUp(self):
        self.data = read(HERE / 'stability.json')
        self.features = self.data['features']
        self.by_name = {r['name']: r for r in self.features}

    def reject(self):
        with self.assertRaises(ValueError):
            inventory(Path.cwd(), self.data)

    def test_positive(self):
        self.assertEqual(33, len(inventory(Path.cwd(), self.data)))

    def test_duplicate(self):
        self.features.append(copy.deepcopy(self.features[0]))
        self.reject()

    def test_missing(self):
        self.features.pop()
        self.reject()

    def test_unknown_name(self):
        self.features[0]['name'] = 'fake'
        self.reject()

    def test_integer_instead_of_bool(self):
        self.features[0]['default'] = 1
        self.reject()

    def test_stable_profile(self):
        self.data['profiles_certified_stable'].append('default')
        self.reject()

    def test_promotion(self):
        self.by_name['methods']['recommendation'] = 'stable-candidate'
        self.reject()

    def test_misassigned_routes_proof(self):
        self.by_name['routes']['proof'] = 'installed-selectors'
        self.reject()

    def test_intrinsic_requires(self):
        self.by_name['controllers.lazy']['configuration_requires'] = []
        self.reject()

    def test_compiler_requires(self):
        self.by_name['graphs']['compiler_requires'] = []
        self.reject()

    def test_missing_behavioral_requirement(self):
        self.by_name['methods']['activation_requires'] = []
        self.reject()

    def test_missing_exclusivity(self):
        self.data['exclusive_groups'] = []
        self.reject()

    def test_missing_test(self):
        self.features[0]['tests'] = ['tests/does-not-exist.php']
        self.reject()

    def test_source_outside_compiler(self):
        self.features[0]['source'] = 'composer.json'
        self.reject()

    def test_untrusted_manifest(self):
        self.data['release_scenarios']['manifests'][0]['sha256'] = 'unverified'
        self.reject()

    def test_duplicate_scenario(self):
        self.data['release_scenarios']['manifests'][1] = self.data['release_scenarios']['manifests'][0]
        self.reject()

    def test_missing_pair(self):
        self.data['release_scenarios']['manifests'].pop()
        self.reject()

    def test_same_evidence_folder(self):
        manifests = self.data['release_scenarios']['manifests']
        manifests[0]['path'] = manifests[1]['path']
        self.reject()

    def test_mixed_run_proof(self):
        first = self.data['release_scenarios']['manifests'][0]
        first['path'] = str(Path(first['path']).parent.parent.parent / 'ci0' / Path(first['path']).parent.name / 'manifest.json')
        self.reject()

    def test_unbounded_manifest_path(self):
        self.data['release_scenarios']['manifests'][0]['path'] = '../manifest.json'
        self.reject()

    def test_historical_bridge_not_current(self):
        self.by_name['rawdog.inline']['proof'] = 'octane-bridge'
        self.reject()

    def test_substituted_default(self):
        self.by_name['container']['proof'] = 'installed-selectors'
        self.reject()

    def test_changed_manifest_digest(self):
        self.data['release_scenarios']['manifests'][0]['sha256'] = '0' * 64
        with self.assertRaisesRegex(ValueError, 'manifest digest'):
            release_scenarios(Path.cwd(), self.data, {}, '')

    def test_wrong_source(self):
        self.data['release_scenarios']['commit'] = '0' * 40
        with self.assertRaisesRegex(ValueError, 'source or pair mismatch'):
            release_scenarios(Path.cwd(), self.data, {}, '')

    def test_wrong_compiler(self):
        with self.assertRaisesRegex(ValueError, 'compiler differs'):
            release_scenarios(Path.cwd(), self.data, {'compiler': {'format': 0, 'version': 'old'}}, '')

    def test_duplicate_json_key(self):
        with tempfile.TemporaryDirectory() as scratch:
            path = Path(scratch) / 'malformed.json'
            path.write_text('{"name":"raw","name":"facades"}')
            with self.assertRaises(ValueError):
                read(path)

    def test_empty_behavior(self):
        self.features[1]['behavior'] = ' '
        self.reject()


if __name__ == '__main__':
    unittest.main()
