import copy
import json
import os
from pathlib import Path
import unittest

from adapter import BASE, HERE, PREVIEW, VERSION, load


class PreviewUpgrade(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        source = os.environ.get('ELIDE_REHEARSAL_SOURCE')
        cls.engine = load(Path(source) if source else None)

    def setUp(self):
        data = (HERE / 'php8.5-laravel13.json').read_bytes()
        self.assertEqual(self.engine.sha(data), 'a8333cb579b4ae4ff989df025cb8c112ab5cfb72b178d54fd14c22639f64879e')
        self.report = json.loads(data)

    def test_versioned_install(self):
        self.assertEqual(self.engine.PINS['candidate'], (PREVIEW, 95, VERSION))
        self.engine.verify(self.report)

    def test_same_format_development_package_is_rejected(self):
        development = json.loads((HERE.parent / 'format95/php8.5-laravel13.json').read_bytes())
        development['protocol'] = self.engine.protocol()
        with self.assertRaises(ValueError):
            self.engine.verify(development)
        development['releases']['candidate'].update(commit=PREVIEW, version=VERSION)
        with self.assertRaisesRegex(ValueError, 'Production tree changed'):
            self.engine.verify(development)

    def test_corrupt_observations(self):
        for path, value in [
                (['protocol', 'preview/adapter.py'], 'f' * 64),
                (['releases', 'candidate', 'commit'], BASE),
                (['releases', 'candidate', 'version'], 'dev-main'),
                (['releases', 'candidate', 'dependencies_sha256'], 'f' * 64),
                (['reject', 0, 'reason'], ''),
                (['reject', 1, 'source'], 'compiled'),
                (['switches', 1, 'late', 'marker'], 'published'),
                (['switches', 2, 'owners', 'Root'], 'a' * 64)]:
            with self.subTest(path=path):
                report = copy.deepcopy(self.report)
                target = report
                for key in path[:-1]:
                    target = target[key]
                target[path[-1]] = value
                with self.assertRaises(ValueError):
                    self.engine.verify(report)


if __name__ == '__main__':
    unittest.main()
