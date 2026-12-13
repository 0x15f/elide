import copy
import json
import unittest

from adapter import HERE, load


class Format95(unittest.TestCase):
    def setUp(self):
        self.engine = load()
        data = (HERE / 'php8.5-laravel13.json').read_bytes()
        self.assertEqual(self.engine.sha(data), '6874040a115fbea9b85472131bd9c5cdb6fa86bec219083b1e1ab261b865cbcd')
        self.report = json.loads(data)

    def test_current(self):
        self.engine.verify(self.report)
        self.assertEqual(self.report['releases']['candidate']['format'], 95)

    def test_historical_is_not_current(self):
        old = json.loads((HERE.parent / 'evidence/php8.5-laravel13.json').read_bytes())
        with self.assertRaises(ValueError):
            self.engine.verify(old)
        old['protocol'] = self.engine.protocol()
        with self.assertRaises(ValueError):
            self.engine.verify(old)

    def test_rejects_changes(self):
        for path, value in [
                (['protocol', 'format95/adapter.py'], '0' * 64),
                (['releases', 'candidate', 'production_sha256'], 'a' * 64),
                (['releases', 'candidate', 'format'], 94),
                (['releases', 'candidate', 'after'], '0' * 64),
                (['reject', 0, 'rejected'], 'published'),
                (['reject', 1, 'source'], 'compiled'),
                (['switches', 1, 'late', 'marker'], 'published'),
                (['switches', 2, 'owners', 'Facade'], 'a' * 64)]:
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
