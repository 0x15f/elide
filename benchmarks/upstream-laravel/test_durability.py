"""Synthetic fault injection only: no Docker, PHP, network or load generation."""
import gzip
import importlib.util
import json
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location('official_runner', Path(__file__).with_name('run.py'))
runner = importlib.util.module_from_spec(spec)
spec.loader.exec_module(runner)


class HangingTelemetry:
    pid = 123456

    def __init__(self):
        self.events = []

    def terminate(self):
        self.events.append('terminate')

    def poll(self):
        return None

    def kill(self):
        self.events.append('kill')

    def wait(self, timeout):
        self.events.append(('wait', timeout))
        if 'kill' not in self.events:
            raise subprocess.TimeoutExpired('synthetic-stats', timeout)
        return -9


class DurabilityTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name).resolve()
        self.destination = self.root / 'trial'
        self.workload = self.root / 'workload.js'
        self.workload.write_text('// synthetic test fixture only\n')
        self.state = {'root': str(self.root), 'project': 'synthetic-owned'}
        self.calls = []
        self.variant = 'normal'
        self.postfreeze = {'matches_frozen_protocol': True}
        self.telemetry = HangingTelemetry()

    def primary(self):
        files = {'start-utc.txt': '2026-12-12T00:00:00Z', 'end-utc.txt': '2026-12-12T00:00:10Z',
                 'summary.txt': 'synthetic summary', 'k6-version.txt': 'k6 v2.3.0', 'k6-config.json': '{}',
                 'workload-exit.json': json.dumps({'k6_exit_code': 1 if self.variant == 'generator_failure' else 0}),
                 'k6.stderr.txt': ''}
        for name, value in files.items():
            (self.destination / name).write_text(value)
        points = [{'type': 'Point', 'metric': metric, 'data': {'time': '2026-12-12T00:00:01Z', 'value': value, 'tags': {'phase': 'load'}}}
                  for metric, value in [('http_req_failed', 0), ('http_req_duration', 1)]]
        with gzip.open(self.destination / 'samples.json.gz', 'wt') as stream:
            stream.write('not JSON\n' if self.variant == 'invalid_json' else '\n'.join(json.dumps(row) for row in points) + '\n')
        if self.variant == 'corrupt_gzip':
            (self.destination / 'samples.json.gz').write_bytes(b'broken gzip')
        if self.variant == 'missing_raw':
            (self.destination / 'samples.json.gz').unlink()

    def execute(self, args, **kwargs):
        args = [str(arg) for arg in args]
        self.calls.append(args)
        if args[:2] == ['docker', 'create']:
            self.assertTrue((self.destination / 'status.json').is_file())
            self.assertIn('type=bind,src=' + str(self.destination) + ',dst=/results', args)
            if self.variant == 'create_failure':
                raise subprocess.CalledProcessError(1, args)
            return subprocess.CompletedProcess(args, 0, stdout='synthetic-container-id\n')
        if args[:2] == ['docker', 'cp'] and self.variant == 'copy_failure':
            raise subprocess.CalledProcessError(1, args)
        if args[:2] == ['docker', 'start']:
            self.primary()
            kwargs['stdout'].write(b'synthetic attach stdout')
            kwargs['stderr'].write(b'synthetic attach stderr')
            if self.variant in ['generator_failure', 'attach_failure', 'stop_timeout']:
                raise subprocess.CalledProcessError(1, args)
        if args[:2] == ['docker', 'stop'] and self.variant == 'stop_timeout':
            self.assertLessEqual(kwargs['timeout'], 10)
            raise subprocess.TimeoutExpired(args, kwargs['timeout'])
        if args[:2] == ['docker', 'kill']:
            self.assertLessEqual(kwargs['timeout'], 5)
        if args[:2] == ['docker', 'inspect']:
            if '--format' in args:
                policy = {'Type': 'json-file', 'Config': {'max-size': '10m', 'max-file': '3'}}
                if self.variant == 'uncapped_generator':
                    policy['Config'] = {}
                return subprocess.CompletedProcess(args, 0, stdout=json.dumps(policy))
            if self.variant == 'inspect_failure':
                raise subprocess.CalledProcessError(1, args)
            state = {'Status': 'running' if self.variant == 'stop_timeout' else 'exited', 'Running': self.variant == 'stop_timeout', 'ExitCode': 1 if self.variant == 'generator_failure' else 0,
                     'OOMKilled': self.variant == 'oom'}
            return subprocess.CompletedProcess(args, 0, stdout=json.dumps([{'State': state}]))
        return subprocess.CompletedProcess(args, 0, stdout='')

    def spawn(self, args, **kwargs):
        kwargs['stdout'].write(b'non-JSON optional telemetry\n')
        if self.variant == 'telemetry_start_failure':
            raise OSError('synthetic optional telemetry start failure')
        return self.telemetry

    def invoke(self):
        with patch.object(runner, 'workload', return_value=self.workload), patch.object(runner, 'current_freeze', return_value=self.postfreeze):
            return runner.run_trial(self.state, 'steady', 0, 'native', self.destination, execute=self.execute, spawn=self.spawn)

    def removed(self):
        return any(call[:2] == ['docker', 'rm'] for call in self.calls)

    def test_hung_or_malformed_optional_telemetry_cannot_discard_primary(self):
        status = self.invoke()
        self.assertEqual(status['state'], 'completed')
        self.assertTrue(status['primary_verified'])
        self.assertTrue((self.destination / 'samples.json.gz').is_file())
        self.assertEqual((self.destination / 'container.stdout.txt').read_bytes(), b'synthetic attach stdout')
        self.assertEqual(self.telemetry.events, ['terminate', ('wait', 2), 'kill', ('wait', 2)])
        self.assertIn('unavailable', status['telemetry']['status'])
        self.assertTrue(self.removed())

    def test_optional_telemetry_spawn_failure_is_retained_not_fatal(self):
        self.variant = 'telemetry_start_failure'
        status = self.invoke()
        self.assertEqual(status['state'], 'completed')
        self.assertIn('start_error', status['telemetry'])

    def test_primary_or_infrastructure_failures_retain_container_and_status(self):
        for variant in ['generator_failure', 'inspect_failure', 'missing_raw', 'corrupt_gzip', 'invalid_json', 'oom', 'create_failure', 'copy_failure', 'attach_failure', 'uncapped_generator']:
            with self.subTest(variant=variant):
                self.variant = variant
                self.destination = self.root / variant
                self.calls = []
                with self.assertRaises(Exception):
                    self.invoke()
                status = json.loads((self.destination / 'status.json').read_text())
                self.assertEqual(status['state'], 'failed')
                self.assertTrue(status['container_retained'])
                self.assertFalse(self.removed())
                if variant == 'uncapped_generator':
                    self.assertFalse(any(call[:2] == ['docker', 'start'] for call in self.calls))

    def test_failed_workload_stop_timeout_uses_bounded_owned_kill_without_removal(self):
        self.variant = 'stop_timeout'
        with self.assertRaises(Exception):
            self.invoke()
        stop_calls = [call for call in self.calls if call[:2] == ['docker', 'stop']]
        kill_calls = [call for call in self.calls if call[:2] == ['docker', 'kill']]
        self.assertTrue(stop_calls)
        self.assertTrue(kill_calls)
        self.assertEqual(stop_calls[0][-1], kill_calls[0][-1])
        self.assertTrue(stop_calls[0][-1].startswith('synthetic-owned-k6-'))
        self.assertFalse(self.removed())

    def test_postrun_source_change_cannot_complete_or_remove_container(self):
        self.postfreeze = {'matches_frozen_protocol': False}
        with self.assertRaises(Exception):
            self.invoke()
        self.assertFalse(self.removed())
        self.assertEqual(json.loads((self.destination / 'status.json').read_text())['state'], 'failed')

    def test_existing_attempt_is_never_overwritten(self):
        self.destination.mkdir()
        sentinel = self.destination / 'retained.txt'
        sentinel.write_text('earlier attempt')
        with self.assertRaises(FileExistsError):
            self.invoke()
        self.assertEqual(sentinel.read_text(), 'earlier attempt')
        self.assertFalse(self.calls)

    def test_final_host_status_write_failure_preserves_primary_and_container(self):
        original = runner.durable_json

        def failing_write(path, value):
            if path.name == 'status.json' and value.get('finalized_at'):
                raise OSError('synthetic disk write failure')
            original(path, value)

        with patch.object(runner, 'durable_json', side_effect=failing_write):
            with self.assertRaisesRegex(OSError, 'disk write failure'):
                self.invoke()
        self.assertTrue((self.destination / 'samples.json.gz').is_file())
        self.assertFalse(self.removed())

    def test_unverifiable_postrun_freeze_retains_primary_and_container(self):
        with patch.object(runner, 'workload', return_value=self.workload), patch.object(runner, 'current_freeze', side_effect=OSError('synthetic freeze failure')):
            with self.assertRaisesRegex(OSError, 'freeze failure'):
                runner.run_trial(self.state, 'steady', 0, 'native', self.destination, execute=self.execute, spawn=self.spawn)
        self.assertTrue((self.destination / 'samples.json.gz').is_file())
        self.assertFalse(self.removed())
        self.assertEqual(json.loads((self.destination / 'status.json').read_text())['state'], 'failed')


if __name__ == '__main__':
    unittest.main()
