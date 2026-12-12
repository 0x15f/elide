#!/usr/bin/env python3
"""Strict release gate: historical success never substitutes for current source proof."""
from __future__ import annotations

import argparse
import hashlib
import zlib
import json
import importlib.util
import re
import xml.etree.ElementTree as ET
from pathlib import Path
import sys

from evidence_source import compiler_header, source_inventory
from validate_extensions import validate as validate_installed
from validate_results import FEATURE_ALIASES, SELECTORS, require, sha256, strict_counters, within

RUNTIME_JOBS = {"PHP 8.5 / Laravel 12", "PHP 8.5 / Laravel 13", "PHP 8.6 / Laravel 13"}
UPSTREAM_PAIRS = {("8.5", "12"), ("8.5", "13"), ("8.6", "13")}


def current_inventory(root: Path) -> dict:
    paths = [root / "composer.json"]
    for directory in ("src", "bin"):
        paths.extend(path for path in (root / directory).rglob("*") if path.is_file())
    require(not any(path.is_symlink() for path in paths) and not any(path.is_symlink() for directory in ("src", "bin") for path in (root / directory).rglob("*")), "Production inventory contains a symlink")
    return {str(path.relative_to(root)): sha256(path) for path in paths}


def exact_source(root: Path, commit: str, expected: dict, label: str) -> None:
    recorded = source_inventory(root, commit)
    changed = sorted(path for path in set(recorded) | set(expected) if recorded.get(path) != expected.get(path))
    require(not changed, label + " is stale for current production files: " + ", ".join(changed))


def read_proof(root: Path, descriptor: dict) -> dict:
    path = within(root, descriptor["evidence"])
    require(sha256(path) == descriptor["sha256"], "Current proof evidence digest changed")
    return json.loads(path.read_text())


def repository_ci(ci: dict, source_commit: str) -> None:
    require(ci.get("head_sha") == source_commit and ci.get("conclusion") == "success"
            and ci.get("status") == "completed" and ci.get("path") == ".github/workflows/tests.yml"
            and ci.get("event") in ("push", "workflow_dispatch")
            and ci.get("repository", {}).get("full_name") == "0x15f/elide"
            and ci.get("head_repository", {}).get("full_name") == "0x15f/elide",
            "Repository CI workflow/repository/event/source provenance mismatch")


def retained_bytes(root: Path, descriptor: dict) -> bytes:
    path = within(root, descriptor["evidence"])
    require(descriptor.get("compression") in ("none", "gzip"), "Unknown retained evidence compression")
    maximum = 64 * 1024 * 1024
    for name in ("size_bytes", "original_size_bytes"):
        require(type(descriptor.get(name)) is int and 0 <= descriptor[name] <= maximum, "Retained evidence size must be a bounded nonnegative integer")
    require(path.stat().st_size == descriptor["size_bytes"] and sha256(path) == descriptor["sha256"], "Retained upstream artifact digest or size changed")
    data = path.read_bytes()
    if descriptor["compression"] == "gzip":
        try:
            decoder = zlib.decompressobj(wbits=31)
            data = decoder.decompress(data, descriptor["original_size_bytes"] + 1)
            require(decoder.eof and not decoder.unused_data and not decoder.unconsumed_tail, "Truncated, oversized or trailing-member gzip evidence")
        except zlib.error as error:
            raise ValueError("Corrupt or truncated retained gzip evidence") from error
    require(len(data) == descriptor["original_size_bytes"] and hashlib.sha256(data).hexdigest() == descriptor["original_sha256"], "Retained original evidence digest or size changed")
    return data


def upstream_evidence(root: Path, row: dict, summary: dict) -> None:
    """Reconstruct complete case evidence from retained original CI artifact bytes."""
    retained = row.get("retained_evidence", {})
    require(isinstance(retained, dict) and "results.json" in retained, "Current upstream proof requires retained original results, JUnit, activation and process logs")
    require(len(retained) <= 256 and all(type(value.get("original_size_bytes")) is int and value["original_size_bytes"] >= 0 for value in retained.values())
            and sum(value["original_size_bytes"] for value in retained.values()) <= 256 * 1024 * 1024, "Retained upstream report exceeds total size bound")
    files = {}
    for name, descriptor in retained.items():
        require(not Path(name).is_absolute() and ".." not in Path(name).parts, "Unsafe upstream artifact member")
        files[name] = retained_bytes(root, descriptor)
    require(sum(map(len, files.values())) <= 256 * 1024 * 1024, "Retained upstream report exceeds total size bound")
    require(hashlib.sha256(files["results.json"]).hexdigest() == summary["raw_results_sha256"], "Upstream raw report identity changed")
    raw = json.loads(files["results.json"])
    require(all(raw.get(key) == summary.get(key) for key in ("elide_commit", "upstream_commit", "php", "scope", "instrumented", "artifact_manifest_sha256", "elide_source_sha256")), "Upstream original/public identity differs")
    suites = {"full"} if row["scope"] == "full" else {"container", "pipeline", "routing", "validation", "support"}
    require(len(raw.get("runs", [])) == 2 * len(suites), "Upstream suite inventory is incomplete")
    for mode in ("native", "elide"):
        require({run["suite"] for run in raw["runs"] if run["mode"] == mode} == suites, "Upstream suite inventory is incomplete")
    summaries = {(run["suite"], run["mode"]): run for run in summary["runs"]}
    for run in raw["runs"]:
        exported = summaries[(run["suite"], run["mode"])]
        for key in ("stdout", "stderr", "junit", "activation_path"):
            name = run[key]
            require(name in files and hashlib.sha256(files[name]).hexdigest() == exported["raw_evidence_sha256"][key], "Missing or changed upstream process/JUnit/activation evidence")
        require(run["exit_code"] == exported["exit_code"] and run["timed_out"] is exported["timed_out"], "Upstream terminal process evidence differs")
        tree = ET.ElementTree(ET.fromstring(files[run["junit"]]))
        total = tree.getroot().find("testsuite")
        require(total is not None, "Upstream JUnit aggregate missing")
        aggregate = {key: int(total.get(key, "0")) for key in ("tests", "assertions", "errors", "failures", "skipped")}
        require(aggregate == exported["junit_aggregate"], "Upstream retained JUnit aggregate differs")
        run["junit_aggregate"] = aggregate
        run["whole_class_skips"] = [suite.attrib for suite in tree.findall(".//testsuite") if int(suite.get("skipped", "0")) and not suite.findall(".//testcase")]
        run["case_results"] = [{"id": case.get("classname", "") + "::" + case.get("name", ""),
            "outcome": next((tag for tag in ("error", "failure", "skipped") if case.find(tag) is not None), "passed"),
            "details": [{"kind": child.tag, "type": child.get("type"), "message": child.get("message"), "text": child.text} for child in case if child.tag in ("error", "failure", "skipped")]}
            for case in tree.findall(".//testcase")]
        ids_hash = hashlib.sha256(("\n".join(sorted(case["id"] for case in run["case_results"])) + "\n").encode()).hexdigest()
        require(ids_hash == exported["test_ids_sha256"], "Upstream retained case IDs differ")
        run["activation"] = json.loads(files[run["activation_path"]])
        warnings = re.findall(r"Warnings: (\d+)", files[run["stdout"]].decode("utf-8"))
        run["phpunit_reported_warnings"] = int(warnings[-1]) if warnings else 0
    spec = importlib.util.spec_from_file_location("upstream_comparator", root / "tools/upstream-tests/comparator.py")
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    recomputed = module.evaluate(raw)
    require(recomputed["differential_passed"] is True, "Recomputed upstream differential evidence failed: " + "; ".join(recomputed["reasons"]))


def lazy_gate(result: dict) -> None:
    gate = result.get("gates", {}).get("controllers_lazy", {})
    require(gate.get("passed") is True and gate.get("status") == "passed" and gate.get("intrinsic") == "controllers.lazy", "Current installed proof lacks a passing controllers.lazy gate")
    require(all(gate.get(key) is True for key in ("independent_native", "full_controller_source_unchanged", "baseline_artifacts_unchanged", "normal_verified")), "Lazy gate lacks independent native, full-source or verification proof")
    require(all(gate.get("production_pair", {}).get(key) is True for key in ("passed", "behavior_parity", "untouched_artifact")), "Lazy untouched production parity missing")
    families = list(FEATURE_ALIASES.values())
    diagnostic = gate.get("diagnostic_pair", {})
    require(diagnostic.get("passed") is True and diagnostic.get("behavior_parity") is True
            and diagnostic.get("positive_generated_paths") == families and diagnostic.get("guarded_fallback_paths") == families, "Lazy diagnostic feature coverage was narrowed")
    positive, fallback = strict_counters(gate["positive_counts"]), strict_counters(gate["fallback_counts"])
    require(all(positive.get(yes, 0) > 0 and fallback.get(no, 0) > 0 for yes, no in SELECTORS.values()), "Lazy requires actual new positive and fallback branch counts")
    profile = result.get("controllers_lazy", {})
    runs = profile.get("runs", {})
    require(set(runs) == {"native", "lazy-production", "lazy-instrumented"}, "Lazy independent mode transcripts missing")
    require(runs["native"]["behavior"] == result["runs"]["native"]["behavior"] == runs["lazy-production"]["behavior"] == runs["lazy-instrumented"]["behavior"], "Lazy native/production/diagnostic behavior differs")
    required_commands = {"lazy-probe-native", "prepare-lazy-production", "prepare-lazy-instrumented", "lazy-instrument", "verify-lazy-production", "verify-lazy-instrumented", "probe-lazy-production", "probe-lazy-instrumented"}
    for label in required_commands:
        commands = [command for command in result.get("commands", []) if command.get("label") == label]
        require(len(commands) == 1 and type(commands[0].get("exit_code")) is int and commands[0]["exit_code"] == 0 and commands[0].get("timed_out") is False, "Missing successful lazy process evidence: " + label)
    pair = result["requested_pair"]
    for mode, run in runs.items():
        evidence = run["evidence"]
        require(evidence.get("mode") == mode and evidence.get("php_version", "").startswith(pair["php"] + ".")
                and evidence.get("framework_version", "").lstrip("v") == pair["framework"]
                and evidence.get("installed_elide_file") == "<APP>/vendor/0x15f/elide/src/Compiler/Compiler.php", "Lazy runtime or installed package identity mismatch")
        for phase in ("eligible", "fallback"):
            counts = strict_counters(evidence["counters"][phase])
            if mode != "lazy-instrumented":
                require(not any(counts.values()), "Lazy native/production counters are contaminated")
        if mode != "native":
            artifact = "<APP>/.elide-" + mode
            require(evidence.get("artifact_dir") == artifact, "Lazy artifact path mismatch")
            classes = {name.replace("\\\\", "\\"): value for name, value in evidence.get("classes", {}).items()}
            owners = {"Elide\\Generated\\Application": "Application.php", "Illuminate\\Pipeline\\Pipeline": "framework/Pipeline.php", "Illuminate\\Support\\Facades\\Facade": "framework/Facade.php", "Elide\\Generated\\ControllerDispatcher": "ControllerDispatcher.php"}
            for name, filename in owners.items():
                require(classes.get(name, {}).get("generated") is True and classes[name].get("file") == artifact + "/" + filename, "Lazy generated class ownership mismatch: " + name)
    require(profile.get("baseline_artifacts_unchanged") is True, "Lazy profile changed the baseline artifacts")
    require(gate["production_artifact_sha256"]["ControllerDispatcher.php"] == result["gates"]["production_pair"]["production_artifact_sha256"]["ControllerDispatcher.php"], "Lazy changed the full generated controller source")
    require(set(gate["visibility"]) == {"lazy-production", "lazy-instrumented"}, "Lazy visibility modes missing")
    for mode, observation in gate["visibility"].items():
        for phase in ("after_activation", "before_first_resolution"):
            require(set(observation[phase]) == {"definitions", "dispatcher"} and all(value is False for value in observation[phase].values()), "Lazy generated declarations were not cold")
        require(set(observation["after_first_resolution"]) == {"definitions", "dispatcher"} and all(value is True for value in observation["after_first_resolution"].values()), "Lazy first resolution did not load both declarations")
        expected = "<APP>/.elide-" + mode + "/ControllerDispatcher.php"
        require(observation["first_dispatcher_file"] == observation["first_definitions_file"] == expected
                and observation["bound_class"] == "Elide\\Generated\\ControllerDispatcher"
                and observation["application_class"] == "Elide\\Generated\\Application"
                and observation["application_file"] == "<APP>/.elide-" + mode + "/Application.php"
                and "controllers.lazy" in observation["intrinsics"] and observation["normal_verified"] is True, "Lazy first-use/application ownership or verification missing")
        require(runs[mode]["evidence"]["controllers_lazy"] == {key: value for key, value in observation.items() if key not in ("application_class", "application_file")}, "Lazy visibility was not derived from the actual mode output")
    require(strict_counters(runs["lazy-instrumented"]["evidence"]["counters"]["eligible"]) == positive
            and strict_counters(runs["lazy-instrumented"]["evidence"]["counters"]["fallback"]) == fallback, "Lazy counters reused different execution evidence")


def installed_features(root: Path, pointer: dict) -> list:
    features = pointer.get("required_installed_features", [])
    require(features in (["controllers.lazy"], ["controllers.lazy", "cached-boot"]), "Current proof policy must include explicit reviewed installed features")
    feature_map = json.loads((root / "compatibility/map.json").read_text())
    if any(row.get("id") == "cached-boot-providers" and any(value.startswith("exercised_") for value in row.get("coverage", [])) for row in feature_map.get("features", [])):
        require(features == ["controllers.lazy", "cached-boot"], "Current cached-boot feature claim requires its installed gate")
    return features


def cached_boot_gate(result: dict, declared: dict) -> None:
    from validate_cached_boot import validate_cached_boot
    entry = result.get("extensions", {}).get("cached-boot", {})
    require(entry.get("status") == "passed" and declared.get("status") == "passed", "Current installed proof lacks passing cached-boot evidence")
    validate_cached_boot(entry, declared)
    for observed in entry["observed_evidence"].values():
        require(observed.get("php") == result["runtime_settings"]["php"]
                and observed.get("framework", "").lstrip("v") == result["requested_pair"]["framework"], "Cached actual runtime/framework differs from the current installed matrix")


def validate(root: Path, pointer: dict) -> dict:
    require(pointer.get("format") == 1 and pointer.get("status") == "current", "CURRENT production proof is STALE; fresh repository, installed and upstream proofs must be imported before release")
    linked = json.loads((root / "compatibility/map.json").read_text())["current_proof"]
    require(linked["matrix"] == "compatibility/current-proof.json", "Current proof must use the fixed public pointer path")
    pointer_path = within(root, linked["matrix"])
    require(json.loads(pointer_path.read_text()) == pointer and linked["status"] == "current" and sha256(pointer_path) == linked["sha256"], "Current proof pointer/link is stale or changed")
    require(pointer.get("required_runtime_pairs") == [{"php": "8.5", "laravel": "12"}, {"php": "8.5", "laravel": "13"}, {"php": "8.6", "laravel": "13"}], "Current proof runtime policy was narrowed")
    proofs = pointer["proofs"]
    require(set(proofs) == {"repository_ci", "installed_extensions", "upstream"} and all(isinstance(value, dict) for value in proofs.values()), "Current proof must include all three independent evidence producers")
    actual = current_inventory(root)
    for name, proof in proofs.items():
        exact_source(root, proof["source_commit"], actual, name)

    repository = proofs["repository_ci"]
    ci = read_proof(root, repository)
    repository_ci(ci, repository["source_commit"])
    for name in RUNTIME_JOBS:
        jobs = [job for job in ci.get("jobs", []) if job.get("name") == name]
        require(len(jobs) == 1 and jobs[0].get("conclusion") == "success", "Missing successful current repository runtime job: " + name)

    installed = proofs["installed_extensions"]
    installed_matrix = read_proof(root, installed)
    require(installed_matrix["source_commit"] == installed["source_commit"], "Installed current proof source mismatch")
    validate_installed(root, installed_matrix)
    required_features = installed_features(root, pointer)
    for row in installed_matrix["pairs"]:
        result = json.loads(within(root, row["report"]).read_text())
        for feature in required_features:
            if feature == "controllers.lazy":
                lazy_gate(result)
            elif feature == "cached-boot":
                cached_boot_gate(result, row.get("extensions", {}).get("cached-boot", {}))

    upstream = proofs["upstream"]
    reports = upstream["reports"]
    expected = {(php, laravel, scope, instrumented) for php, laravel in UPSTREAM_PAIRS for scope, instrumented in (("full", True), ("selected", False))}
    declared = {(row["php"], row["laravel"], row["scope"], row["instrumented"]) for row in reports}
    require(len(reports) == 6 and declared == expected, "Current upstream proof requires full and production-selected reports for all three pairs")
    for row in reports:
        result = read_proof(root, row)
        require(result["elide_commit"] == upstream["source_commit"] and result["scope"] == row["scope"] and result["instrumented"] is row["instrumented"]
                and result["php"].startswith(row["php"] + ".") and result["upstream_tracked_diff"] == [], "Upstream current source/runtime identity mismatch")
        recorded = {path: digest for path, digest in source_inventory(root, result["elide_commit"]).items() if path.startswith("src/") and path.endswith(".php")}
        require(result["elide_source_sha256"] == recorded, "Current upstream proof omitted or changed source files")
        provenance = result["ci_provenance"]
        require(provenance["head_sha"] == upstream["source_commit"] and provenance["job_conclusion"] == "success"
                and provenance["framework_version"].split(".")[0] == row["laravel"], "Current upstream CI provenance mismatch")
        upstream_evidence(root, row, result)
        require(result["regression_gate"]["differential_passed"] is True, "Current upstream differential gate failed")
        native = {run["suite"]: run for run in result["runs"] if run["mode"] == "native"}
        generated = {run["suite"]: run for run in result["runs"] if run["mode"] == "elide"}
        require(native and set(native) == set(generated) and len(result["runs"]) == 2 * len(native), "Incomplete current upstream mode evidence")
        for suite, baseline in native.items():
            overlay = generated[suite]
            comparison = overlay["comparison_to_native"]
            require(all(comparison.get(name) is True for name in ("same_test_ids", "same_outcomes_for_every_test_id", "complete_process_evidence", "same_aggregate_counts_except_assertions", "same_whole_class_skip_names_and_counts"))
                    and comparison["new_failure_or_error_ids"] == [] and comparison["shared_failure_semantic_differences"] == []
                    and baseline["test_ids_sha256"] == overlay["test_ids_sha256"] and overlay["activation"]["artifact_activated"] is True,
                    "Current upstream introduced a regression or lacks complete identity/activation evidence")
            require(baseline["timed_out"] is False and overlay["timed_out"] is False, "Timed-out current upstream proof")
    inventory_digest = hashlib.sha256(json.dumps(actual, sort_keys=True, separators=(",", ":")).encode()).hexdigest()
    return {"valid": True, "status": "current", "production_files": len(actual), "production_inventory_sha256": inventory_digest,
            "compiler": compiler_header(root, installed["source_commit"]), "runtime_pairs": 3,
            "scope": "Current source matches independent bounded repository/installed/upstream proofs; native skips/failures remain recorded"}


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--repo", type=Path, default=Path(__file__).resolve().parents[2])
    args = parser.parse_args()
    root = args.repo.resolve()
    try:
        pointer = json.loads((root / "compatibility/current-proof.json").read_text())
        print(json.dumps(validate(root, pointer), indent=2))
    except (OSError, ValueError, KeyError) as error:
        print("CURRENT proof gate blocked: " + str(error), file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
