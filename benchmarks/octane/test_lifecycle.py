"""Unmeasured lifecycle oracle and loopback failure controls."""

import contextlib
import hashlib
import http.server
import json
import os
from pathlib import Path
import tempfile
import threading
import unittest
from unittest.mock import patch

import lifecycle as lc


def row(index, number, phase):
    return {
        'status': 409 if phase == 'fail' else 200,
        'generation': f'81-{index:012x}',
        'count': str(number),
        'location': 'source' if lc.ORDER[index] == 'rawdog' else 'overlay',
        'body_sha256': hashlib.sha256(lc.expected(number, phase)).hexdigest(),
    }


@contextlib.contextmanager
def loopback(fault):
    class Handler(http.server.BaseHTTPRequestHandler):
        def log_message(self, *args):
            pass

        def do_GET(self):
            self.server.calls.append((self.path, self.headers.get('X-Bench-Request')))
            n = len(self.server.calls)
            phase = lc.PHASES[n - 1]
            record = row(1, n, phase)
            body = lc.expected(n, phase)
            if n == 4:
                values = json.loads(body)
                if fault == 'stale':
                    values['scope'] = 'q0003'
                if fault == 'leak':
                    values['before'] = 'swapped:q0003'
                if fault == 'effects':
                    values['events'] = ['before:q0004']
                if fault == 'type':
                    values['same_scope'] = 1
                body = json.dumps(values, separators=(',', ':')).encode()
            self.send_response(record['status'])
            self.send_header('X-Bench-Generation', record['generation'])
            self.send_header('X-Bench-Worker-Count', record['count'])
            self.send_header('X-Bench-Lifecycle', record['location'])
            self.send_header('Content-Length', str(len(body)))
            self.end_headers()
            self.wfile.write(body)

    with http.server.HTTPServer(('127.0.0.1', 0), Handler) as server:
        server.calls = []
        thread = threading.Thread(target=server.serve_forever, args=(0.02,), daemon=True)
        thread.start()
        try:
            yield server
        finally:
            server.shutdown()
            thread.join()


class LifecycleTests(unittest.TestCase):
    def setUp(self):
        temporary = tempfile.TemporaryDirectory()
        self.addCleanup(temporary.cleanup)
        self.root = Path(temporary.name)
        self.enterContext(patch.dict(os.environ, OCTANE_EXTENSION='swoole'))

    def test_manifest_only_exports_verified_hashes(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            (root / 'source/app').mkdir(parents=True)
            artifacts = {}
            for name in ('source/app/Workload.php', 'source/app/Lifecycle.php'):
                (root / name).write_text(name)
                artifacts[name] = lc.digest(name.encode())
            lc.write(root / 'manifest.json', {'artifacts': artifacts, 'unrelated': 'not exported'})
            hashes = lc.compiled_sources(root)
            self.assertEqual(set(hashes), {'Workload.php', 'Lifecycle.php'})
            with self.assertRaisesRegex(ValueError, 'Unexpected candidate'):
                lc.check_compiled({'workloads': {'elide': '0' * 64}}, hashes)
            (root / 'source/app/Lifecycle.php').write_text('changed')
            with self.assertRaisesRegex(ValueError, 'differs from manifest'):
                lc.compiled_sources(root)

    def test_sequence_and_expected_bodies(self):
        self.assertEqual(lc.expected(3, 'fail'), (
            b'{"request":"q0003","phase":"fail","scope":"q0003","same_scope":true,"graph":21,'
            b'"before":"original:q0003","after":"swapped:q0003","service":"bound:q0003",'
            b'"events":["before:q0003","resolving:bound:q0003","after:bound:q0003"],"handled":true}'
        ))
        with loopback(None) as server:
            lc.probe('elide', self.root, 81, server.server_port)
            self.assertEqual(server.calls, [
                (f'/bench/lifecycle/{phase}', f'q{n:04d}')
                for n, phase in enumerate(['clean', 'swap', 'fail', 'recover'] * 3, 1)
            ])

    def test_recovery_leaks_are_not_retried(self):
        for fault in ('stale', 'leak', 'effects', 'type'):
            with self.subTest(fault=fault), loopback(fault) as server:
                directory = self.root / fault
                directory.mkdir()
                with self.assertRaises(ValueError):
                    lc.probe('elide', directory, 81, server.server_port)
                self.assertEqual(len(server.calls), 4)
                self.assertTrue((directory / '04.json').is_file())

    def fixtures(self, extension):
        for index, arm in enumerate(lc.ORDER):
            folder = self.root / f'{index}-{arm}'
            folder.mkdir()
            (folder / 'exit').write_text('0')
            base = arm == 'rawdog'
            health = {
                'php': '8.5.13', extension: '6.3.1' if extension == 'swoole' else '26.11.1',
                'octane': 'v2.27.0', 'rawdog_installed': base, 'rawdog_function': base,
                'elide_installed': not base, 'app_class': (r'Illuminate\Foundation\Application'
                                                          if base else r'Elide\Generated\Application'),
                'opcache': True, 'jit': True, 'jit_kind': 5, 'raw_compiled': not base,
                'rawdog_calls': 3 if base else 0, 'pid': 81, 'jit_buffer_size': 67108848,
                'workload_sha256': lc.digest((lc.HERE / 'fixture/Workload.php').read_bytes()) if base else 'f' * 64,
            }
            lc.write(folder / 'health.json', health)
            lc.write(folder / 'after.json', health)
            for n, phase in enumerate(lc.PHASES, 1):
                lc.write(folder / f'{n:02}.json', row(index, n, phase))

    def test_both_runtime_pins(self):
        self.fixtures('openswoole')
        with self.assertRaises(ValueError):
            lc.replay(self.root)
        with patch.dict(os.environ, OCTANE_EXTENSION='openswoole'):
            self.assertEqual(lc.replay(self.root)['responses'], 48)

    def test_replay_rejects_faults(self):
        self.fixtures('swoole')
        self.assertEqual(lc.replay(self.root)['handled_errors'], 12)
        for file, field, value in [
            ('03', 'status', 200), ('03', 'status', 409.0),
            ('04', 'generation', '81-000000000000'), ('01', 'generation', '81-000000000000'),
            ('01', 'generation', '82-000000000001'), ('06', 'count', '5'),
            ('09', 'location', 'source'), ('07', 'body_sha256', 'f' * 64),
            ('after', 'pid', 82), ('health', 'raw_compiled', False),
        ]:
            with self.subTest(file=file, field=field):
                path = self.root / '1-elide' / (file + '.json')
                old = path.read_bytes()
                path.write_text(json.dumps({**json.loads(old), field: value}))
                with self.assertRaises(ValueError):
                    lc.replay(self.root)
                path.write_bytes(old)
        lc.write(self.root / '2-elide/13.json', row(2, 13, 'clean'))
        with self.assertRaises(ValueError):
            lc.replay(self.root)

    def test_setup_identity_and_source_changes(self):
        results = self.root / 'results'
        results.mkdir()
        (results / 'commit').write_text('1' * 40)
        (results / 'image').write_text('sha256:' + '2' * 64)
        (results / 'archive.sha256').write_text('3' * 64 + '  elide-candidate.zip\n')
        locks, manifests = {}, {}
        for arm in lc.ARMS:
            app = self.root / 'apps' / arm
            (app / 'app').mkdir(parents=True)
            (app / 'bootstrap').mkdir()
            (app / 'composer.lock').write_text(arm)
            locks[arm] = lc.digest(arm.encode())
            manifests[arm] = {}
            for file in ('Lifecycle.php', 'Workload.php', 'Models.php', 'HealthController.php', 'bootstrap.php'):
                name = 'bootstrap/app.php' if file == 'bootstrap.php' else 'app/' + file
                data = (lc.HERE / 'fixture' / file).read_bytes()
                (app / name).write_bytes(data)
                manifests[arm][name] = lc.digest(data)
        lc.write(self.root / 'apps/source-manifest.json', manifests)
        lc.write(self.root / 'dependency-parity.json', {
            'status': 'EXACT-SHARED-DEPENDENCY-PARITY', 'candidate_commit': '1' * 40,
            'archive_sha256': '3' * 64, 'locks': locks,
        })
        self.assertEqual(lc.inputs(self.root), 'sha256:' + '2' * 64)
        (self.root / 'apps/rawdog/app/Lifecycle.php').write_bytes(b'changed')
        with self.assertRaisesRegex(ValueError, 'Prepared application'):
            lc.run(self.root)
        (self.root / 'apps/elide/composer.lock').write_text('changed')
        with self.assertRaisesRegex(ValueError, 'lock changed'):
            lc.inputs(self.root)
