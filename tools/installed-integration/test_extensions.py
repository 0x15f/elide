"""Python-only extension evidence boundaries; no PHP, Composer or test apps run."""
from __future__ import annotations

import copy
import importlib.util
import json
from pathlib import Path
from types import SimpleNamespace
import tempfile
import unittest
from unittest.mock import patch


ROOT = Path(__file__).parent


def load(name, path):
    spec = importlib.util.spec_from_file_location(name, path)
    if spec is None or spec.loader is None:
        raise RuntimeError("Cannot load reviewed Python evidence module")
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


integration = load("installed_extension_baseline", ROOT / "run.py")
extensions = load("installed_extension_runner", ROOT / "extension_runner.py")
security = load("installed_security_comparison", ROOT / "extensions/security/compare.py")
events = load("installed_events_comparison", ROOT / "extensions/events-jobs/compare.py")


def security_reports():
    labels = set(security.SUCCESS) | set(security.DENIED)
    behavior = {"requests": {name: {"status": security.DENIED.get(name, 200), "header": "stage", "body": "synthetic-response"} for name in labels},
                "runtime": "runtime-action"}
    rows = []
    for mode in ("native", "production", "instrumented"):
        snapshots = {name: {} for name in labels | {"runtime-fallback"}}
        if mode == "instrumented":
            for name, action in security.SUCCESS.items():
                snapshots[name] = {"controller:" + action: 1}
            snapshots["runtime-fallback"] = {"controller:fallback": 1}
        rows.append({"behavior": copy.deepcopy(behavior), "evidence": {"mode": mode, "snapshots": snapshots}})
    instrumentation = {"diagnostic_only": True, "counter_removed_ast_exact": True, "normal_verification": True,
                       "selectors": {key: 1 for key in security.SELECTORS}}
    return rows, instrumentation


def event_reports():
    behavior = {"trace": [["synchronous-job-completed", "synthetic-result"]]}
    rows = []
    for mode in ("native", "production", "diagnostic"):
        snapshots = {"events-eligible": {}, "jobs-eligible": {}}
        if mode == "diagnostic":
            snapshots = {"events-eligible": {"events:interfaces": 1, "events:queue-policy": 1}, "jobs-eligible": {"jobs:traits": 1}}
        rows.append({"behavior": copy.deepcopy(behavior), "evidence": {"mode": mode, "snapshots": snapshots, "manifest_sha256": "d" * 64}})
    instrumentation = {"injections": {key: 1 for key in events.SELECTORS},
                       "files": {path: {"original": "a" * 64, "diagnostic": "b" * 64} for path in ("framework/Dispatcher.php", "framework/BusDispatcher.php")},
                       "original_manifest_sha256": "c" * 64, "diagnostic_manifest_sha256": "d" * 64}
    return rows, instrumentation


class ExtensionEvidenceTests(unittest.TestCase):
    def setUp(self):
        self.no_process = patch.object(integration.subprocess, "Popen", side_effect=AssertionError("Extension unit tests must never spawn processes"))
        self.no_process.start()
        self.addCleanup(self.no_process.stop)
        self.temporary = tempfile.TemporaryDirectory(prefix="installed-extension-evidence-")
        self.addCleanup(self.temporary.cleanup)
        root = Path(self.temporary.name)
        self.candidate = object.__new__(integration.Candidate)
        self.candidate.output = root / "output"
        self.candidate.app = self.candidate.output / "application"
        self.candidate.source = root / "source"
        self.candidate.fixture = root / "fixture"
        self.candidate.php = "/synthetic/php-not-executed"
        self.candidate.environment = {"APP_KEY": "synthetic-key-not-a-credential"}
        self.candidate.args = SimpleNamespace(php_version="8.5", framework_version="13.46.0")
        self.candidate.report = {"status": "running", "commands": [], "runs": {"native": {"behavior": "baseline behavior"}},
                                 "gates": {"production_pair": {"passed": True, "behavior_parity": True}, "diagnostic_pair": {"passed": True}}}
        self.candidate.app.mkdir(parents=True)
        self.populate_app(self.candidate.app)
        for name in ("private-logs", "public-logs"):
            (self.candidate.output / name).mkdir()
        self.baseline_gates = copy.deepcopy(self.candidate.report["gates"])

    def populate_app(self, root):
        artifact = root / ".elide-production"
        artifact.mkdir(parents=True)
        (artifact / "Application.php").write_text("<?php // untouched production artifact\n")
        (root / "composer.lock").write_text('{"packages":[]}\n')
        compiler = root / "vendor/0x15f/elide/src/Compiler/Compiler.php"
        compiler.parent.mkdir(parents=True)
        compiler.write_text("<?php // synthetic installed identity file; never executed\n")

    def security_identity(self):
        artifact = self.candidate.app / ".elide-compat-production"
        artifact.mkdir()
        for name in ("Application.php", "ControllerDispatcher.php"):
            (artifact / name).write_text("<?php // synthetic owned generated file\n")
        return artifact, {"evidence": {"mode": "production", "php": "8.5.13", "framework": "13.46.0",
                                       "compiler": str(self.candidate.app / "vendor/0x15f/elide/src/Compiler/Compiler.php"), "artifact_dir": str(artifact),
                                       "classes": {"application": {"class": "Elide\\Generated\\Application", "generated": True, "file": str(artifact / "Application.php")},
                                                   "bound_dispatcher": {"class": "Elide\\Generated\\ControllerDispatcher", "generated": True, "file": str(artifact / "ControllerDispatcher.php")}}}}

    def test_extension_failure_preserves_the_completed_baseline_snapshot(self):
        with patch.object(extensions, "run_one", side_effect=ValueError("synthetic extension failure")):
            with self.assertRaisesRegex(ValueError, "synthetic extension failure"):
                extensions.run_extensions(self.candidate, ["security"])
        baseline = self.candidate.output / "baseline-report.json"
        frozen = json.loads(baseline.read_text())
        self.assertEqual(frozen["status"], "passed")
        self.assertEqual(frozen["gates"], self.baseline_gates)
        self.assertEqual(self.candidate.report["gates"], self.baseline_gates)
        entry = self.candidate.report["extensions"]["security"]
        self.assertEqual(entry["status"], "failed")
        self.assertTrue(entry["baseline_snapshot_unchanged"])
        self.assertTrue(entry["baseline_artifact_unchanged"])
        self.assertTrue(entry["dependency_lock_unchanged"])
        self.assertNotIn("diagnostic_pair", entry)

    def test_changed_baseline_production_artifact_cannot_pass_extension_gate(self):
        def mutate(candidate, name, entry):
            (candidate.app / ".elide-production/Application.php").write_text("<?php // changed by diagnostic extension\n")
        with patch.object(extensions, "run_one", side_effect=mutate):
            with self.assertRaises(ValueError):
                extensions.run_extensions(self.candidate, ["security"])
        self.assertFalse(self.candidate.report["extensions"]["security"]["baseline_artifact_unchanged"])
        self.assertEqual(self.candidate.report["extensions"]["security"]["status"], "failed")
        self.assertEqual(self.candidate.report["gates"], self.baseline_gates)

    def test_missing_baseline_file_keeps_original_extension_failure_and_terminal_report(self):
        def fail_after_delete(candidate, name, entry):
            (candidate.output / "baseline-report.json").unlink()
            raise ValueError("original extension failure must survive integrity check")
        with patch.object(extensions, "run_one", side_effect=fail_after_delete):
            with self.assertRaisesRegex(ValueError, "original extension failure must survive"):
                extensions.run_extensions(self.candidate, ["security"])
        terminal = json.loads((self.candidate.output / "report.json").read_text())
        entry = terminal["extensions"]["security"]
        self.assertEqual(entry["status"], "failed")
        self.assertIn("ended_at_utc", entry)
        self.assertFalse(entry["baseline_snapshot_unchanged"])
        self.assertEqual(terminal["gates"], self.baseline_gates)

    def test_extension_must_use_the_callers_owned_application(self):
        external = Path(self.temporary.name) / "unrelated-application"
        external.mkdir()
        self.populate_app(external)
        self.candidate.app = external
        with patch.object(extensions, "run_one") as execute:
            with self.assertRaises(ValueError):
                extensions.run_extensions(self.candidate, ["security"])
        execute.assert_not_called()
        self.assertFalse((self.candidate.output / "baseline-report.json").exists())

    def test_extension_copy_cannot_follow_a_symlink_outside_the_owned_app(self):
        external = Path(self.temporary.name) / "external-extension-directory"
        external.mkdir()
        (self.candidate.app / "elide-integration-extensions").symlink_to(external, target_is_directory=True)
        with patch.object(extensions.shutil, "copytree", side_effect=AssertionError("Ownership must reject before copying")):
            with self.assertRaises(ValueError):
                extensions.run_one(self.candidate, "security", {})

    def test_raw_extension_stdout_is_hash_addressed_not_published(self):
        secret = b'{"session_cookie":"RAW-EXTENSION-STDOUT-MUST-STAY-PRIVATE"}\n'
        fake = SimpleNamespace(returncode=0, communicate=lambda timeout: (secret, b"synthetic redacted stderr\n"))
        with patch.object(integration.subprocess, "Popen", return_value=fake):
            internal = self.candidate.command("extension-private-output", ["synthetic-command-not-executed"], private_stdout=True)
        self.assertEqual(internal.encode(), secret)
        raw = self.candidate.output / "private-logs/extension-private-output.stdout.log"
        public = self.candidate.output / "public-logs/extension-private-output.stdout.log"
        self.assertEqual(raw.read_bytes(), secret)
        marker = json.loads(public.read_text())
        self.assertTrue(marker["private_stdout_omitted"])
        self.assertEqual(marker["raw_sha256"], extensions.digest(raw))
        self.assertNotIn("RAW-EXTENSION-STDOUT", public.read_text())
        self.assertNotIn("RAW-EXTENSION-STDOUT", (self.candidate.output / "report.json").read_text())

    def test_valid_owned_installed_identity_is_accepted(self):
        artifact, row = self.security_identity()
        extensions.identity(self.candidate, "security", "production", row, artifact)

    def test_failed_helper_stdout_keeps_useful_path_redacted_diagnostics(self):
        output = ("PHP Fatal error in " + str(self.candidate.app / "probe.php") + "\n").encode()
        fake = SimpleNamespace(returncode=255, communicate=lambda timeout: (output, b""))
        with patch.object(integration.subprocess, "Popen", return_value=fake):
            with self.assertRaises(RuntimeError):
                self.candidate.command("extension-fatal", ["synthetic-not-executed"], private_stdout=True)
        public = (self.candidate.output / "public-logs/extension-fatal.stdout.log").read_text()
        self.assertIn("PHP Fatal error", public)
        self.assertIn("<APP>/probe.php", public)
        self.assertNotIn(str(self.candidate.app), public)

    def test_malformed_successful_stdout_is_published_with_correct_log_hash(self):
        output = ("unexpected prefix " + str(self.candidate.app / "probe.php") + "\n").encode()
        fake = SimpleNamespace(returncode=0, communicate=lambda timeout: (output, b""))
        with patch.object(integration.subprocess, "Popen", return_value=fake):
            with self.assertRaises(json.JSONDecodeError):
                self.candidate.php_script("extension-malformed", Path("synthetic-not-executed.php"), private_stdout=True)
        command = self.candidate.report["commands"][-1]
        public = self.candidate.output / command["logs"]["stdout"]["public_path"]
        self.assertTrue(command["structured_output_invalid"])
        self.assertIn("unexpected prefix <APP>/probe.php", public.read_text())
        self.assertEqual(command["logs"]["stdout"]["public_sha256"], extensions.digest(public))

    def test_wrong_package_runtime_or_generated_ownership_is_rejected(self):
        artifact, valid = self.security_identity()
        mutations = [
            ("compiler", str(self.candidate.source / "src/Compiler/Compiler.php")),
            ("php", "8.6.0"), ("framework", "12.77.0"),
            ("artifact_dir", str(self.candidate.app / ".elide-other")),
        ]
        for field, value in mutations:
            with self.subTest(field=field):
                row = copy.deepcopy(valid)
                row["evidence"][field] = value
                with self.assertRaises(ValueError):
                    extensions.identity(self.candidate, "security", "production", row, artifact)

    def test_nonexistent_generated_class_file_is_not_ownership_evidence(self):
        artifact, row = self.security_identity()
        row["evidence"]["classes"]["application"]["file"] = str(artifact / "NotActuallyGenerated.php")
        with self.assertRaises(ValueError):
            extensions.identity(self.candidate, "security", "production", row, artifact)

    def test_security_fallback_only_cannot_replace_accepted_controller_metadata(self):
        rows, instrument = security_reports()
        self.assertTrue(security.compare_modes(*rows, instrument)["behavior_equal"])
        for label in security.SUCCESS:
            rows[2]["evidence"]["snapshots"][label] = {"controller:fallback": 1}
        with self.assertRaises(ValueError):
            security.compare_modes(*rows, instrument)

    def test_events_jobs_fallback_only_cannot_replace_eligible_sdk_execution(self):
        rows, instrument = event_reports()
        self.assertTrue(events.compare_modes(*rows, instrument)["native_production_parity"])
        rows[2]["evidence"]["snapshots"] = {"events-eligible": {"events:native-fallback": 99}, "jobs-eligible": {"jobs:native-fallback": 99}}
        with self.assertRaises(ValueError):
            events.compare_modes(*rows, instrument)


if __name__ == "__main__":
    unittest.main()
