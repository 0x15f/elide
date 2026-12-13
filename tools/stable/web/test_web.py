"""Negative checks for the offline web evidence oracle."""
from copy import deepcopy
from pathlib import Path
import runpy
import unittest

web = runpy.run_path(str(Path(__file__).with_name('run.py')))
verify = web['verify']


def example():
    digest = '1' * 64
    fixtures = web['fixture_hashes']()
    preparation = {'format': 93, 'compiler_sha256': digest, 'manifest_sha256': digest, 'owners': {}}
    report = {'schema': 1, 'status': 'pass', 'fixture_sha256': fixtures,
              'arms': {}, 'preparation': preparation}
    for mode in ('native', 'production'):
        owners = {}
        for role, (name, path) in web['owners'](mode).items():
            owners[role] = {'class': name, 'file': path, 'sha256': fixtures.get(path, digest)}
            if mode == 'production':
                preparation['owners'][path] = digest
        report['arms'][mode] = {'mode': mode, 'php': '8.5.13', 'laravel': '13.46.0',
                                'jit': True, 'owners': owners, 'rows': web['oracle']()}
    return report


class WebControls(unittest.TestCase):
    def test_shared_errors_fail_even_when_arms_match(self):
        original = example()
        verify(original)
        for label, field, value in (
            ('tampered-cookie', 'actor', 1),
            ('stale-login-token', 'status', 200),
            ('login-a', 'session', 'same'),
            ('logout-a', 'session', 'same'),
            ('denied-a', 'writes', [0, 1]),
            ('allowed-b', 'trace', ['before', 'change', 'terminate:200']),
            ('still-b', 'actor', None),
            ('replay', 'actor', 1),
            ('allowed-a', 'body', {'actor': True, 'edits': 1}),
        ):
            with self.subTest(label=label), self.assertRaises(ValueError):
                report = deepcopy(original)
                for arm in report['arms'].values():
                    row = next(row for row in arm['rows'] if row['label'] == label)
                    row[field] = value
                verify(report)

    def test_incomplete_or_wrong_runtime(self):
        for change in (
            lambda arm: arm['rows'].pop(),
            lambda arm: arm.update(jit=False),
            lambda arm: arm.update(laravel='12.77.0'),
            lambda arm: arm['owners']['account'].update(file='app/StableWeb/Account.php'),
            lambda arm: arm['owners']['dispatcher'].update(sha256='2' * 64),
            lambda arm: arm['owners'].pop('facade'),
        ):
            with self.subTest(change=change), self.assertRaises(ValueError):
                report = example()
                change(report['arms']['production'])
                verify(report)


if __name__ == '__main__':
    unittest.main()
