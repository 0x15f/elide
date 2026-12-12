#!/usr/bin/env python3
"""Validate the bounded installed-application matrix against retained evidence."""
from __future__ import annotations

import argparse
import hashlib
import json
from pathlib import Path

SELECTORS = {
    "container": ("constructor:App\\ElideProbe\\Root", "di:fallback"),
    "methods": ("method:methodProbe", "method:fallback"),
    "graphs": ("graph:succeeded", "graph:fallback"),
    "facades": ("facade:value", "facade:fallback"),
    "pipelines": ("pipeline:handle", "pipeline:fallback"),
    "controllers": ("route:show", "route:fallback"),
}
PAIRS = {("8.5", "12.77.0"), ("8.5", "13.46.0"), ("8.6", "13.46.0")}
FEATURE_ALIASES = {"container": "di", "methods": "method", "graphs": "graphs", "facades": "facade", "pipelines": "pipeline", "controllers": "route"}
CHECK_NAMES = {
    "Reject misleading integration evidence (Python only)",
    "Lint helpers and fixture PHP stubs explicitly",
    "Check PHP helper formatting",
    "Verify installed archive and both independent parity gates",
}


def sha256(path: Path) -> str:
    return hashlib.sha256(path.read_bytes()).hexdigest()


def require(condition: bool, message: str) -> None:
    if not condition:
        raise ValueError(message)


def strict_counters(value) -> dict:
    if value == []:
        return {}
    require(isinstance(value, dict) and all(isinstance(key, str) and type(count) is int and count >= 0 for key, count in value.items()), "Counters must be nonnegative integers, never booleans or floats")
    return value


def within(root: Path, relative: str) -> Path:
    path = (root / relative).resolve()
    require(not Path(relative).is_absolute() and path.is_relative_to(root.resolve()), "Unsafe evidence path")
    require(path.is_file(), f"Missing evidence: {relative}")
    return path


def validate(root: Path, matrix: dict) -> dict:
    require(matrix.get("format") == 1 and matrix.get("status") == "bounded_passed", "Unknown installed matrix format/status")
    require(matrix.get("package_mode") == "pinned-candidate-archive" and matrix.get("official_published_elide_dist_exercised") is False, "Candidate/published distribution scope changed")
    linked = json.loads((root / "compatibility/map.json").read_text())["installed_application"]
    require(linked["status"] == "bounded_passed" and sha256(within(root, linked["matrix"])) == linked["sha256"], "Compatibility map matrix link changed")
    require({(row["php"], row["framework_version"]) for row in matrix["pairs"]} == PAIRS and len(matrix["pairs"]) == 3, "Installed matrix must cover exactly the supported three pairs")
    production_paths = {"composer.json"}
    for directory in ("src", "bin"):
        production_paths.update(str(path.relative_to(root)) for path in (root / directory).rglob("*") if path.is_file())
    verified_logs = 0
    for row in matrix["pairs"]:
        report_path = within(root, row["report"])
        require(sha256(report_path) == row["report_sha256"], "Installed report bytes changed")
        report = json.loads(report_path.read_text())
        ci = row["ci"]
        require(report.get("status") == "passed" and report.get("kind") == "installed-package-laravel-integration", "Installed report did not pass")
        require(report.get("package_commit") == matrix["source_commit"] == ci["head_sha"], "Installed exact source commit mismatch")
        require(ci["run_id"] == matrix["run_id"] and ci["run_url"] == matrix["run_url"] and ci["job_conclusion"] == "success", "Installed CI provenance mismatch")
        checks = {entry["name"]: entry["conclusion"] for entry in ci["checks"]}
        require(len(ci["checks"]) == 4 and set(checks) == CHECK_NAMES and all(value == "success" for value in checks.values()), "Installed CI prerequisite or functional step failed")
        require(report["requested_pair"] == {"php": row["php"], "framework": row["framework_version"]}, "Requested runtime pair mismatch")
        require(report["actual_php"] == row["actual_runtime"] and report["actual_php"].startswith(row["php"] + "."), "Actual runtime mismatch")
        require(report.get("package_distribution_mode") == matrix["package_mode"] and report.get("official_published_elide_dist_exercised") is False, "Report overstates published distribution coverage")
        require(report["dependencies"]["composer_lock_sha256"] == row["dependency_lock_sha256"] and report["dependencies"]["framework_source_reference"] == row["framework_source_revision"], "Dependency lock/framework source mismatch")
        require(report["dependencies"].get("installed_archive_files_verified") is True and report["package_archive"].get("root_vendor_used") is False, "Installed archive identity was not verified")
        require(report["scaffold"]["version"] == row["scaffold_version"] and report["scaffold"]["source"]["reference"] == row["scaffold_source_revision"], "Scaffold identity mismatch")
        inventory = report["package_archive"]["production_files_sha256"]
        canonical = hashlib.sha256(json.dumps(inventory, sort_keys=True, separators=(",", ":")).encode()).hexdigest()
        require(set(inventory) == production_paths and len(inventory) == row["production_inventory_count"] and canonical == row["production_inventory_sha256"], "Incomplete or changed production inventory")
        require(report["package_archive"]["sha256"] == row["package_archive_sha256"], "Archive digest mismatch")
        for path, digest in inventory.items():
            require(sha256(within(root, path)) == digest, f"Installed evidence used different production source: {path}")
        commands = report["commands"]
        require(commands and all(command.get("exit_code") == 0 and command.get("timed_out") is False for command in commands), "Incomplete or unsuccessful command evidence")
        labels = [command["label"] for command in commands]
        require(len(labels) == len(set(labels)) and {"probe-native", "prepare-production", "probe-production", "prepare-instrumented", "instrument", "verify-production", "verify-instrumented", "probe-instrumented"} <= set(labels), "Missing or duplicate command evidence")
        referenced_logs = set()
        for command in commands:
            for stream in ("stdout", "stderr"):
                log = command["logs"][stream]
                log_path = within(report_path.parent, log["public_path"])
                require(sha256(log_path) == log["public_sha256"], "Public command log hash mismatch")
                referenced_logs.add(log_path)
        actual_logs = {path.resolve() for path in (report_path.parent / "public-logs").iterdir() if path.is_file()}
        require(referenced_logs == actual_logs and len(actual_logs) == row["public_log_count"], "Public log inventory mismatch")
        verified_logs += len(actual_logs)
        runs = report["runs"]
        behavior = runs["native"]["behavior"]
        require(behavior == runs["production"]["behavior"] == runs["instrumented"]["behavior"], "Native/production/diagnostic behavior differs")
        statuses = [response[0] for response in behavior["responses"]]
        scopes = [entry[-1] for entry in behavior["trace"] if entry[0] == "controller"]
        require(statuses == row["response_statuses"] == [200, 422, 403, 500, 200] and scopes == row["scoped_ids"] == [1, 2, 3, 4, 5], "Failure/recovery or scope controls missing")
        require(row["production_parity"] is True and row["diagnostic_parity"] is True and all(report["gates"][gate]["passed"] is True for gate in ("production_pair", "diagnostic_pair")), "Independent production/diagnostic gate missing")
        for mode in ("native", "production", "instrumented"):
            evidence = runs[mode]["evidence"]
            require(evidence["mode"] == mode and evidence["php_version"] == report["runtime_settings"]["php"] and evidence["framework_version"].lstrip("v") == row["framework_version"], "Per-process runtime identity mismatch")
            require(evidence["installed_elide_file"] == "<APP>/vendor/0x15f/elide/src/Compiler/Compiler.php", "Development source substituted for installed package")
            for phase in ("eligible", "fallback"):
                hits = strict_counters(evidence["counters"][phase])
                if mode != "instrumented":
                    require(not hits, "Diagnostic counters contaminated correctness baseline")
        diagnostics = runs["instrumented"]["evidence"]
        eligible, fallback = strict_counters(diagnostics["counters"]["eligible"]), strict_counters(diagnostics["counters"]["fallback"])
        snapshots = diagnostics["snapshots"]
        for snapshot in snapshots.values():
            strict_counters(snapshot["integration"])
            strict_counters(snapshot["probe"])
        expected_policy = {FEATURE_ALIASES[feature]: {"eligible": [positive], "fallback": [negative]} for feature, (positive, negative) in SELECTORS.items()}
        instrumentation = report["instrumentation"]
        require(instrumentation["selectors"] == expected_policy, "Instrumenter selector policy differs from the reviewed six features")
        injections = strict_counters(instrumentation["injections"])
        required_keys = {key for pair in SELECTORS.values() for key in pair}
        constructor_keys = {"constructor:App\\ElideProbe\\" + name for name in ("Alpha", "AlternateRoot", "Beta", "GraphLeaf", "GraphRoot", "Leaf", "MethodTarget", "ProbeController", "ProbeFacade", "Root", "ScopedValue", "Stage")}
        require(required_keys <= set(injections) <= required_keys | constructor_keys and all(count > 0 for count in injections.values()), "Instrumenter injection keys do not prove reviewed branch sites")
        families = list(FEATURE_ALIASES.values())
        gate = report["gates"]["diagnostic_pair"]
        require(gate["positive_generated_paths"] == families and gate["guarded_fallback_paths"] == families, "Diagnostic feature families differ from the reviewed six features")
        merged = {}
        for phase in ("eligible", "http"):
            for key, count in strict_counters(snapshots[phase]["integration"]).items():
                merged[key] = merged.get(key, 0) + count
        require(eligible == merged and fallback == snapshots["dynamic-fallbacks"]["integration"], "Boot/mutation counters credited to eligible execution")
        require(set(row["feature_counters"]) == set(SELECTORS), "Feature selector inventory mismatch")
        for feature, (positive, negative) in SELECTORS.items():
            counts = row["feature_counters"][feature]
            require(type(counts["eligible_count"]) is int and type(counts["fallback_count"]) is int, "Matrix branch counts must be integers")
            require(counts == {"positive_selector": positive, "eligible_count": eligible.get(positive, 0), "fallback_selector": negative, "fallback_count": fallback.get(negative, 0)} and counts["eligible_count"] > 0 and counts["fallback_count"] > 0, "Missing actual specialized or fallback branch invocation")
        require(report["instrumentation"]["original_manifest_sha256"] == report["preparation"]["instrumented"]["manifest_sha256"], "Diagnostic original manifest identity mismatch")
        original = report["gates"]["production_pair"]["production_artifact_sha256"]
        require(original and original["manifest.json"] == report["preparation"]["production"]["manifest_sha256"], "Untouched production manifest evidence missing")
    return {"valid": True, "pairs": 3, "verified_public_logs": verified_logs, "scope": "bounded installed candidate application only"}


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--matrix", type=Path, default=Path(__file__).resolve().parents[2] / "compatibility/installed-integration.json")
    args = parser.parse_args()
    root = Path(__file__).resolve().parents[2]
    print(json.dumps(validate(root, json.loads(args.matrix.read_text())), indent=2))


if __name__ == "__main__":
    main()
