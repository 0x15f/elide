"""Mutate a copy of one completed screen to check the replay gate."""

import json
from pathlib import Path
import shutil
from tempfile import TemporaryDirectory
import unittest
from unittest.mock import patch

import verify


class ReplayTest(unittest.TestCase):
    def setUp(self):
        scratch = TemporaryDirectory()
        self.addCleanup(scratch.cleanup)
        root = Path(scratch.name)
        relative = Path('docs/experiments/results/stock-screen-0c82539')
        self.data = root / relative
        shutil.copytree(verify.ROOT / relative, self.data)
        for source in ('tools/confirmation/originals', 'docs/experiments/results/kernel-b22-vs-alpha4/fixture'):
            shutil.copytree(verify.ROOT / source, root / source)
        self.enterContext(patch.object(verify, 'ROOT', root))
        self.screen = next(s for s in verify.SCREENS if s[0].startswith('0c82539'))

    def test_existing_records_pass(self):
        verify.verify(*self.screen)

    def test_altered_record_fails(self):
        for name, key, value in [
            ('00-candidate/ready.json', 'pure_graph_ready', True),
            ('00-prior/ready.json', 'cached_graph_ready', False),
            ('00-prior/measured.json', 'requests', 20000.0),
            ('00-prior/measured.json', 'elapsed_ms', True),
            ('00-candidate/warm.json', 'p99_us', float('inf')),
            ('00-prior/warm.json', 'response_hash', '0' * 64),
            ('summary.json', 'exploratory', 1),
            ('summary.json', 'throughput_ratio', 1.6),
        ]:
            with self.subTest(name=name, key=key):
                path = self.data / name
                original = path.read_bytes()
                path.write_text(json.dumps({**json.loads(original), key: value}))
                with self.assertRaises(ValueError):
                    verify.verify(*self.screen)
                path.write_bytes(original)

    def test_duplicate_key_fails(self):
        path = self.data / '00-candidate/ready.json'
        path.write_text('{"jit":false,' + path.read_text()[1:])
        with self.assertRaisesRegex(ValueError, 'duplicate JSON key'):
            verify.verify(*self.screen)


if __name__ == '__main__':
    unittest.main()
