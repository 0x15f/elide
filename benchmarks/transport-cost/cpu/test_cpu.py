"""Parser and rejection controls using synthetic clocks over historical control rows."""
import copy
import json
import tempfile
import unittest
from pathlib import Path

import cpu

BASE = cpu.HERE.parent / 'evidence/linux-49075323736'


def fixture():
    rows = [json.loads(s) for s in (BASE / 'run/rows.jsonl').read_bytes().splitlines()]
    for index, row in enumerate(rows):
        row['kind'] = cpu.KIND
        row['client_sha256'] = cpu.d.sha(cpu.observer().encode())
        row['pids'] = {'worker': index * 2 + 1, 'client': index * 2 + 2}
        elapsed = round(row['sample']['elapsed_ms'] * 1e6)
        row['cpu'] = {}
        for end, label in enumerate(('before', 'after')):
            row['cpu'][label] = {}
            for offset, role in enumerate(cpu.ROLES):
                stamp = 10000 + (elapsed + 5000) * end + offset * (2 * end - 1) * 2000
                ticks = 20 + offset * 10
                row['cpu'][label][role] = {
                    'pid': row['pids'][role], 'started_ticks': 12, 'slices': 12 + 600 * end,
                    'cpu_ns': (1 + ticks * end) * 10000000, 'wait_ns': 0,
                    'user_ticks': 1 + ticks * end, 'system_ticks': 0,
                    'from_ns': stamp, 'to_ns': stamp + 1000,
                }
    return rows


class CpuTest(unittest.TestCase):
    def test_original_timer(self):
        def timed(source):
            return source.split('$start = hrtime(true);', 1)[1].split('$elapsed = hrtime(true) - $start;', 1)[0]

        client = cpu.observer()
        self.assertEqual(timed(client), timed(cpu.d.sources(cpu.d.HTTP.read_bytes())[0]))
        self.assertNotIn('snapshot(', timed(client))
        self.assertEqual(client.count('snapshot('), 5)
        self.assertIn('$warm = loadHttp($url, 256, 8);\n$cpu = [];', client)
        self.assertEqual(client.count('function loadHttp('), 1)

    def test_report(self):
        rows = fixture()
        report = cpu.analyze(rows, 100)
        self.assertEqual(report['checked_http_responses'], 364608)
        self.assertEqual(report['median_us_per_completion']['native']['client']['cpu_us'], 10)
        self.assertEqual(report['median_us_per_completion']['transport']['worker']['cpu_us'], 15)
        self.assertEqual(len(report['measurements']), 18)

    def test_rejected_counters(self):
        original = fixture()
        for field, value in [('pid', 3), ('started_ticks', 15), ('slices', 12), ('cpu_ns', 10_000_000),
                             ('cpu_ns', 310_000_000), ('system_ticks', -1), ('wait_ns', 0.5),
                             ('user_ticks', 45), ('from_ns', 100), ('to_ns', 10**14)]:
            rows = copy.deepcopy(original)
            rows[0]['cpu']['after']['client'][field] = value
            with self.subTest(field=field, value=value), self.assertRaises(ValueError):
                cpu.analyze(rows, 100)
        for hz in (0, 10, True):
            with self.assertRaises(ValueError):
                cpu.analyze(original, hz)

    def test_rejected_samples(self):
        original = fixture()
        for fault in ('pid', 'sample', 'warmup', 'kind', 'worker', 'client', 'smoke', 'order', 'short', 'cpu'):
            rows = copy.deepcopy(original)
            row = rows[1]
            if fault == 'pid':
                row['pids']['client'] = rows[0]['pids']['client']
                for snapshot in row['cpu'].values():
                    snapshot['client']['pid'] = row['pids']['client']
            elif fault in ('sample', 'warmup'):
                row[fault]['response_hash'] = 'invalid'
            elif fault == 'worker':
                row['server_sha256'] = 'invalid'
            elif fault == 'client':
                row['client_sha256'] = 'invalid'
            elif fault == 'smoke':
                row['smoke'] = True
            elif fault == 'kind':
                row['kind'] = cpu.d.KIND
            elif fault == 'order':
                rows.reverse()
            elif fault == 'short':
                rows.pop()
            else:
                del row['cpu']['after']
            with self.subTest(fault=fault), self.assertRaises(ValueError):
                cpu.analyze(rows, 100)

    def test_verify(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            for name in ('diagnostic-commit', 'stage', 'image'):
                (root / name).write_bytes((BASE / name).read_bytes())
            (root / 'inputs.sha256').write_text(cpu.inputs())
            witness = {'kind': cpu.KIND, 'base': json.loads((BASE / 'before.json').read_bytes()),
                       'ticks_per_second': 100, 'observer_sha256': cpu.d.sha(cpu.observer().encode())}
            for name in ('before.json', 'after.json'):
                (root / name).write_text(json.dumps(witness))
            rows = fixture()
            (root / 'rows.jsonl').write_text(''.join(json.dumps(row) + '\n' for row in rows))
            (root / 'summary.json').write_text(json.dumps(cpu.analyze(rows, 100)))
            self.assertEqual(cpu.verify(root), cpu.analyze(rows, 100))
            for name in ('stage', 'image', 'inputs.sha256', 'after.json', 'summary.json', 'diagnostic-commit'):
                file = root / name
                prior = file.read_bytes()
                file.write_text('{}')
                with self.subTest(name=name), self.assertRaises(ValueError):
                    cpu.verify(root)
                file.write_bytes(prior)
