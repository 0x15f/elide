import copy
import json
import os
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

from fixture import prepare
import ownership
import run_arm


class OwnershipTests(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        self.generation = '23-a123456789ab'

    def test_optional_scope(self):
        for enabled in (False, True):
            root = self.root / str(enabled)
            with patch.object(prepare, 'APPS', root), patch.dict(os.environ, OCTANE_OWNERSHIP=str(enabled).lower()):
                prepare.create('rawdog', {})
                prepare.create('elide', {'name': '0x15f/elide', 'version': 'dev-test'})
            for arm in ('elide', 'rawdog'):
                for src, dest in [('Workload.php', 'app/Workload.php'), ('Models.php', 'app/Models.php'),
                                  ('bootstrap.php', 'bootstrap/app.php')]:
                    self.assertEqual((prepare.FIXTURE / src).read_bytes(), (root / arm / dest).read_bytes())
                self.assertEqual((root / arm / 'bootstrap/ownership.php').exists(), enabled)
                controller = (root / arm / 'app/HealthController.php').read_text()
                self.assertEqual(controller.count('X-Bench-Ownership'), int(enabled))
                self.assertNotIn('require ', controller)
                if not enabled:
                    self.assertEqual(controller, (prepare.FIXTURE / 'HealthController.php').read_text())
                self.assertEqual(controller, (root / 'rawdog/app/HealthController.php').read_text())

    def test_after_verified_identity_only(self):
        (self.root / 'result.json').write_text(json.dumps(dict(generation=self.generation)))
        with patch('run_arm.subprocess.Popen'), patch('run_arm.subprocess.run'), \
                patch('run_arm.healthcheck') as health, patch('ownership.inspect_worker') as inspect:
            health.return_value = {'pid': 23}
            run_arm.run('elide', self.root)
            inspect.assert_not_called()
            health.side_effect = [{'pid': 23}, {'pid': 42}]
            with self.assertRaises(RuntimeError):
                run_arm.run('elide', self.root, True)
            inspect.assert_not_called()
            health.side_effect = [{'pid': 23}, {'pid': 23}]
            run_arm.run('elide', self.root, True)
            inspect.assert_called_once_with('elide', self.root, run_arm.PORT, self.generation, 23)

    def test_only_extra_request_sends_probe_header(self):
        with patch('ownership.http.client.HTTPConnection') as factory, patch('ownership.verify') as verify:
            response = factory.return_value.getresponse.return_value
            response.status = 200
            response.read.return_value = b'{}'
            verify.return_value = {'attribute': 'native'}
            ownership.inspect_worker('elide', self.root, 123, self.generation, 23)
            factory.return_value.request.assert_called_once_with(
                'GET', '/bench/health', headers={'Accept': 'application/json', 'X-Bench-Ownership': '1'})
            self.assertEqual(json.loads((self.root / 'ownership.json').read_text())['verified_sources'],
                             verify.return_value)
            factory.return_value.close.assert_called_once()

    def test_method_owner_and_manifest(self):
        artifacts = {}
        for kind in ('native', 'compiled', 'trait'):
            rows = {}
            report = dict(pid=23, generation=self.generation, count=5256, methods=rows)
            arm = 'rawdog' if kind == 'native' else 'elide'
            for name, sources in ownership.SOURCES.items():
                owner, path = sources.get(kind, sources['compiled'])
                file = self.root / path
                file.parent.mkdir(parents=True, exist_ok=True)
                file.write_bytes(path.encode() + b'-body')
                content = ownership.digest(file.read_bytes())
                rows[name] = dict(owner=owner, location=ownership.digest(path.encode()), sha256=content)
                if path.startswith('.elide/'):
                    artifacts[path.removeprefix('.elide/')] = content
            if arm == 'elide':
                manifest = self.root / '.elide/manifest.json'
                manifest.write_text(json.dumps(dict(artifacts=artifacts)))
            self.assertEqual(ownership.verify(report, arm, self.root, self.generation, 23)['attribute'], kind)
            for field, value in [('count', 5257), ('pid', 24), ('generation', '23-ffffffffffff'), ('extra', 'x')]:
                with self.assertRaises(ValueError):
                    ownership.verify(dict(report, **{field: value}), arm, self.root, self.generation, 23)
            for field in ('owner', 'location', 'sha256'):
                bad = copy.deepcopy(report)
                bad['methods']['attribute'][field] = 'unknown'
                with self.assertRaises(ValueError):
                    ownership.verify(bad, arm, self.root, self.generation, 23)
            if arm == 'elide':
                with self.assertRaises(ValueError):
                    ownership.verify(report, 'rawdog', self.root, self.generation, 23)
                manifest.write_text(json.dumps(dict(artifacts={})))
                with self.assertRaises(ValueError):
                    ownership.verify(report, arm, self.root, self.generation, 23)
