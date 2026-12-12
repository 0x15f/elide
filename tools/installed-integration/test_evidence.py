"""Evidence-boundary regression tests; Python only and no subprocesses.

These tests deliberately simulate an otherwise successful integration report
with missing or misleading evidence. They do not run PHP, Composer or Laravel.
"""
from __future__ import annotations

import importlib.util
from pathlib import Path
from types import SimpleNamespace
import tempfile
import unittest
from unittest.mock import patch


SPEC = importlib.util.spec_from_file_location("installed_integration_candidate", Path(__file__).with_name("run.py"))
if SPEC is None or SPEC.loader is None:
    raise RuntimeError("Cannot load the adjacent integration runner")
integration = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(integration)

POSITIVE = {
    "constructor:App\\ElideProbe\\Root": 2,
    "method:methodProbe": 1,
    "graph:succeeded": 1,
    "facade:value": 2,
    "pipeline:handle": 3,
    "route:show": 1,
}
FALLBACK = {"di:fallback": 1, "method:fallback": 1, "graph:fallback": 1,
            "facade:fallback": 1, "pipeline:fallback": 1, "route:fallback": 1}


def activation_report() -> dict:
    """A complete controlled report with independent eligible/fallback phases."""
    selectors = {
        "di": {"eligible": ["constructor:App\\ElideProbe\\Root"], "fallback": ["di:fallback"]},
        "method": {"eligible": ["method:methodProbe"], "fallback": ["method:fallback"]},
        "graphs": {"eligible": ["graph:succeeded"], "fallback": ["graph:fallback"]},
        "facade": {"eligible": ["facade:value"], "fallback": ["facade:fallback"]},
        "pipeline": {"eligible": ["pipeline:handle"], "fallback": ["pipeline:fallback"]},
        "route": {"eligible": ["route:show"], "fallback": ["route:fallback"]},
    }
    snapshots = {
        "eligible": {"integration": dict(POSITIVE), "probe": {}},
        "constructor-override-fallback": {"integration": {"di:fallback": 1}, "probe": {}},
        "method-rebound-fallback": {"integration": {"di:fallback": 1, "method:fallback": 1}, "probe": {}},
        "graph-fallback": {"integration": {"di:fallback": 1, "method:fallback": 1, "graph:fallback": 1}, "probe": {}},
        "dynamic-fallbacks": {"integration": dict(FALLBACK), "probe": {}},
        "http": {"integration": {}, "probe": {}},
        "mutated": {"integration": {}, "probe": {}},
    }
    return {
        "gates": {"production_pair": {"passed": True, "behavior_parity": True}},
        "instrumentation": {"selectors": selectors,
                            "injections": {key: 1 for key in list(POSITIVE) + list(FALLBACK)}},
        "runs": {"instrumented": {"behavior": {"statuses": [200, 422, 403, 500, 200]},
                                   "evidence": {"counters": {"eligible": dict(POSITIVE), "fallback": dict(FALLBACK)},
                                                "snapshots": snapshots}}},
    }


class EvidenceBoundaryTests(unittest.TestCase):
    def setUp(self):
        self.no_subprocess = patch.object(integration.subprocess, "Popen", side_effect=AssertionError("Evidence unit tests must never spawn processes"))
        self.no_subprocess.start()
        self.addCleanup(self.no_subprocess.stop)
        self.temporary = tempfile.TemporaryDirectory(prefix="installed-evidence-test-")
        self.addCleanup(self.temporary.cleanup)
        root = Path(self.temporary.name)
        self.candidate = object.__new__(integration.Candidate)
        self.candidate.app = root / "application"
        self.candidate.source = root / "package-checkout"
        self.candidate.args = SimpleNamespace(php_version="8.5", framework_version="13.46.0")
        self.candidate.report = activation_report()

    def valid_native_report(self):
        return {"behavior": {"statuses": [200, 422, 403, 500, 200]}, "evidence": {
            "mode": "native", "php_version": "8.5.13", "framework_version": "13.46.0",
            "installed_elide_file": str(self.candidate.app / "vendor/0x15f/elide/src/Compiler/Compiler.php"),
            "artifact_dir": None, "classes": {}, "counters": {"eligible": {}, "fallback": {}},
        }}

    def test_real_positive_and_fallback_evidence_is_accepted(self):
        self.candidate.validate_activation()
        self.assertTrue(self.candidate.report["gates"]["diagnostic_pair"]["passed"])

    def test_each_missing_positive_branch_is_rejected_despite_matching_behavior(self):
        for key in POSITIVE:
            with self.subTest(missing=key):
                self.candidate.report = activation_report()
                evidence = self.candidate.report["runs"]["instrumented"]["evidence"]
                evidence["counters"]["eligible"].pop(key)
                evidence["snapshots"]["eligible"]["integration"].pop(key)
                with self.assertRaisesRegex(ValueError, "No positive optimized invocation"):
                    self.candidate.validate_activation()
                self.assertNotIn("diagnostic_pair", self.candidate.report["gates"])

    def test_fallback_only_execution_cannot_be_promoted_to_optimized_coverage(self):
        evidence = self.candidate.report["runs"]["instrumented"]["evidence"]
        evidence["counters"]["eligible"] = dict(FALLBACK)
        evidence["snapshots"]["eligible"]["integration"] = dict(FALLBACK)
        with self.assertRaisesRegex(ValueError, "No positive optimized invocation"):
            self.candidate.validate_activation()

    def test_valid_installed_identity_is_accepted(self):
        self.candidate.validate_identity("native", self.valid_native_report())

    def test_development_checkout_cannot_substitute_for_installed_package(self):
        run = self.valid_native_report()
        run["evidence"]["installed_elide_file"] = str(self.candidate.source / "src/Compiler/Compiler.php")
        with self.assertRaisesRegex(ValueError, "bypassed the installed package"):
            self.candidate.validate_identity("native", run)

    def test_wrong_php_or_framework_runtime_is_rejected(self):
        for field, value in (("php_version", "8.6.0"), ("framework_version", "12.77.0")):
            with self.subTest(field=field):
                run = self.valid_native_report()
                run["evidence"][field] = value
                with self.assertRaises(ValueError):
                    self.candidate.validate_identity("native", run)

    def test_production_counter_contamination_is_rejected(self):
        run = self.valid_native_report()
        run["evidence"]["counters"]["eligible"] = {"constructor:App\\ElideProbe\\Root": 1}
        with self.assertRaisesRegex(ValueError, "Diagnostic counters contaminated"):
            self.candidate.validate_identity("native", run)

    def test_modified_production_bytes_are_rejected(self):
        artifact = Path(self.temporary.name) / "production"
        artifact.mkdir()
        file = artifact / "BuildsServices.php"
        file.write_text("<?php // original uninstrumented generated output\n")
        original = integration.artifact_snapshot(artifact)
        integration.validate_unchanged_production(artifact, original)
        file.write_text("<?php // diagnostic instrumentation leaked into production\n")
        with self.assertRaisesRegex(ValueError, "changed the production artifact"):
            integration.validate_unchanged_production(artifact, original)

    def test_omitted_archive_source_file_is_rejected(self):
        reviewed = {"composer.json", "bin/elide", "src/Compiler/Compiler.php", "src/Runtime/Artifact.php"}
        integration.validate_production_inventory(reviewed, reviewed)
        omitted = reviewed - {"src/Runtime/Artifact.php"}
        with self.assertRaisesRegex(ValueError, "production inventory differs"):
            integration.validate_production_inventory(omitted, reviewed)

    def test_protocol_inventory_excludes_bytecode_and_historical_results(self):
        protocol = Path(self.temporary.name) / "protocol"
        names = ["run.py", "test_evidence.py", "test_extensions.py", "instrument.php", "README.md",
                 "assertions-design.md", "instrumentation-spec.md",
                 "fixture/install.php", "fixture/prepare.php", "fixture/probe.php", "extension_runner.py", "cached_boot_runner.py", "validate_cached_boot.py", "test_cached_boot.py",
                 "fixture/app/Probe.php.stub"]
        for name in names + ["__pycache__/run.pyc", "results/report.json"]:
            path = protocol / name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_text("synthetic public test input")
        self.assertEqual(set(integration.protocol_snapshot(protocol)), set(names))

    def test_startup_or_mutation_credit_cannot_replace_eligible_phase_evidence(self):
        evidence = self.candidate.report["runs"]["instrumented"]["evidence"]
        evidence["snapshots"]["eligible"]["integration"] = {}
        evidence["snapshots"]["mutated"]["integration"] = dict(POSITIVE)
        with self.assertRaisesRegex(ValueError, "reviewed eligible/fallback phases"):
            self.candidate.validate_activation()


class LazyVisibilityBoundaryTests(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory()
        self.addCleanup(self.temporary.cleanup)
        self.candidate = object.__new__(integration.Candidate)
        self.candidate.app = Path(self.temporary.name)
        self.profile = {"runs": {}}
        for mode in ("lazy-production", "lazy-instrumented"):
            artifact = self.candidate.app / (".elide-" + mode)
            artifact.mkdir()
            for name in ("autoload.php", "ControllerDispatcher.php", "Application.php"):
                (artifact / name).write_text("<?php // synthetic " + name)
            observation = {
                "intrinsics": ["controllers.lazy"], "normal_verified": True,
                "after_activation": {"definitions": False, "dispatcher": False},
                "before_first_resolution": {"definitions": False, "dispatcher": False},
                "after_first_resolution": {"definitions": True, "dispatcher": True},
                "bound_class": "Elide\\Generated\\ControllerDispatcher",
                "first_dispatcher_file": str(artifact / "ControllerDispatcher.php"),
                "first_definitions_file": str(artifact / "ControllerDispatcher.php"),
                "autoload_sha256": integration.digest(artifact / "autoload.php"),
                "controller_sha256": integration.digest(artifact / "ControllerDispatcher.php"),
            }
            self.profile["runs"][mode] = {"evidence": {
                "controllers_lazy": observation,
                "classes": {"Elide\\Generated\\Application": {"generated": True, "file": str(artifact / "Application.php")}},
            }}

    def observation(self, mode="lazy-production"):
        return self.profile["runs"][mode]["evidence"]["controllers_lazy"]

    def test_actual_cold_and_owned_first_use_is_accepted(self):
        self.assertEqual(set(self.candidate.validate_lazy_visibility(self.profile)), {"lazy-production", "lazy-instrumented"})

    def test_one_eager_symbol_cannot_claim_lazy_activation(self):
        self.observation()["after_activation"]["definitions"] = True
        with self.assertRaisesRegex(ValueError, "remain cold"):
            self.candidate.validate_lazy_visibility(self.profile)

    def test_first_use_must_own_both_symbols_same_artifact(self):
        self.observation()["first_definitions_file"] = "/vendor/foreign.php"
        with self.assertRaisesRegex(ValueError, "own the original"):
            self.candidate.validate_lazy_visibility(self.profile)

    def test_sdk_dispatcher_is_not_generated_contract_proof(self):
        self.observation()["bound_class"] = "Illuminate\\Routing\\ControllerDispatcher"
        with self.assertRaisesRegex(ValueError, "resolve the generated"):
            self.candidate.validate_lazy_visibility(self.profile)

    def test_missing_intrinsic_and_source_drift_are_rejected(self):
        for field, value in (("intrinsics", []), ("autoload_sha256", "f" * 64), ("normal_verified", False)):
            with self.subTest(field=field):
                before = self.observation()[field]
                self.observation()[field] = value
                with self.assertRaises(ValueError):
                    self.candidate.validate_lazy_visibility(self.profile)
                self.observation()[field] = before

    def test_diagnostic_requires_its_own_cold_observation(self):
        self.observation("lazy-instrumented")["before_first_resolution"]["dispatcher"] = True
        with self.assertRaisesRegex(ValueError, "remain cold"):
            self.candidate.validate_lazy_visibility(self.profile)

    def test_numeric_values_cannot_stand_in_for_boolean_visibility(self):
        for phase, value in (("after_activation", 0), ("after_first_resolution", 1)):
            with self.subTest(phase=phase):
                previous = self.observation()[phase]["definitions"]
                self.observation()[phase]["definitions"] = value
                with self.assertRaises(ValueError):
                    self.candidate.validate_lazy_visibility(self.profile)
                self.observation()[phase]["definitions"] = previous

    def test_diagnostic_preparation_cannot_mutate_lazy_production(self):
        for mode in ("production", "instrumented"):
            directory = self.candidate.app / (".elide-" + mode)
            directory.mkdir()
            (directory / "manifest.json").write_text("baseline")
        self.candidate.fixture = Path(__file__).with_name("fixture")
        self.candidate.report = {"gates": {}, "preparation": {"production": {"intrinsics": []}}}
        def php_script(label, *args):
            if label == "prepare-lazy-instrumented":
                (self.candidate.app / ".elide-lazy-production/Application.php").write_text("contaminated by diagnostic preparation")
            return {"intrinsics": ["controllers.lazy"]}
        with patch.object(self.candidate, "save"), patch.object(self.candidate, "validate_identity"), patch.object(self.candidate, "php_script", side_effect=php_script):
            with self.assertRaisesRegex(ValueError, "changed the production artifact"):
                self.candidate.controllers_lazy_probes()

    def test_native_application_cannot_stand_in_for_generated_owner(self):
        self.profile["runs"]["lazy-production"]["evidence"]["classes"] = {}
        with self.assertRaisesRegex(ValueError, "actual application"):
            self.candidate.validate_lazy_visibility(self.profile)


if __name__ == "__main__":
    unittest.main()
