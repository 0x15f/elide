import unittest
from unittest.mock import patch

from run import SCENARIOS
from verify import PAIRS, identity, matrix


class ProofControls(unittest.TestCase):
    def setUp(self):
        pair = ('8.5', '13.46.0')
        self.commit = 'a' * 40
        self.record = {
            'schema': 1, 'status': 'pass', 'commit': self.commit,
            'runtime': {'php': pair[0], 'framework': pair[1]}, 'php': '8.5.13',
            'scaffold': PAIRS[pair][0], 'framework_ref': PAIRS[pair][1],
            'production_files': {'bin/elide': 'b' * 64},
            'archive_sha256': 'c' * 64, 'lock_sha256': 'd' * 64,
            'scenarios': dict.fromkeys(SCENARIOS),
        }

    def test_rejects_drift(self):
        with patch('verify.inventory', return_value=self.record['production_files']):
            self.assertEqual(identity(self.record, self.commit), ('8.5', '13.46.0'))
            for key, change in [('schema', 2), ('status', 'running'), ('commit', '0' * 40),
                                ('production_files', {}), ('php', '8.6.0'), ('scaffold', 'v13.11.1'),
                                ('framework_ref', 'e' * 40), ('lock_sha256', ''), ('archive_sha256', ''),
                                ('scenarios', {}), ('scenarios', dict(self.record['scenarios'], extra={}))]:
                with self.subTest(field=key), self.assertRaises(ValueError):
                    identity({**self.record, key: change}, self.commit)

    def test_rejects_incomplete_and_duplicate_pairs(self):
        pairs = list(PAIRS)
        with patch('verify.verify', side_effect=lambda pair, *_: pair):
            matrix(pairs, self.commit)
            for invalid in ([], pairs[:-1], pairs + pairs[:1], pairs[:-1] + pairs[:1]):
                with self.assertRaises(ValueError):
                    matrix(invalid, self.commit)


class PreviewControls(unittest.TestCase):
    def test_only_new_external_prereleases(self):
        from prepare_preview import prepare
        from run import ROOT
        for pin, path, version in [('main', ROOT, '1.0.0-rc.1'),
                                   ('f' * 40, ROOT, '1.0.0'),
                                   ('f' * 40, ROOT, '1.0.0-rc.1'),
                                   ('f' * 40, ROOT / 'preview', '1.0.0-rc.1')]:
            with self.assertRaises(ValueError):
                prepare(pin, path, version)
