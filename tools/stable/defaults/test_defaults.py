"""Offline negative controls for the installed default profile report."""
import copy
import importlib.util
from pathlib import Path
import unittest

HERE = Path(__file__).resolve().parent
spec = importlib.util.spec_from_file_location('default_probe', HERE / 'run.py')
probe = importlib.util.module_from_spec(spec)
spec.loader.exec_module(probe)


def sample():
    owners = {
        mode: {key: {'origin': mode, 'sha256': str(i * 2 + j) * 64}
               for j, key in enumerate(('Container', 'Facade'))}
        for i, mode in enumerate(('native', 'production', 'diagnostic'))
    }
    return {
        'schema': 1, 'status': 'pass', 'compiler': '0.1.0-alpha.4', 'format': 93,
        'php': '8.5.13', 'laravel': '13.46.0', 'passes': ['container', 'facades'], 'intrinsics': [],
        'config_sha256': '2f7fe0e4c8d0511bfc2900d0425f89317d1d2c2c3576b8c8ab7a902b639cce97',
        'production_manifest_sha256': 'a' * 64, 'diagnostic_manifest_sha256': 'b' * 64,
        'runner_sha256': probe.digest(HERE / 'run.py'), 'probe_sha256': probe.digest(HERE / 'probe.php'),
        'required_decisions': copy.deepcopy(probe.REQUIRED),
        'overlay_sha256': {
            mode: {f'framework/{key}.php': row['sha256'] for key, row in owners[mode].items()}
            for mode in ('production', 'diagnostic')
        },
        'observations': {
            mode: {'php': '8.5.13', 'framework': '13.46.0', 'namespace_pops': 3,
                   'values': dict(probe.EXPECTED_VALUES), 'events': list(probe.EXPECTED_EVENTS),
                   'hits': list(probe.EXPECTED_HITS) if mode == 'diagnostic' else [],
                   'owners': copy.deepcopy(owners['native' if mode == 'preloaded' else mode])}
            for mode in probe.MODES
        },
    }


class DefaultEvidence(unittest.TestCase):
    def test_negative_controls(self):
        probe.verify(sample())
        for path, replacement in [
            ('intrinsics', ['framework.stock-helpers']),
            ('required_decisions', probe.REQUIRED[1:]),
            ('runner_sha256', '0' * 64),
            ('production_manifest_sha256', 'b' * 64),
            ('observations.native.php', '8.6.0'),
            ('observations.native.namespace_pops', 0),
            ('observations.production.values.swapped', 'alpha'),
            ('observations.production.events', []),
            ('observations.production.owners.Container.origin', 'native'),
            ('observations.production.hits', ['callbacks.skip']),
            ('observations.preloaded.owners.Facade.sha256', '9' * 64),
            ('observations.diagnostic.hits', probe.EXPECTED_HITS[:-1]),
            ('observations.diagnostic.owners.Container.sha256', 'c' * 64),
        ]:
            with self.subTest(path=path):
                data = sample()
                parent = data
                keys = path.split('.')
                for key in keys[:-1]:
                    parent = parent[key]
                parent[keys[-1]] = replacement
                with self.assertRaises(ValueError):
                    probe.verify(data)

    def test_unknown_generated_sources(self):
        for path in ('framework/Container.php', 'framework/Facade.php'):
            with self.subTest(path=path), self.assertRaises(ValueError):
                probe.instrument(path, '<?php return true;')
