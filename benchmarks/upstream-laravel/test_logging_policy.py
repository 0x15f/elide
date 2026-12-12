"""Owned diagnostic-log limits; synthetic filesystem fixtures, no Docker/network."""
import importlib.util
import json
from pathlib import Path
import tempfile
import unittest
import subprocess

import test_durability as durability

spec = importlib.util.spec_from_file_location('logging_runner', Path(__file__).with_name('run.py'))
runner = importlib.util.module_from_spec(spec)
spec.loader.exec_module(runner)


class LoggingPolicyTests(unittest.TestCase):
    def setUp(self):
        temporary = tempfile.TemporaryDirectory()
        self.addCleanup(temporary.cleanup)
        self.root = Path(temporary.name).resolve()
        self.compose = self.root / 'compose.json'
        self.config = {'services': {
            'app': {'image': 'synthetic:php', 'cpus': 1, 'mem_limit': '4g', 'environment': {'ELIDE_UPSTREAM_MODE': 'native', 'APP_KEY': 'synthetic-public-only'}, 'volumes': ['app:/app']},
            'db': {'image': 'mysql:8.4', 'cpus': 1, 'mem_limit': '4g', 'environment': {'MYSQL_PASSWORD': 'synthetic-public-only'}, 'volumes': ['mysql:/var/lib/mysql']}},
            'volumes': {'app': {}, 'mysql': {}}}
        self.compose.write_text(json.dumps(self.config))
        self.original = self.compose.read_bytes()
        self.state = {'root': str(self.root), 'compose': str(self.compose), 'project': 'elide-bench-synthetic'}

    def test_caps_are_fixed_and_caller_mutation_cannot_change_shared_policy(self):
        expected = {'driver': 'json-file', 'options': {'max-size': '10m', 'max-file': '3'}}
        self.assertEqual(runner.logging_policy(), expected)
        runner.validate_logging_policy(expected)
        changed = runner.logging_policy()
        changed['options']['max-file'] = '999'
        self.assertEqual(runner.logging_policy(), expected)

    def test_missing_weakened_or_different_diagnostics_policy_is_rejected(self):
        for policy in [None, {}, {'driver': 'none'},
                       {'driver': 'json-file', 'options': {'max-size': '100m', 'max-file': '3'}},
                       {'driver': 'json-file', 'options': {'max-size': '10m', 'max-file': '99'}},
                       {'driver': 'json-file', 'options': {'max-size': '10m'}},
                       {'driver': 'json-file', 'options': {'max-size': '10m', 'max-file': 3}}]:
            with self.subTest(policy=policy), self.assertRaises(ValueError):
                runner.validate_logging_policy(policy)

    def test_generator_caps_match_server_caps_and_do_not_cap_primary_output(self):
        arguments = runner.generator_logging_arguments()
        # Inspect effective option values, rather than requiring one flag spelling.
        driver, options = [], []
        for index, value in enumerate(arguments):
            if value == '--log-driver':
                driver.append(arguments[index + 1])
            elif value.startswith('--log-driver='):
                driver.append(value.split('=', 1)[1])
            elif value == '--log-opt':
                options.append(arguments[index + 1])
            elif value.startswith('--log-opt='):
                options.append(value.split('=', 1)[1])
        self.assertEqual(driver, ['json-file'])
        self.assertEqual(sorted(options), ['max-file=3', 'max-size=10m'])
        self.assertFalse(any('/results' in value or 'samples.json' in value or 'k6.stderr' in value for value in arguments))

    def test_staging_changes_only_owned_logging_and_never_live_compose(self):
        first = Path(runner.prepare_logging_policy(self.state))
        second = Path(runner.prepare_logging_policy(self.state))
        self.assertNotEqual(first, second)
        self.assertEqual(self.compose.read_bytes(), self.original)
        candidate = json.loads(first.read_text())
        for role in ['app', 'db']:
            runner.validate_logging_policy(candidate['services'][role].pop('logging'))
        self.assertEqual(candidate, self.config)

    def test_actual_generator_creation_keeps_host_primary_files_independent_of_rotation(self):
        fixture = durability.DurabilityTests('test_existing_attempt_is_never_overwritten')
        fixture.setUp()
        self.addCleanup(fixture.doCleanups)
        status = fixture.invoke()
        creation = next(call for call in fixture.calls if call[:2] == ['docker', 'create'])
        logging_arguments = durability.runner.generator_logging_arguments()
        self.assertTrue(any(creation[index:index + len(logging_arguments)] == logging_arguments for index in range(len(creation))))
        self.assertIn('type=bind,src=' + str(fixture.destination) + ',dst=/results', creation)
        self.assertTrue(status['primary_verified'])
        self.assertIn('samples.json.gz', status['primary']['sha256'])
        self.assertIn('k6.stderr.txt', status['primary']['sha256'])
        self.assertTrue((fixture.destination / 'container.stdout.txt').is_file())
        self.assertTrue((fixture.destination / 'container.stderr.txt').is_file())

    def test_archive_failure_prevents_live_policy_replacement(self):
        candidate = runner.prepare_logging_policy(self.state)

        def failed_archive(*args, **kwargs):
            self.assertEqual(self.compose.read_bytes(), self.original)
            raise OSError('synthetic archive failure')

        def forbidden(*args, **kwargs):
            self.fail('No Docker/config apply action is allowed after failed archive')

        with self.assertRaisesRegex(OSError, 'archive failure'):
            runner.apply_logging_policy(self.state, candidate, execute=forbidden, compose_execute=forbidden, archive=failed_archive)
        self.assertEqual(self.compose.read_bytes(), self.original)

    def test_nonlogging_candidate_change_is_rejected_before_archive_or_actions(self):
        candidate = Path(runner.prepare_logging_policy(self.state))
        config = json.loads(candidate.read_text())
        config['services']['app']['cpus'] = 2
        candidate.write_text(json.dumps(config))

        def forbidden(*args, **kwargs):
            self.fail('Invalid candidate must be rejected before archive or actions')

        with self.assertRaises((ValueError, RuntimeError)):
            runner.apply_logging_policy(self.state, candidate, execute=forbidden, compose_execute=forbidden, archive=forbidden)
        self.assertEqual(self.compose.read_bytes(), self.original)

    def test_effective_app_and_db_policy_must_both_match_before_freeze(self):
        seen = []

        def inspect(args, **kwargs):
            seen.append(args[-1])
            options = {'max-size': '10m', 'max-file': '3'}
            if args[-1].endswith('-db-1'):
                options = {}
            return subprocess.CompletedProcess(args, 0, stdout=json.dumps({'Type': 'json-file', 'Config': options}))

        with self.assertRaises(ValueError):
            runner.effective_service_logging(self.state, execute=inspect)
        self.assertEqual(len(seen), 2)

    def test_first_start_archives_existing_db_without_requiring_an_app_container(self):
        calls = []

        def compose(state, *args, **kwargs):
            return subprocess.CompletedProcess(args, 0, stdout='' if args[-1] == 'app' else 'owned-db-id\n')

        def execute(args, **kwargs):
            calls.append(args)
            if args[:2] == ['docker', 'inspect']:
                value = {'Id': 'owned-db-id', 'Image': 'synthetic-image',
                         'Config': {'Labels': {'com.docker.compose.project': self.state['project'], 'com.docker.compose.service': 'db'}},
                         'HostConfig': {'LogConfig': {'Type': 'json-file', 'Config': {}}},
                         'State': {'Running': True}}
                return subprocess.CompletedProcess(args, 0, stdout=json.dumps([value]))
            if args[:2] == ['docker', 'logs']:
                kwargs['stdout'].write(b'synthetic existing database diagnostic\n')
            return subprocess.CompletedProcess(args, 0, stdout='')

        archive = Path(runner.archive_owned_logs(self.state, execute=execute, compose_execute=compose))
        self.assertTrue((archive / 'archive.json').is_file())
        self.assertEqual((archive / 'db.stdout.log').read_bytes(), b'synthetic existing database diagnostic\n')
        self.assertEqual(len([args for args in calls if args[:2] == ['docker', 'logs']]), 1)
        self.assertEqual(self.compose.read_bytes(), self.original)

    def test_foreign_container_is_never_archived(self):
        def compose(state, *args, **kwargs):
            return subprocess.CompletedProcess(args, 0, stdout='foreign-container\n')

        def execute(args, **kwargs):
            self.assertEqual(args[:2], ['docker', 'inspect'])
            return subprocess.CompletedProcess(args, 0, stdout=json.dumps([{'Config': {'Labels': {'com.docker.compose.project': 'someone-else'}}}]))

        with self.assertRaisesRegex(RuntimeError, 'ownership'):
            runner.archive_owned_logs(self.state, execute=execute, compose_execute=compose)


if __name__ == '__main__':
    unittest.main()
