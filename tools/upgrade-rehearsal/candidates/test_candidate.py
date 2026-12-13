import copy
import json
import os
from pathlib import Path
import unittest

from candidate import HERE, check_source, load, pin

LOCAL = {
    '23b0c4a2d70e265f641011058d3b15d2e973dcab': '209fe2045d3674b8b282498537d087a2722beef0226b920d43876fb468e8bf41',
    '17e105212a4ebbfcbc61d7b527e051ab79809270': '3925f6ca7937d3f5964bd8d4c81f462b84159f35d0afb8fbc794528f7ea8ca11',
}


class CandidateUpgrade(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.source = Path(os.environ['ELIDE_REHEARSAL_SOURCE']).resolve(strict=True)
        cls.commit = os.environ['PREVIEW_SHA']
        cls.engine = load(cls.commit, cls.source)

    def test_rejects_unknown_source(self):
        for key in ('main', '--help', '../pins', self.commit.upper(), self.commit[:7], '0' * 40):
            with self.subTest(key=key), self.assertRaises(ValueError):
                pin(key)

    def test_exact_source(self):
        record = pin(self.commit)
        self.assertEqual(self.engine.PINS['candidate'], (self.commit, record['format'], record['version']))
        for field, value in [('parent', '0' * 40), ('commit', record['parent']), ('format', 83),
                             ('version', record['version'] + '0')]:
            with self.subTest(field=field), self.assertRaises(ValueError):
                check_source(self.source, {**record, field: value})

    def test_local_observations(self):
        for commit, digest in LOCAL.items():
            with self.subTest(commit=commit):
                raw = (HERE / 'local' / (commit[:7] + '.json')).read_bytes()
                self.assertEqual(self.engine.sha(raw), digest)
                report = json.loads(raw)
                if commit != self.commit:
                    with self.assertRaises(ValueError):
                        self.engine.verify(report)
                    continue
                self.engine.verify(report)
                for path, value in [
                        (['protocol', 'candidates/pins/' + commit + '.json'], 'a' * 64),
                        (['releases', 'candidate', 'commit'], '0' * 40),
                        (['releases', 'candidate', 'version'], 'dev-main'),
                        (['releases', 'candidate', 'format'], 83),
                        (['reject', 1, 'source'], 'compiled'),
                        (['switches', 1, 'late', 'marker'], 'published'),
                        (['switches', 2, 'owners', 'Root'], 'f' * 64)]:
                    with self.subTest(path=path):
                        altered = copy.deepcopy(report)
                        target = altered
                        for key in path[:-1]:
                            target = target[key]
                        target[path[-1]] = value
                        with self.assertRaises(ValueError):
                            self.engine.verify(altered)


if __name__ == '__main__':
    unittest.main()
