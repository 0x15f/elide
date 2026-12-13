import unittest
from copy import deepcopy

from probe import HELPERS, PHASES, check_overlay, verify_rows


def fixture():
    rows = []
    for index, phase in enumerate(PHASES, 1):
        body = {
            'phase': phase, 'helper': 'elide/src/Runtime/rawdog.php', 'helper_sha256': HELPERS['elide'][1],
            'controller': '.elide/source/app/BridgeController.php', 'controller_sha256': 'a' * 64,
            'health': {
                'php': '8.5.13', 'swoole': '6.3.1', 'octane': 'v2.27.0',
                'rawdog_installed': False, 'rawdog_function': True, 'elide_installed': True,
                'app_class': r'Elide\Generated\Application', 'pid': 35,
                'opcache': True, 'jit': True, 'jit_kind': 5, 'jit_buffer_size': 67108848,
                'raw_compiled': True, 'workload_sha256': 'b' * 64, 'rawdog_calls': 0,
            },
        }
        if phase == 'invalid':
            body.update(exception='InvalidArgumentException',
                        message='rawdog() does not accept bindings; use a query builder binding method.')
        else:
            body['row'] = {'literal_value': 1, 'dynamic_value': 2 if phase == 'before' else 3,
                           'named_value': 4, 'callable_value': 5}
        rows.append({'body': body, 'generation': '35-abcdef123456',
                     'status': 422 if phase == 'invalid' else 200, 'count': str(index)})
    return rows


class BridgeTest(unittest.TestCase):
    def test_recovery_and_ownership(self):
        args = ('elide', 'swoole', 'a' * 64, 'b' * 64)
        rows = fixture()
        self.assertEqual(verify_rows(rows, *args), '35-abcdef123456')
        for index, path, value in [
            (0, 'body.helper', 'rawdog/src/functions.php'),
            (1, 'body.helper_sha256', '0' * 64),
            (1, 'body.exception', 'RuntimeException'),
            (1, 'status', 200),
            (2, 'body.health.rawdog_installed', True),
            (2, 'body.health.rawdog_function', False),
            (2, 'body.row.dynamic_value', 2),
            (2, 'body.row.literal_value', True),
            (2, 'body.controller', 'app/BridgeController.php'),
            (2, 'body.controller_sha256', '0' * 64),
            (3, 'generation', '35-ffffffffff00'),
            (8, 'count', '1'),
        ]:
            with self.subTest(path=path):
                sample = deepcopy(rows)
                current = sample[index]
                *keys, key = path.split('.')
                for part in keys:
                    current = current[part]
                current[key] = value
                with self.assertRaises(ValueError):
                    verify_rows(sample, *args)
        with self.assertRaises(ValueError):
            verify_rows(rows[:-1], *args)

    def test_missing_or_extra_lowering(self):
        source = r"""
        $callback = \Rawdog\rawdog(...);
        \Rawdog\rawdog('? AS rejected', [1]);
        [new \Illuminate\Database\Query\Expression('1 AS literal_value'), \Rawdog\rawdog($value),
        \Rawdog\rawdog(value: '4 AS named_value'), $callback('5 AS callable_value')];
        """
        check_overlay(source)
        for broken in (source.replace('new ', ''), source.replace('value: ', ''), source + source):
            with self.assertRaises(ValueError):
                check_overlay(broken)
