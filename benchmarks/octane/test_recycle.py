"""Controls for automatic HTTP worker replacement and replay."""

import json
import os
from pathlib import Path
import tempfile
import unittest
from unittest.mock import Mock, call, patch

import lifecycle as lc
import recycle as rc


class RecycleTests(unittest.TestCase):
    def setUp(self):
        self.root = Path(self.enterContext(tempfile.TemporaryDirectory()))
        self.enterContext(patch.dict(os.environ, OCTANE_EXTENSION='swoole'))
        self.server = Mock(pid=10)
        self.server.poll.return_value = None
        self.state = self.root / 'state'
        self.settings = {'max_request': '8', 'task_max_request': '8', 'worker_num': '1',
                         'task_worker_num': '1', 'enable_coroutine': False}
        self.record = {'masterProcessId': 11, 'managerProcessId': 12,
                       'state': {'defaultServerOptions': self.settings, 'taskSecret': 'private',
                                 'octaneConfig': {'swoole': {'clear_opcache': False}}}}
        lc.write(self.state, self.record)
        self.enterContext(patch('os.getsid', return_value=10))

    def test_server_identity_and_redaction(self):
        snapshot = rc.server_snapshot(self.server, self.state)
        self.assertEqual(set(snapshot), {'artisan', 'master', 'manager', 'settings'})
        self.assertNotIn('private', json.dumps(snapshot))
        with patch('os.getsid', side_effect=[10, 10, 11]), self.assertRaises(ValueError):
            rc.server_snapshot(self.server, self.state)
        for key, value in [('max_request', '9'), ('worker_num', True), ('task_worker_num', '0'),
                           ('enable_coroutine', 0), ('task_max_request', '08')]:
            with self.subTest(key=key), patch.dict(self.settings, {key: value}), self.assertRaises(ValueError):
                self.state.write_text(json.dumps(self.record))
                rc.server_snapshot(self.server, self.state)
        self.record['state']['octaneConfig']['swoole']['mode'] = 1
        self.state.write_text(json.dumps(self.record))
        with self.assertRaises(ValueError):
            rc.server_snapshot(self.server, self.state)

    def test_retirement_is_bounded(self):
        with patch.object(Path, 'exists', return_value=True), patch('time.monotonic', side_effect=[0, 16]):
            with self.assertRaisesRegex(ValueError, 'did not retire'):
                rc.wait_retired(self.server, 41)

    def fixtures(self, extension='swoole'):
        lc.write(self.root / 'compiled.json', {'Workload.php': 'f' * 64, 'Lifecycle.php': 'a' * 64})
        for index, arm in enumerate(('rawdog', 'elide')):
            folder = self.root / arm
            folder.mkdir()
            base = arm == 'rawdog'

            def health(server, name, path, startup=False):
                body = {
                    'php': '8.5.13', extension: '6.3.1' if extension == 'swoole' else '26.11.1',
                    'octane': 'v2.27.0', 'rawdog_installed': base, 'rawdog_function': base,
                    'elide_installed': not base, 'app_class': (r'Illuminate\Foundation\Application'
                                                              if base else r'Elide\Generated\Application'),
                    'opcache': True, 'jit': True, 'jit_kind': 5, 'raw_compiled': not base,
                    'rawdog_calls': 3 if base else 0, 'pid': 41 if startup else 45, 'jit_buffer_size': 67108848,
                    'workload_sha256': lc.digest((lc.HERE / 'fixture/Workload.php').read_bytes()) if base else 'f' * 64,
                }
                lc.write(path, body)
                return body

            def fetch(port, number, phase):
                generation, offset = divmod(number, 8)
                return {'status': 409 if phase == 'fail' else 200,
                        'generation': f'{41 + 2 * generation}-{index:012x}',
                        'count': str(offset + int(generation > 0)),
                        'location': 'source' if base else 'overlay',
                        'body_sha256': lc.digest(lc.expected(number, phase))}

            drained = {'exit': 0, 'listener_closed': True, 'worker_gone': True}
            with (patch('recycle.healthcheck', side_effect=health) as checks,
                  patch('lifecycle.fetch', side_effect=fetch) as calls,
                  patch('recycle.wait_retired') as waits, patch('recycle.drain', return_value=drained) as drain):
                rc.probe(self.server, self.state, arm, folder)
                self.assertEqual(checks.call_count, 2)
                phases = ['clean', 'swap', 'fail', 'recover'] * 5
                self.assertEqual(calls.call_args_list, [call(18081, i, p) for i, p in enumerate(phases, 1)])
                self.assertEqual(waits.call_args_list, [call(self.server, 41), call(self.server, 43)])
                drain.assert_called_once_with(self.server, 'A', 45, self.state)
            (folder / 'exit').write_text('0')

    def test_runtime_pins(self):
        self.fixtures('openswoole')
        with self.assertRaises(ValueError):
            rc.replay(self.root)
        with patch.dict(os.environ, OCTANE_EXTENSION='openswoole'):
            summary = rc.replay(self.root)
            self.assertEqual(summary['responses'], 40)
            self.assertEqual(summary['handled_errors'], 10)
            self.assertEqual(summary['automatic_replacements'], 4)

    def test_replay_rejects_wrong_boundaries_and_stale_state(self):
        self.fixtures()
        self.assertEqual(rc.replay(self.root)['generations'], 6)
        folder = self.root / 'elide'
        for name, key, value in [
            ('07', 'response.status', 200), ('15', 'response.status', 409.0),
            ('06', 'response.generation', '43-000000000001'), ('08', 'response.generation', '41-ffffffffffff'),
            ('16', 'response.generation', '43-000000000001'), ('08', 'response.count', '8'),
            ('16', 'response.body_sha256', lc.digest(lc.expected(1, 'recover'))),
            ('12', 'response.location', 'source'), ('11', 'process.master', 20),
            ('retired-7', 'pid', 43), ('retired-15', 'process.manager', 21),
            ('health', 'pid', 40), ('after', 'pid', 43), ('drain', 'exit', False),
        ]:
            with self.subTest(name=name, key=key):
                path = folder / f'{name}.json'
                original = path.read_bytes()
                data = lc.read(path)
                target = data
                *parents, field = key.split('.')
                for parent in parents:
                    target = target[parent]
                target[field] = value
                path.write_text(json.dumps(data))
                with self.assertRaises(ValueError):
                    rc.replay(self.root)
                path.write_bytes(original)
        (folder / '20.json').rename(folder / '21.json')
        with self.assertRaisesRegex(ValueError, 'inventory'):
            rc.replay(self.root)
