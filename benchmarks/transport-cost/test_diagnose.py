"""Source identity, order balance and replay checks. No live traffic."""
import copy
import itertools
import json
import tempfile
import unittest
from pathlib import Path

import diagnose as d


class TransportTests(unittest.TestCase):
    def test_entire_client_and_transport_regions(self):
        original = d.HTTP.read_bytes()
        client, servers = d.sources(original)
        source = original.decode()
        native = source.split("<<<'SERVER'\n", 1)[1].split('\nSERVER;', 1)[0]
        self.assertEqual(servers['native'], native)
        self.assertTrue(client.endswith(source[source.index('function loadHttp('):]))
        self.assertEqual(client.count('function loadHttp('), 1)
        before = native[:native.index('            $request = ')]
        after = native[native.index('            $wire = '):]
        for arm in ('transport', 'envelope'):
            self.assertTrue(servers[arm].startswith(before))
            self.assertTrue(servers[arm].endswith(after))
            self.assertNotIn('$kernel', servers[arm])
            self.assertEqual(servers[arm].count('++$sequence'), 1)
            self.assertIn('Unexpected diagnostic POST', servers[arm])
        self.assertIn('Request::create', servers['envelope'])
        self.assertNotIn('Request::create', servers['transport'])
        with self.assertRaises(ValueError):
            d.sources(original + b' ')

    def test_order(self):
        blocks = list(d.schedule(False))
        self.assertEqual(len(blocks), 18)
        self.assertEqual({tuple(arm for b, _, arm in blocks if b == i) for i in range(6)},
                         set(itertools.permutations(d.ARMS)))

    def test_tamper_rejection(self):
        smoke = d.HERE / 'evidence/smoke.jsonl'
        self.assertEqual(d.replay(smoke)['checked_http_responses'], 816)
        original = [json.loads(line) for line in smoke.read_text().splitlines()]
        with tempfile.TemporaryDirectory() as tmp:
            path = Path(tmp) / 'rows.jsonl'
            for mutation in ('sample', 'warmup', 'server_sha256', 'client_sha256', 'jit',
                             'timing', 'arm', 'incomplete', 'duplicate', 'kind', 'smoke'):
                rows = copy.deepcopy(original)
                if mutation in ('sample', 'warmup'):
                    rows[1][mutation]['response_hash'] = '0' * 64
                elif mutation == 'jit':
                    rows[1]['state']['jit'] = False
                elif mutation == 'timing':
                    rows[1]['sample']['elapsed_ms'] += 1
                elif mutation == 'incomplete':
                    rows.pop()
                elif mutation == 'duplicate':
                    rows[2] = rows[0]
                else:
                    rows[1][mutation] = 'altered'
                path.write_text(''.join(json.dumps(row) + '\n' for row in rows))
                with self.subTest(mutation=mutation), self.assertRaises(ValueError):
                    d.replay(path)

    def test_full_records(self):
        measurement = d.HERE / 'evidence/darwin-arm64.jsonl'
        self.assertEqual(d.sha(measurement.read_bytes()),
                         '357f4a3912b430a809ad9820ddd9fca23261c70023f3dfc692f6a4f5854f9527')
        self.assertEqual(d.replay(measurement)['checked_http_responses'], 364608)

    def test_complete_worker_identity(self):
        import linux

        expected = linux.expected()
        self.assertEqual(d.sha(expected['native.php'].encode()),
                         '7734a3b8aecde18fb211e2ee92a3dd358585af61f69bde753d264fb1ee15fd1a')
        self.assertEqual(d.sha(expected['client.php'].encode()),
                         '1bd30344249631c5e02c7534f93800d846fc83cd6eee0d67779688720809da1e')
        metadata = dict(kind=d.KIND, fixture_revision=linux.REVISION, command=d.PHP,
                        server_options=['native', 'measure', 'constructors', 'graphs', 'cached'],
                        sources=linux.sources(), runtime=dict(
                            php='8.5.13', zts=False, opcache=True, jit=True, runtime_flags=d.FLAGS,
                            binary_sha256='a' * 64, os='Linux', arch='x86_64', curl='test', curl_ssl='test'))
        linux.validate(metadata)
        for key in expected:
            altered = copy.deepcopy(metadata)
            altered['sources']['files'][key] = '0' * 64
            with self.subTest(key=key), self.assertRaises(ValueError):
                linux.validate(altered)
        for key in ('arch', 'opcache', 'jit', 'php', 'runtime_flags'):
            altered = copy.deepcopy(metadata)
            altered['runtime'][key] = None
            with self.subTest(key=key), self.assertRaises(ValueError):
                linux.validate(altered)
