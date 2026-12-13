"""Fault injection for in-flight release checks. No PHP process is signalled."""

from copy import deepcopy
import http.server
import json
import os
from pathlib import Path
import socket
import tempfile
import threading
import unittest
from unittest.mock import Mock, patch

import switch_worker as sw


class SwitchTests(unittest.TestCase):
    def setUp(self):
        self.enterContext(patch.dict(os.environ, OCTANE_EXTENSION='swoole'))
        self.root = Path(self.enterContext(tempfile.TemporaryDirectory())).resolve()
        self.releases = {r: {'.elide/source/app/Workload.php': 'd' * 64} for r in 'AB'}
        self.events = {}
        for release, pid in [('A', 19), ('B', 23)]:
            self.events['current-' + release] = release
            self.events['start-' + release] = {
                'php': '8.5.13', 'swoole': '6.3.1', 'octane': 'v2.27.0',
                'rawdog_installed': False, 'rawdog_function': False, 'elide_installed': True,
                'app_class': r'Elide\Generated\Application', 'pid': pid, 'opcache': True,
                'jit': True, 'jit_kind': 5, 'jit_buffer_size': 67108848,
                'raw_compiled': True, 'rawdog_calls': 0, 'workload_sha256': 'd' * 64,
            }
            phases = ('warm', 'cold') if release == 'A' else ('warm', 'cold', 'warm-read')
            for count, phase in enumerate(phases, 1):
                self.events[phase + '-' + release] = {
                    'generation': f'{pid}-0123456789ab', 'count': str(count), 'status': 200,
                    'body_sha256': sw.sha(sw.expected(release, phase, phase == 'warm-read')),
                }
            self.events['drain-' + release] = {'exit': 0, 'listener_closed': True, 'worker_gone': True}
        self.events['stable-B'] = self.events['start-B'].copy()
        self.events['held-A'] = self.events['resume-A'] = self.events['warm-A']['generation']

    def rows(self):
        return [{'step': key, 'data': self.events[key]} for key in sw.ORDER]

    def test_valid_and_complete(self):
        self.assertEqual(sw.expected('A', 'hold', False),
                         b'{"root":"A","config":"A","controller":"A","overlay":true,'
                         b'"cold_before":false,"late":"A","late_overlay":true}')
        self.assertEqual(sw.replay(self.rows(), self.releases), {
            'extension': 'swoole', 'workers': 2, 'switch_requests': 5,
            'health_checks': 3, 'drained': ['A', 'B'],
        })
        with patch.dict(os.environ, OCTANE_EXTENSION='openswoole'):
            with self.assertRaises(ValueError):
                sw.replay(self.rows(), self.releases)
            for key in ('start-A', 'start-B', 'stable-B'):
                self.events[key].pop('swoole')
                self.events[key]['openswoole'] = '26.11.1'
            self.assertEqual(sw.replay(self.rows(), self.releases)['extension'], 'openswoole')

    def test_missing_duplicate_or_out_of_order(self):
        rows = self.rows()
        for i in range(len(rows)):
            with self.subTest(i=i):
                with self.assertRaises(ValueError):
                    sw.replay(rows[:i] + rows[i+1:], self.releases)
                with self.assertRaises(ValueError):
                    sw.replay(rows + [rows[i]], self.releases)
                shuffled = rows.copy()
                shuffled[i-1], shuffled[i] = shuffled[i], shuffled[i-1]
                with self.assertRaises(ValueError):
                    sw.replay(shuffled, self.releases)

    def test_stale_workers_and_early_or_wrong_autoload(self):
        for step, replacement in [
            ('held-A', '23-0123456789ab'), ('resume-A', '19-0123456789ac'), ('current-B', 'A'),
            ('cold-A', {'body_sha256': sw.sha(sw.expected('B', 'read', False))}),
            ('cold-A', {'body_sha256': sw.sha(sw.expected('A', 'hold', True))}),
            ('cold-B', {'body_sha256': sw.sha(sw.expected('B', 'read', True))}),
            ('warm-read-B', {'body_sha256': sw.sha(sw.expected('B', 'read', False))}),
            ('warm-read-B', {'generation': '23-0123456789ac'}), ('cold-A', {'status': 500}),
            ('cold-B', {'count': '1'}), ('start-A', {'workload_sha256': 'e' * 64}),
            ('start-A', {'raw_compiled': False}), ('stable-B', {'pid': 25}),
            ('drain-A', {'listener_closed': False}), ('drain-B', {'worker_gone': False}),
            ('drain-A', {'exit': -15}), ('drain-B', {'exit': False}), ('cold-B', {'status': 200.0}),
        ]:
            rows = deepcopy(self.rows())
            row = next(r for r in rows if r['step'] == step)
            if isinstance(replacement, dict):
                row['data'].update(replacement)
            else:
                row['data'] = replacement
            with self.subTest(step=step, fault=replacement), self.assertRaises(ValueError):
                sw.replay(rows, self.releases)

    def test_atomic_link(self):
        link = self.root / 'current'
        for name in 'AB':
            target = self.root / name
            target.mkdir()
            self.assertEqual(sw.replace_link(link, target), name)
            self.assertEqual(link.resolve(), target)

    def test_pending_rejects_partial_or_closed_response(self):
        for fault in ('partial', 'closed'):
            client, server = socket.socketpair()
            with client, server:
                conn = Mock(sock=client)
                sw.pending(conn)
                if fault == 'partial':
                    server.sendall(b'H')
                else:
                    server.close()
                with self.assertRaises(ValueError):
                    sw.pending(conn)

    def test_unknown_process_is_never_signalled(self):
        state = self.root / 'state.json'
        state.write_text(json.dumps({'masterProcessId': 12, 'managerProcessId': 13}))
        server = Mock(pid=10)
        server.poll.return_value = None
        with patch('switch_worker.os.getsid', side_effect=[11, 10]), patch('switch_worker.os.kill') as kill:
            with self.assertRaises(ValueError):
                sw.drain(server, 'A', 19, state)
            kill.assert_not_called()

    def test_independent_loopback_while_held(self):
        ready, resume = threading.Event(), threading.Event()

        class Handler(http.server.BaseHTTPRequestHandler):
            def log_message(self, *args):
                pass

            def do_GET(self):
                name, generation = self.server.identity
                phase = self.path.split('/')[-1]
                if phase == 'hold':
                    ready.set()
                    if not resume.wait(5):
                        self.send_error(500)
                        return
                data = sw.expected(name, phase, False)
                self.send_response(200)
                self.send_header('Content-Length', str(len(data)))
                self.send_header('X-Bench-Worker-Count', '2')
                self.send_header('X-Bench-Generation', generation)
                self.end_headers()
                self.wfile.write(data)

        servers = []
        for release in 'AB':
            server = self.enterContext(http.server.HTTPServer(('127.0.0.1', 0), Handler))
            server.identity = release, self.events['warm-' + release]['generation']
            servers.append(server)
            thread = threading.Thread(target=server.serve_forever, args=(0.02,), daemon=True)
            thread.start()
            self.addCleanup(thread.join, 2)
            self.addCleanup(server.shutdown)
        prior, current = servers
        held = sw.begin(prior.server_port, '/bench/switch/hold')
        try:
            self.assertTrue(ready.wait(2))
            sw.pending(held)
            new = sw.finish(sw.begin(current.server_port, '/bench/switch/read'))
            self.assertEqual(new, self.events['cold-B'])
            sw.pending(held)
            resume.set()
            self.assertEqual(sw.finish(held), self.events['cold-A'])
        finally:
            resume.set()
            held.close()
