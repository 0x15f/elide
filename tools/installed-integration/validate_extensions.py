#!/usr/bin/env python3
"""Validate retained bounded extension results without running PHP or fixtures."""
from __future__ import annotations

import argparse
import hashlib
import json
from pathlib import Path

from validate_results import require, sha256, strict_counters, validate as validate_baseline, within

SECURITY_SELECTORS = {"controller:secure", "controller:submit", "controller:attributed", "controller:fallback"}
EVENT_SELECTORS = {"events:interfaces", "events:queue-policy", "jobs:traits"}
STATUS_COUNTS = {"200": 7, "401": 2, "403": 3, "404": 1, "422": 2}


def canonical(value) -> str:
    return hashlib.sha256(json.dumps(value, sort_keys=True, separators=(",", ":")).encode()).hexdigest()


def validate(root: Path, matrix: dict) -> dict:
    require(matrix.get("kind") == "installed-candidate-extensions", "Unknown extension matrix kind")
    linked = json.loads((root / "compatibility/map.json").read_text())["installed_extensions"]
    require(linked["status"] == "bounded_passed" and sha256(within(root, linked["matrix"])) == linked["sha256"], "Extension matrix link/hash changed")
    result = validate_baseline(root, matrix)
    verified_extensions = 0
    for row in matrix["pairs"]:
        report_path = within(root, row["report"])
        report = json.loads(report_path.read_text())
        require(all(type(command.get("exit_code")) is int and command["exit_code"] == 0 for command in report["commands"]), "Extension process outcomes must be actual zero integer exit codes")
        baseline_path = within(root, row["baseline_report"])
        require(sha256(baseline_path) == row["baseline_report_sha256"] == report["baseline_snapshot"]["sha256"], "Immutable baseline report hash changed")
        require(report["baseline_snapshot"]["file"] == baseline_path.name and report["baseline_snapshot"]["passed"] is True, "Baseline snapshot identity missing")
        baseline = json.loads(baseline_path.read_text())
        require(baseline.get("status") == "passed" and baseline["package_commit"] == matrix["source_commit"] and baseline["runs"] == report["runs"] and baseline["gates"] == report["gates"], "Baseline success/gates changed during follow-up")
        require(baseline["commands"] == report["commands"][:len(baseline["commands"])] and len(baseline["commands"]) < len(report["commands"]), "Extensions rewrote baseline command history")
        require(set(row["extensions"]) == set(report["extensions"]) and {"security", "events-jobs"} <= set(report["extensions"]) <= {"security", "events-jobs", "cached-boot"}, "Extension inventory changed")
        labels = {command["label"] for command in report["commands"]}
        for name in ("security", "events-jobs"):
            expected = {"extension-" + name + "-" + suffix for suffix in ("install", "probe-native", "prepare-production", "verify-production-before", "probe-production", "prepare-diagnostic", "instrument", "verify-production-after", "verify-diagnostic", "probe-diagnostic")}
            require(expected <= labels, "Extension lacks independent mode/normal-verification commands")
        if "cached-boot" in report["extensions"]:
            cached_expected = {"extension-cached-boot-" + suffix for suffix in ("install", "composer-local-package", "authoritative-autoload", "package-discover", "config-cache", "route-cache", "prepare-production", "prepare-lazy-production", "prepare-diagnostic", "instrument", "probe-native", "probe-production", "probe-lazy-production", "probe-diagnostic")}
            require(cached_expected <= labels, "Cached boot lacks independent cache/producer/probe commands")
        for command in report["commands"]:
            require(not command.get("structured_output_invalid", False), "Malformed structured output cannot pass")
            if command["label"].startswith("extension-"):
                log = command["logs"]["stdout"]
                marker = json.loads(within(report_path.parent, log["public_path"]).read_text())
                require(set(marker) == {"private_stdout_omitted", "bytes", "raw_sha256"} and marker["private_stdout_omitted"] is True
                        and type(marker["bytes"]) is int and marker["bytes"] >= 0 and marker["raw_sha256"] == log["raw_sha256"], "Successful extension transcripts were not kept private/hash-addressed")
        for name, entry in report["extensions"].items():
            declared = row["extensions"][name]
            require(entry["status"] == declared["status"] == "passed" and entry["integrity_errors"] == [], "Extension failed or has incomplete integrity evidence")
            for key in ("baseline_snapshot_unchanged", "baseline_artifact_unchanged", "dependency_lock_unchanged"):
                require(entry[key] is True and declared[key] is True, "Extension changed baseline artifact/evidence or lock")
            if name == "cached-boot":
                from validate_cached_boot import validate_cached_boot, validate_protocol
                validate_protocol(root, matrix["source_commit"], entry)
                validate_cached_boot(entry, declared)
                for observed in entry["observed_evidence"].values():
                    require(observed.get("php") == report["runtime_settings"]["php"]
                            and observed.get("framework", "").lstrip("v") == row["framework_version"], "Cached observed runtime/framework differs from matrix")
                verified_extensions += 1
                continue
            production, diagnostic = entry["production_pair"], entry["diagnostic_pair"]
            require(production["passed"] is True and diagnostic["passed"] is True and declared["production_parity"] is True and declared["diagnostic_parity"] is True, "Independent extension correctness gate missing")
            require(production["behavior_sha256"] == declared["production_behavior_sha256"], "Extension behavior digest mismatch")
            require(canonical(production["artifact_sha256"]) == declared["production_artifact_inventory_sha256"]
                    and canonical(diagnostic["original_artifact_sha256"]) == declared["diagnostic_original_inventory_sha256"]
                    and canonical(diagnostic["derived_artifact_sha256"]) == declared["diagnostic_derived_inventory_sha256"], "Extension artifact inventory digest mismatch")
            require(set(entry["identities"]) == {"native", "production", "diagnostic"}, "Independent extension process identities missing")
            for phase, identity in entry["identities"].items():
                mode = "instrumented" if name == "security" and phase == "diagnostic" else phase
                require(identity["mode"] == mode and identity["php"] == report["runtime_settings"]["php"] and identity["framework"].lstrip("v") == row["framework_version"]
                        and identity["installed_package"] is True and identity["owned_artifact"] is (phase != "native"), "Extension actual runtime/installed owner differs")
            instrument = diagnostic["instrumentation"]
            original, derived = diagnostic["original_artifact_sha256"], diagnostic["derived_artifact_sha256"]
            require(instrument["original_manifest_sha256"] == declared["original_manifest_sha256"] == original["manifest.json"], "Original diagnostic manifest mismatch")
            derived_manifest = instrument.get("derived_manifest_sha256", instrument.get("diagnostic_manifest_sha256"))
            require(derived_manifest == declared["derived_manifest_sha256"] == derived["manifest.json"] and set(original) == set(derived), "Derived diagnostic manifest/inventory mismatch")
            require(entry["diagnostic_preparation"] == {key: diagnostic[key] for key in ("instrumentation", "original_artifact_sha256", "derived_artifact_sha256")}, "Pre-comparator diagnostic evidence was not retained exactly")
            summary = diagnostic["summary"]
            require(canonical(summary) == canonical(declared["summary"]), "Extension summary differs from the actual report")
            if name == "security":
                injections = strict_counters(instrument["selectors"])
                counts = strict_counters(summary["diagnostic_counter_totals"])
                require(set(injections) == set(counts) == SECURITY_SELECTORS and all(count == 1 for count in injections.values()), "Controller diagnostic selector policy differs")
                require(counts == {"controller:secure": 2, "controller:submit": 2, "controller:attributed": 3, "controller:fallback": 1}, "Actual accepted controller/fallback counts changed")
                require(summary["status"] == "passed" and summary["behavior_equal"] is True and summary["controller_accepted_and_fallback_observed"] is True
                        and summary["counter_removal_ast_exact"] is True and summary["behavior_sha256"] == production["behavior_sha256"], "Security/controller behavior or reversible AST proof missing")
                require(type(summary["request_count"]) is int and summary["request_count"] == 15 and strict_counters(summary["status_counts"]) == STATUS_COUNTS
                        and type(summary["accepted_controller_requests"]) is int and summary["accepted_controller_requests"] == 7
                        and type(summary["denied_or_failed_requests"]) is int and summary["denied_or_failed_requests"] == 8, "Bounded security request/status oracle changed")
                require(instrument["diagnostic_only"] is True and instrument["normal_verification"] is True and instrument["counter_removed_ast_exact"] is True
                        and instrument["file"] == "ControllerDispatcher.php" and instrument["original_file_sha256"] == original["ControllerDispatcher.php"]
                        and instrument["derived_file_sha256"] == derived["ControllerDispatcher.php"], "Controller diagnostic integrity proof missing")
                changed = {"ControllerDispatcher.php"}
            else:
                injections = strict_counters(instrument["injections"])
                counts = strict_counters(summary["actual_selector_counts"])
                require(set(injections) == set(counts) == EVENT_SELECTORS and all(count == 1 for count in injections.values())
                        and counts == {"events:interfaces": 2, "events:queue-policy": 8, "jobs:traits": 4}, "Actual event/job branch policy or counts changed")
                require(summary["native_production_parity"] is True and summary["native_diagnostic_parity"] is True, "Event/job independent parity missing")
                changed = {"framework/Dispatcher.php", "framework/BusDispatcher.php"}
                require(set(instrument["files"]) == changed, "Unexpected event/job diagnostic files")
                for path, hashes in instrument["files"].items():
                    require(hashes["original"] == original[path] and hashes["diagnostic"] == derived[path], "Event/job original/derived file hash mismatch")
            require(all(original[path] == derived[path] for path in original if path not in changed | {"manifest.json"}), "Unreviewed diagnostic artifact changes")
            verified_extensions += 1
    return {"valid": True, "pairs": result["pairs"], "extensions": verified_extensions, "verified_public_logs": result["verified_public_logs"], "scope": "bounded installed extensions only"}


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--matrix", type=Path, default=Path(__file__).resolve().parents[2] / "compatibility/installed-extensions.json")
    args = parser.parse_args()
    root = Path(__file__).resolve().parents[2]
    print(json.dumps(validate(root, json.loads(args.matrix.read_text())), indent=2))


if __name__ == "__main__":
    main()
