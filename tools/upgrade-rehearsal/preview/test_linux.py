import json
import os
from pathlib import Path
import unittest

from adapter import HERE, load

DIRECTORY = Path(__file__).resolve().parent / 'ci49078577860'
REPORTS = {
    'php8.5-laravel12.json': ('8.5.13', '12.77.0',
                              '0ca9aa9f9c260a264c53d8d242071e1eff5828bb3c2ced331789cc9a75402f1c'),
    'php8.5-laravel13.json': ('8.5.13', '13.46.0',
                              '86a3b096f9369fd43bd029cb634dadf476f49fed7f2565a666aaabec865591d7'),
    'php8.6-laravel13.json': ('8.6.0', '13.46.0',
                              '7dad458d883484bbc9b63814a8141ec67ac0eb3be5316981de1b3e8789e1aff0'),
}


class HostedRehearsal(unittest.TestCase):
    def test_linux_matrix(self):
        source = os.environ.get('ELIDE_REHEARSAL_SOURCE')
        engine = load(Path(source) if source else None)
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
