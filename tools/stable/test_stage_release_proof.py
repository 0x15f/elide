"""Fail closed on mixed release evidence and preserve the development pointers on failure."""
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest.mock import patch

import stage_release_proof as proof


class ReleaseProof(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name).resolve()
        self.commit = 'a' * 40
        self.record = {
            'commit': self.commit,
            'pointer': {'status': 'current', 'proofs': {'tests': {'source_commit': self.commit}}},
            'release_scenarios': {'commit': self.commit, 'manifests': []},
        }
        self.files = {}
        for name in ('.release/release.json', 'CHANGELOG.md', 'src/Compiler/Compiler.php',
                     'compatibility/current-proof.json', 'compatibility/map.json',
                     'compatibility/options/stability.json'):
            p = self.root / name
            p.parent.mkdir(parents=True, exist_ok=True)
            self.files[p] = b'{"current_proof":{}}\n'
            p.write_bytes(self.files[p])
        git = patch.object(proof.subprocess, 'check_output', return_value=b'{"current_proof":{}}\n')
        git.start()
        self.addCleanup(git.stop)

    def test_changed_release_record(self):
        (self.root / '.release/release.json').write_text('{}')
        with self.assertRaisesRegex(ValueError, 'Prepared file differs'):
            proof.stage(self.root, self.record)

    def test_unconsumed_changeset(self):
        (self.root / '.changeset').mkdir()
        (self.root / '.changeset/new.json').write_text('{}')
        with self.assertRaisesRegex(ValueError, 'Unconsumed'):
            proof.stage(self.root, self.record)

    def test_mixed_sources(self):
        self.record['pointer']['proofs']['installed'] = {'source_commit': 'b' * 40}
        with self.assertRaisesRegex(ValueError, 'Mixed'):
            proof.stage(self.root, self.record)

    def test_wrong_installed_source(self):
        self.record['release_scenarios']['commit'] = 'b' * 40
        with self.assertRaisesRegex(ValueError, 'Wrong scenario'):
            proof.stage(self.root, self.record)

    @patch.object(proof.runpy, 'run_path', return_value={'scenario_index': lambda *_: {}})
    @patch.object(proof, 'matrix')
    @patch.object(proof.subprocess, 'run', side_effect=subprocess.CalledProcessError(1, 'validator'))
    def test_failed_validator_restores_original_bytes(self, run, matrix, checks):
        with self.assertRaises(subprocess.CalledProcessError):
            proof.stage(self.root, self.record)
        for path, content in self.files.items():
            self.assertEqual(path.read_bytes(), content)
        run.assert_called_once()
        matrix.assert_called_once_with([], self.commit, published=True)
