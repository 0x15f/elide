"""Offline rehearsal identity controls. No full checkout or network required."""
from pathlib import Path
from tempfile import TemporaryDirectory
import unittest
from unittest.mock import patch

import replay_candidate as candidate


class CandidateReplay(unittest.TestCase):
    def test_review_digest(self):
        with patch.object(candidate, 'AUDIT', '0' * 64):
            with self.assertRaisesRegex(ValueError, 'CI summary changed'):
                candidate.check_audit(candidate.ROOT)

    def test_same_label_cannot_substitute_another_source(self):
        with TemporaryDirectory() as directory:
            source = Path(directory)
            (source / 'composer.json').write_text('{"version":"1.0.0-rc.1"}')
            with self.assertRaisesRegex(ValueError, 'Preview sources changed'):
                candidate.check_audit(source)

    def test_development_reports_cannot_stand_in_for_the_preview(self):
        with self.assertRaisesRegex(ValueError, 'Unexpected scenario manifests'):
            candidate.scenarios(candidate.ROOT, candidate.PREVIEW, 'ci49079339525')


if __name__ == '__main__':
    unittest.main()
