"""Verify the exact retained installation reports and reject key substitutions."""
import json
import os
from pathlib import Path
import unittest

from compare import HERE, core, verify


RECORDS = {
    '12.77.0': '613c38f1a7c18ea840ed03a1934163bd031ae9802a94c37089f32c1792728c23',
    '13.46.0': '37ae2a5dbcb9bfb37959aacb7e5f48ad81913c6bc63240344c17a4d34c38045d',
}


def record(version='13.46.0'):
    return (HERE / ('php8.5-laravel' + version.split('.')[0] + '.json')).read_bytes()


class InstalledAliases(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        if 'ELIDE_ALPHA5_SOURCE' in os.environ:
            core.ROOT = Path(os.environ['ELIDE_ALPHA5_SOURCE']).resolve(strict=True)

    def test_both_frameworks(self):
        for version, digest in RECORDS.items():
            with self.subTest(framework=version):
                data = record(version)
                self.assertEqual(core.sha(data), digest)
                report = json.loads(data)
                self.assertEqual((report['php'], report['framework']), ('8.5.13', version))
                verify(report)

    def test_both_decoys_must_be_reproduced(self):
        for key in ('alias', 'split'):
            report = json.loads(record())
            row = report['arms']['published']
            row['compiled']['observations'][1][key] = row['native']['observations'][1][key]
            with self.assertRaisesRegex(ValueError, 'Wrong service'):
                verify(report)

    def test_silent_fallback_cannot_claim_correction(self):
        report = json.loads(record())
        report['arms']['candidate']['compiled']['owners']['Facade'] = 'native'
        with self.assertRaisesRegex(ValueError, 'Wrong service'):
            verify(report)

    def test_workaround_must_load_native_facade(self):
        report = json.loads(record())
        report['arms']['workaround']['compiled']['owners']['Facade'] = 'generated'
        with self.assertRaisesRegex(ValueError, 'Wrong service'):
            verify(report)

    def test_wrong_package(self):
        report = json.loads(record())
        report['arms']['candidate']['production_sha256'] = report['arms']['published']['production_sha256']
        with self.assertRaisesRegex(ValueError, 'Distribution drift'):
            verify(report)

    def test_unmatched_dependencies(self):
        report = json.loads(record())
        report['arms']['candidate']['dependencies_sha256'] = '0' * 64
        with self.assertRaisesRegex(ValueError, 'Dependency drift'):
            verify(report)
