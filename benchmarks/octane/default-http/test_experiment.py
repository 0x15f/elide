import json
from pathlib import Path
import subprocess
import tempfile
import unittest

import experiment as exp


class DefaultsTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        self.protocol = self.root / 'protocol'
        exp.prepare(self.protocol)

    def test_original_client_and_estimator(self):
        for name in ('analyze.py', 'client.py', 'run.py', 'fixture/Workload.php', 'start.sh', 'Dockerfile.runtime'):
            self.assertEqual((exp.OCTANE / name).read_bytes(), (self.protocol / name).read_bytes())
        subprocess.run(['php', '-l', self.protocol / 'fixture/ownership.php'], check=True, capture_output=True)

    def test_health_requires_rawdog_on_candidate(self):
        program = r"""
from run_arm import validate
import os
ext = os.getenv('OCTANE_EXTENSION', 'swoole')
health = {'php': '8.5.13', ext: '6.3.1' if ext == 'swoole' else '26.11.1', 'octane': 'v2.27.0',
          'rawdog_installed': True, 'rawdog_function': True, 'rawdog_calls': 3, 'raw_compiled': False,
          'elide_installed': True, 'app_class': r'Elide\Generated\Application', 'pid': 1,
          'opcache': True, 'jit': True, 'jit_buffer_size': 67108848, 'jit_kind': 5, 'workload_sha256': 'a'*64}
validate(health, 'elide')
for key, wrong in [('rawdog_installed', False), ('rawdog_calls', 0), ('raw_compiled', True), ('rawdog_function', False)]:
    try:
        validate({**health, key: wrong}, 'elide')
    except ValueError:
        continue
    raise RuntimeError(key)
"""
        subprocess.run([exp.sys.executable, '-B', '-c', program], cwd=self.protocol, check=True)

    def test_worker_and_method_identity(self):
        root = self.root
        (root / 'health.json').write_text('{"pid":12}')
        (root / 'result.json').write_text('{"generation":"12-123456789abc"}')
        methods = {}
        for name, choices in exp.targets().items():
            owner, path = choices['compiled']
            methods[name] = {'owner': owner, 'location': exp.digest(path.encode()),
                             'sha256': exp.ARTIFACTS[path.removeprefix('.elide/')]}
        worker = {'pid': 12, 'generation': '12-123456789abc', 'methods': methods, 'count': 5256}

        def write(row):
            (root / 'ownership.json').write_text(json.dumps({
                'worker': row, 'verified_sources': dict.fromkeys(methods, 'compiled')}))

        write(worker)
        exp.check_owner(root, 'elide')
        with self.assertRaises(ValueError):
            exp.check_owner(root, 'rawdog')
        for bad in [{'count': 5255}, {'pid': 13}, {'generation': '12-111111111111'}]:
            write({**worker, **bad})
            with self.assertRaises(ValueError):
                exp.check_owner(root, 'elide')
        worker['methods']['dispatch']['sha256'] = '0' * 64
        write(worker)
        with self.assertRaises(ValueError):
            exp.check_owner(root, 'elide')
