"""Negative controls for a completed active reload and both worker generations."""

import copy
import os
from pathlib import Path
import sys
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
import lifecycle as lc
from recycle import SETTINGS
from reload import probe


def scenario(arm, extension):
    base = arm == 'rawdog'
    server = {'artisan': 2, 'master': 3, 'manager': 4, 'settings': SETTINGS}
    sources = {'app/' + name: 'a' * 64 for name in probe.FILES}
    files = {name: ('a' if base else 'b') * 64 for name in probe.FILES}
    files.update({'bootstrap/cache/config.php': 'c' * 64, 'composer.lock': 'd' * 64})
    if not base:
        files['manifest'] = 'e' * 64

    def health(pid):
        return {
            'php': '8.5.13', extension: '6.3.1' if extension == 'swoole' else '26.11.1',
            'octane': 'v2.27.0', 'rawdog_installed': base, 'rawdog_function': base, 'elide_installed': not base,
            'app_class': r'Illuminate\Foundation\Application' if base else r'Elide\Generated\Application',
            'opcache': True, 'jit': True, 'jit_kind': 5, 'raw_compiled': not base, 'rawdog_calls': 3 if base else 0,
            'pid': pid, 'jit_buffer_size': 67108848, 'workload_sha256': files['Workload.php'],
        }

    def responses(owner):
        rows = [{'status': 409 if phase == 'fail' else 200, 'generation': owner, 'count': str(n),
                 'location': 'source' if base else 'overlay', 'body_sha256': lc.digest(lc.expected(n, phase))}
                for n, phase in enumerate(('swap', 'fail', 'recover'), 1)]
        rows.extend({'status': 200, 'generation': owner, 'count': str(n),
                     'body_sha256': probe.switch_digest(arm, n == 5)} for n in (4, 5))
        return rows

    old = '5-aaaaaaaaaaaa'
    data = [
        {'server': server, 'health': health(5), 'files': files}, responses(old)[:4], old,
        {'exit': 0, 'pending': old, 'server': server}, old, responses(old)[4],
        {'pid': 5, 'server': server}, health(9), responses('9-bbbbbbbbbbbb'),
        {'server': server, 'health': health(9), 'files': files},
        {'exit': 0, 'listener_closed': True, 'worker_gone': True},
    ]
    return ([{'step': step, 'data': copy.deepcopy(value)} for step, value in zip(probe.STEPS, data, strict=True)],
            arm, sources, files['composer.lock'])


class ReloadTests(unittest.TestCase):
    def test_positive_matrix(self):
        for extension in ('swoole', 'openswoole'):
            with patch.dict(os.environ, OCTANE_EXTENSION=extension):
                for arm in lc.ARMS:
                    old, new = probe.verify_arm(*scenario(arm, extension))
                    self.assertNotEqual(old, new)

    @patch.dict(os.environ, OCTANE_EXTENSION='swoole')
    def test_rejected_observations(self):
        for arm in lc.ARMS:
            for index, fields, change in [
                (0, ('server', 'settings', 'max_request'), 6),
                (0, ('health', 'jit'), False),
                (1, (1, 'status'), 200),
                (1, (2, 'location'), 'unknown'),
                (1, (3, 'body_sha256'), '0' * 64),
                (2, (), '9-bbbbbbbbbbbb'),
                (3, ('exit',), 1),
                (3, ('pending',), None),
                (3, ('server', 'master'), 77),
                (4, (), '9-bbbbbbbbbbbb'),
                (5, ('generation',), '9-bbbbbbbbbbbb'),
                (5, ('body_sha256',), probe.switch_digest(arm, False)),
                (6, ('pid',), 9),
                (7, ('pid',), 5),
                (8, (0, 'count'), '6'),
                (8, (4, 'body_sha256'), 'f' * 64),
                (9, ('server', 'manager'), 92),
                (9, ('files', 'LateMarker.php'), 'e' * 64),
                (10, ('worker_gone',), False),
            ]:
                rows, *rest = scenario(arm, 'swoole')
                target = rows[index]
                path = ('data', *fields)
                for field in path[:-1]:
                    target = target[field]
                target[path[-1]] = change
                with self.subTest(arm=arm, index=index, fields=fields), self.assertRaises(ValueError):
                    probe.verify_arm(rows, *rest)
            rows, *rest = scenario(arm, 'swoole')
            with self.assertRaises(ValueError):
                probe.verify_arm(rows[:3] + rows[4:], *rest)
            rows[3], rows[4] = rows[4], rows[3]
            with self.assertRaises(ValueError):
                probe.verify_arm(rows, *rest)
