import json
import os
from pathlib import Path
import unittest

from candidate import HERE, load

MATRICES = {
    'ci49079626778': ('17e105212a4ebbfcbc61d7b527e051ab79809270', {
        'php8.5-laravel12.json': ('8.5.13', '12.77.0', '5203137fe42f4882a3ea58e0e2d23faa2cee2d8d29b939bf595057f55ce9ce1d'),
        'php8.5-laravel13.json': ('8.5.13', '13.46.0', '432e4835c064ffb5e8edd99a2a4c479b0e886056cee648ce425c10626a2e5906'),
        'php8.6-laravel13.json': ('8.6.0', '13.46.0', '7b7bdd8d3b749ce8082b8932d46054bb82e4a083aa0e8a217be54a416dc0372a'),
    }),
}


class HostedRehearsal(unittest.TestCase):
    def test_linux_matrix(self):
        selected = os.environ['PREVIEW_SHA']
        engine = load(selected, Path(os.environ['ELIDE_REHEARSAL_SOURCE']).resolve(strict=True))
        self.assertEqual({p.name for p in HERE.glob('ci*') if p.is_dir()}, set(MATRICES))
        for run, (commit, reports) in MATRICES.items():
            directory = HERE / run
            self.assertEqual({p.name for p in directory.iterdir()}, set(reports))
            local = json.loads((HERE / 'local' / (commit[:7] + '.json')).read_bytes())
            for name, (php, framework, digest) in reports.items():
                with self.subTest(run=run, name=name):
                    raw = (directory / name).read_bytes()
                    self.assertEqual(engine.sha(raw), digest)
                    report = json.loads(raw)
                    self.assertEqual(report['releases']['candidate']['commit'], commit)
                    self.assertEqual((report['php'], report['framework']), (php, framework))
                    self.assertEqual((report['platform'], report['arch']), ('Linux', 'x86_64'))
                    for key, item in report['releases'].items():
                        self.assertEqual(item['archive_sha256'], local['releases'][key]['archive_sha256'])
                        self.assertEqual(item['shared_packages'], 75)
                    if selected == commit:
                        engine.verify(report)
                    else:
                        with self.assertRaises(ValueError):
                            engine.verify(report)
