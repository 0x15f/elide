import copy
import json
import unittest

from rehearse import HERE, sha, verify

FILES = {
    '12.77.0': '50facd584ab6eef2123d1730baeddd81d6499732efbbb10cd143434f34492550',
    '13.46.0': '8f22c72f09dd4ea9301e4c25bb129ef6fccab2aa9a5e4b2bd372c61372452efc',
}


class RehearsalTest(unittest.TestCase):
    def setUp(self):
        self.reports = {}
        for version, digest in FILES.items():
            data = (HERE / 'evidence' / ('php8.5-laravel' + version[:2] + '.json')).read_bytes()
            self.assertEqual(sha(data), digest)
            self.reports[version] = json.loads(data)

    def test_replay(self):
        for version, report in self.reports.items():
            self.assertEqual(report['framework'], version)
            self.assertEqual((report['php'], report['platform'], report['arch']), ('8.5.13', 'Darwin', 'arm64'))
            verify(report)

    def test_tampering(self):
        for version, report in self.reports.items():
            for path, mutation in [
                (['releases', 'candidate', 'before'], 'a' * 64),
                (['releases', 'candidate', 'dependencies_sha256'], 'a' * 64),
                (['releases', 'published', 'commit'], 'a' * 40),
                (['releases', 'published', 'format'], 94),
                (['releases', 'published', 'production_sha256'], 'a' * 64),
                (['releases', 'candidate', 'artifacts', 'framework/Container.php'], 'a' * 64),
                (['native', 0, 'values', 3], 'alpha'),
                (['reject', 0, 'reason'], 'Wrong release path'),
                (['reject', 1, 'source'], 'compiled'),
                (['switches', 0, 'handoff'], ['published', 'published']),
                (['switches', 1, 'late', 'marker'], 'published'),
                (['switches', 1, 'owners', 'Facade'], 'a' * 64),
                (['switches', 2, 'late', 'after', 1], 'beta'),
                (['switches'], report['switches'][:2]),
            ]:
                with self.subTest(version=version, path=path):
                    copy_report = copy.deepcopy(report)
                    target = copy_report
                    for key in path[:-1]:
                        target = target[key]
                    target[path[-1]] = mutation
                    with self.assertRaises(ValueError):
                        verify(copy_report)


if __name__ == '__main__':
    unittest.main()
