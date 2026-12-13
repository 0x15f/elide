import json
from pathlib import Path
import unittest

from adapter import HERE, load

DIRECTORY = Path(__file__).resolve().parent / 'ci49078195313'
REPORTS = {
    'php8.5-laravel12.json': ('8.5.13', '12.77.0',
                              '7c486363559fde4c7bfb73ccba0b1cbb0dc1dc56c10eee9bc583c5b3151300ca'),
    'php8.5-laravel13.json': ('8.5.13', '13.46.0',
                              '2dd56c50a8b573b2bda3d5e6b50c1498887973e58da2a3fab799fcc8d9a9075d'),
    'php8.6-laravel13.json': ('8.6.0', '13.46.0',
                              'ad11899112514dbc6774b562a2a05a427a56b45ee987172dedce762f3003f3bc'),
}


class HostedRehearsal(unittest.TestCase):
    def test_linux_matrix(self):
        engine = load()
        self.assertEqual({p.name for p in DIRECTORY.iterdir()}, set(REPORTS))
        local = json.loads((HERE / 'php8.5-laravel13.json').read_bytes())
        for name, (php, laravel, digest) in REPORTS.items():
            with self.subTest(name=name):
                raw = (DIRECTORY / name).read_bytes()
                self.assertEqual(engine.sha(raw), digest)
                report = json.loads(raw)
                self.assertEqual((report['php'], report['framework']), (php, laravel))
                self.assertEqual((report['platform'], report['arch']), ('Linux', 'x86_64'))
                for key, item in report['releases'].items():
                    self.assertEqual(item['archive_sha256'], local['releases'][key]['archive_sha256'])
                    self.assertEqual(item['shared_packages'], 75)
                engine.verify(report)
