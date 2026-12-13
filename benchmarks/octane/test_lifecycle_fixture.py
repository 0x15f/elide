"""The lifecycle gate is isolated from the performance experiment."""
import os
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

from fixture import prepare


class LifecycleFixtureTests(unittest.TestCase):
    def test_opt_in_only(self):
        with tempfile.TemporaryDirectory() as directory:
            for enabled in (False, True):
                apps = Path(directory) / str(enabled)
                with patch.object(prepare, 'APPS', apps), patch.dict(
                        os.environ, OCTANE_LIFECYCLE=str(enabled).lower(), OCTANE_OWNERSHIP='false'):
                    prepare.create('rawdog', {})
                    prepare.create('elide', {'name': '0x15f/elide', 'version': 'dev-fixture'})
                for arm in ('rawdog', 'elide'):
                    app = apps / arm
                    for name in ('Workload.php', 'Models.php', 'HealthController.php'):
                        self.assertEqual((app / 'app' / name).read_bytes(),
                                         (prepare.FIXTURE / name).read_bytes())
                    probe = app / 'app/Lifecycle.php'
                    self.assertEqual(probe.exists(), enabled)
                    if enabled:
                        self.assertEqual(probe.read_bytes(), (prepare.FIXTURE / 'Lifecycle.php').read_bytes())
                    bootstrap = (app / 'bootstrap/app.php').read_bytes()
                    extra = br"    Route::get('/bench/lifecycle/{phase}', \Bench\LifecycleController::class);" + b'\n'
                    self.assertEqual(bootstrap.count(extra), int(enabled))
                    self.assertEqual(bootstrap.replace(extra, b''), (prepare.FIXTURE / 'bootstrap.php').read_bytes())
