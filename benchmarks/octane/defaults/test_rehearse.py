import hashlib
import json
import importlib.util
import os
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch

import rehearse


class Defaults(unittest.TestCase):
    def test_profile_mutations(self):
        profile = {**rehearse.EXPECTED, 'config': rehearse.CONFIG, 'decisions': rehearse.DECISIONS,
                   'production': rehearse.PRODUCTION, 'artifacts': rehearse.ARTIFACTS, 'manifest': '1' * 64}
        rehearse.validate(profile)
        changes = {
            'passes': ['container'], 'intrinsics': ['framework.stock-helpers'],
            'format': 94, 'compiler': '0.1.0-alpha.4', 'config': 'a' * 64,
            'decisions': rehearse.DECISIONS[:-1], 'production': 'b' * 64,
            'artifacts': {**rehearse.ARTIFACTS, 'framework/Facade.php': 'c' * 64},
        }
        for key, value in changes.items():
            with self.subTest(key=key), self.assertRaises(ValueError):
                rehearse.validate({**profile, key: value})

    def test_original_alias_failure(self):
        self.replay_control('control95', 'alias', '8aa13a6b41500cc2a1cc985813e38333317abd4b2345bb6755152c089a4c6b3e')

    def test_split_alias_failure(self):
        self.replay_control('control96', 'split', '5edcb5e63c980991908ffeae55da1ca2f9ede5f036a1ec3b57e81d34c9426b37')

    def replay_control(self, folder, key, checksum):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp) / 'protocol'
            rehearse.prepare(root, split=key == 'split')
            for name in ('fixture/Lifecycle.php', 'fixture/Workload.php'):
                self.assertEqual(rehearse.digest(root / name), rehearse.digest(rehearse.OCTANE / name))
            spec = importlib.util.spec_from_file_location('defaults_lifecycle', root / 'lifecycle.py')
            lifecycle = importlib.util.module_from_spec(spec)
            with patch.object(sys, 'path', [str(root), *sys.path]):
                spec.loader.exec_module(lifecycle)
            control = rehearse.HERE / folder
            records = {str(f.relative_to(control)): rehearse.digest(f)
                       for f in control.rglob('*') if f.is_file()}
            digest = hashlib.sha256(json.dumps(records, sort_keys=True, separators=(',', ':')).encode())
            self.assertEqual(digest.hexdigest(), checksum)
            sources = rehearse.read(control / 'apps/source-manifest.json')
            for arm in lifecycle.ARMS:
                paths = ['app/AliasMiddleware.php']
                if key == 'split':
                    paths.extend(('app/SplitMiddleware.php', 'bootstrap/SplitAccessor.php'))
                for path in paths:
                    self.assertEqual(sources[arm][path], rehearse.digest(root / 'fixture' / Path(path).name))
            baseline = control / 'results/0-rawdog'
            generation = rehearse.read(baseline / '01.json')['generation']
            for n, phase in enumerate(lifecycle.PHASES, 1):
                lifecycle.check_row(rehearse.read(baseline / f'{n:02}.json'), 'rawdog', generation, n, phase)
            failure = rehearse.read(control / 'results/1-elide/01.json')
            self.assertEqual(failure[key], 'other-q0001,other-q0001')
            with self.assertRaisesRegex(ValueError, 'elide #1 clean mismatch'):
                lifecycle.check_row(failure, 'elide', failure['generation'], 1, 'clean')
            row = {**failure, key: f'{key}-q0001,{key}-q0001'}
            lifecycle.check_row(row, 'elide', row['generation'], 1, 'clean')
            for alias in (None, 'other-q0001,other-q0001', f'{key}-q0001,other-q0001', f'{key}-q0002,{key}-q0002'):
                with self.subTest(alias=alias), self.assertRaises(ValueError):
                    lifecycle.check_row({**row, key: alias}, 'elide', row['generation'], 1, 'clean')

    def test_health(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp) / 'protocol'
            rehearse.prepare(root)
            setup = (root / 'setup.sh').read_text()
            self.assertIn('vendor/bin/elide init', setup)
            self.assertIn('vendor/bin/elide compile --json', setup)
            self.assertNotIn('--boot', setup)
            spec = importlib.util.spec_from_file_location('defaults_arm', root / 'run_arm.py')
            arm = importlib.util.module_from_spec(spec)
            spec.loader.exec_module(arm)
            health = {
                'php': '8.5.13', 'swoole': '6.3.1', 'octane': 'v2.27.0', 'rawdog_installed': True,
                'rawdog_function': True, 'elide_installed': True, 'app_class': r'Elide\Generated\Application',
                'pid': 11, 'opcache': True, 'jit': True, 'jit_kind': 5, 'jit_buffer_size': 67108848,
                'raw_compiled': False, 'workload_sha256': '1' * 64, 'rawdog_calls': 3,
            }
            with patch.dict(os.environ, OCTANE_EXTENSION='swoole'):
                arm.validate(health, 'elide')
                for key in ('rawdog_installed', 'rawdog_function', 'raw_compiled', 'rawdog_calls'):
                    broken = health.copy()
                    broken[key] = 0 if key == 'rawdog_calls' else not health[key]
                    with self.subTest(key=key), self.assertRaises(ValueError):
                        arm.validate(broken, 'elide')
