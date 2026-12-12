"""Opt-in follow-up gates using the baseline consumer's owned app and logger."""
from __future__ import annotations

import datetime as dt
import hashlib
import importlib.util
import json
from pathlib import Path
import shutil

POLICY = {
    "cached-boot": {"schema": "cached_boot_providers_v1"},
    "security": {"diagnostic": "instrumented", "prefix": ".elide-compat-"},
    "events-jobs": {"diagnostic": "diagnostic", "prefix": ".elide-ej-"},
}


def digest(path: Path) -> str:
    return hashlib.sha256(path.read_bytes()).hexdigest()


def snapshot(directory: Path) -> dict[str, str]:
    if not directory.is_dir():
        raise ValueError("Expected owned artifact directory is absent")
    return {str(path.relative_to(directory)): digest(path) for path in directory.rglob("*") if path.is_file()}


def require(condition: bool, message: str) -> None:
    if not condition:
        raise ValueError(message)


def owned_application(candidate) -> None:
    require(candidate.app == candidate.output / "application" and candidate.app.is_dir() and not candidate.app.is_symlink()
            and candidate.app.parent.resolve() == candidate.output.resolve(), "Extensions require the baseline consumer's actual owned application")


def integrity(candidate, baseline: Path, baseline_hash: str, baseline_artifact: Path, baseline_files: dict, lock_hash: str) -> dict:
    checks = {
        "baseline_snapshot_unchanged": lambda: digest(baseline) == baseline_hash,
        "baseline_artifact_unchanged": lambda: snapshot(baseline_artifact) == baseline_files,
        "dependency_lock_unchanged": lambda: digest(candidate.app / "composer.lock") == lock_hash,
    }
    results = {"integrity_errors": []}
    for name, check in checks.items():
        try:
            results[name] = check()
        except (OSError, ValueError) as error:
            results[name] = False
            results["integrity_errors"].append({"check": name, "type": type(error).__name__, "message": str(error)})
    return results


def identity(candidate, name: str, mode: str, row: dict, artifact: Path | None) -> dict:
    evidence = row.get("evidence", {})
    require(evidence.get("mode") == mode and evidence.get("php", "").startswith(candidate.args.php_version + "."), "Extension actual PHP/mode mismatch")
    require(evidence.get("framework", "").lstrip("v") == candidate.args.framework_version, "Extension framework version mismatch")
    compiler = Path(evidence.get("compiler") or evidence.get("compiler_file") or "")
    require(compiler.resolve().is_relative_to((candidate.app / "vendor/0x15f/elide").resolve()) and compiler.is_file(), "Extension bypassed the installed package")
    if artifact is not None:
        require(Path(evidence.get("artifact_dir", "")).resolve() == artifact.resolve(), "Extension used a different artifact directory")
        if name == "security":
            for role, expected in (("application", "Elide\\Generated\\Application"), ("bound_dispatcher", "Elide\\Generated\\ControllerDispatcher")):
                entry = evidence.get("classes", {}).get(role, {})
                file = Path(entry.get("file", ""))
                require(entry.get("class") == expected and entry.get("generated") is True and file.is_file() and file.resolve().is_relative_to(artifact.resolve()), "Security extension generated application/dispatcher inactive")
        else:
            for expected in ("Elide\\Generated\\Application", "Illuminate\\Events\\Dispatcher", "Illuminate\\Bus\\Dispatcher"):
                file = evidence.get("classes", {}).get(expected, "")
                require(Path(file).is_file() and Path(file).resolve().is_relative_to(artifact.resolve()), "Events/jobs extension generated application/SDK overlay inactive")
    return {"mode": mode, "php": evidence["php"], "framework": evidence["framework"], "installed_package": True, "owned_artifact": artifact is not None}


def instrumentation_proof(name: str, report: dict, original: dict, derived: dict) -> None:
    require(report.get("original_manifest_sha256") == original.get("manifest.json"), "Extension original diagnostic manifest mismatch")
    if name == "security":
        changed = {report.get("file")}
        require(changed == {"ControllerDispatcher.php"} and report.get("counter_removed_ast_exact") is True and report.get("normal_verification") is True, "Security instrumentation did not prove reversible diagnostic changes")
        require(report.get("original_file_sha256") == original["ControllerDispatcher.php"] and report.get("derived_file_sha256") == derived["ControllerDispatcher.php"], "Security original/derived controller hashes differ")
        manifest = report.get("derived_manifest_sha256")
    else:
        files = report.get("files", {})
        changed = set(files)
        require(changed == {"framework/Dispatcher.php", "framework/BusDispatcher.php"}, "Events/jobs instrumentation changed unexpected files")
        for file, hashes in files.items():
            require(hashes.get("original") == original.get(file) and hashes.get("diagnostic") == derived.get(file), "Events/jobs original/derived hashes differ")
        manifest = report.get("diagnostic_manifest_sha256")
    require(manifest == derived.get("manifest.json") and set(original) == set(derived), "Extension derived manifest/inventory differs")
    require(all(original[path] == derived[path] for path in original if path not in changed | {"manifest.json"}), "Instrumentation modified an unreviewed artifact")


def run_one(candidate, name: str, entry: dict) -> None:
    owned_application(candidate)
    if name == "cached-boot":
        from cached_boot_runner import run_cached_boot
        run_cached_boot(candidate, entry)
        return
    policy = POLICY[name]
    source = Path(__file__).parent / "extensions" / name
    copied = candidate.app / "elide-integration-extensions" / name
    require(not source.is_symlink() and not any(path.is_symlink() for path in source.rglob("*")), "Extension protocol cannot contain symlinks")
    require(not copied.parent.is_symlink() and not copied.exists() and not copied.is_symlink(), "Extension copy target must be new and owned by the consumer")
    copied.parent.mkdir(exist_ok=True)
    shutil.copytree(source, copied)
    entry["protocol_sha256"] = {str(path.relative_to(source)): digest(path) for path in source.rglob("*") if path.is_file() and (path.name.endswith((".php", ".php.stub", ".py", ".md")))}
    entry["shared_runner_sha256"] = digest(Path(__file__))
    prefix = "extension-" + name + "-"

    def script(label: str, file: str, *arguments: str) -> dict:
        return candidate.php_script(prefix + label, copied / file, str(candidate.app), *arguments, private_stdout=True)

    def verify(label: str, artifact: Path) -> None:
        code = "require $argv[1].'/vendor/autoload.php'; echo json_encode(\\Elide\\Runtime\\Artifact::verify($argv[2], autoloadFramework:false),JSON_THROW_ON_ERROR);"
        candidate.command(prefix + "verify-" + label, [candidate.php, "-r", code, str(candidate.app), str(artifact)], candidate.app, private_stdout=True)

    script("install", "install.php")
    native = script("probe-native", "probe.php", "native")
    entry["identities"] = {"native": identity(candidate, name, "native", native, None)}
    production = candidate.app / (policy["prefix"] + "production")
    script("prepare-production", "prepare.php", "production")
    verify("production-before", production)
    original_production = snapshot(production)
    produced = script("probe-production", "probe.php", "production")
    entry["identities"]["production"] = identity(candidate, name, "production", produced, production)
    require(native["behavior"] == produced["behavior"], "Extension untouched production behavior differs from native")
    require(snapshot(production) == original_production, "Extension production probe changed its artifact")
    entry["production_pair"] = {"passed": True, "behavior_sha256": hashlib.sha256(json.dumps(native["behavior"], sort_keys=True, separators=(",", ":")).encode()).hexdigest(), "artifact_sha256": original_production}
    candidate.save()
    diagnostic_mode = policy["diagnostic"]
    diagnostic = candidate.app / (policy["prefix"] + diagnostic_mode)
    script("prepare-diagnostic", "prepare.php", diagnostic_mode)
    original_diagnostic = snapshot(diagnostic)
    instrumentation = script("instrument", "instrument.php")
    derived_diagnostic = snapshot(diagnostic)
    instrumentation_proof(name, instrumentation, original_diagnostic, derived_diagnostic)
    verify("production-after", production)
    verify("diagnostic", diagnostic)
    require(snapshot(production) == original_production, "Extension diagnostic work changed production artifacts")
    observed = script("probe-diagnostic", "probe.php", diagnostic_mode)
    entry["identities"]["diagnostic"] = identity(candidate, name, diagnostic_mode, observed, diagnostic)
    require(native["behavior"] == observed["behavior"], "Extension diagnostic behavior differs from native")
    require(snapshot(diagnostic) == derived_diagnostic and snapshot(production) == original_production, "Extension probe modified an artifact")
    entry["diagnostic_preparation"] = {"instrumentation": instrumentation, "original_artifact_sha256": original_diagnostic, "derived_artifact_sha256": derived_diagnostic}
    candidate.save()
    spec = importlib.util.spec_from_file_location("installed_extension_" + name.replace("-", "_"), copied / "compare.py")
    require(spec is not None and spec.loader is not None, "Missing extension comparator")
    comparison = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(comparison)
    summary = comparison.compare_modes(native, produced, observed, instrumentation)
    require(isinstance(summary, dict), "Extension comparator must return a sanitized summary")
    if name == "security":
        require(summary.get("status") == "passed" and summary.get("behavior_equal") is True and summary.get("controller_accepted_and_fallback_observed") is True, "Security comparator did not establish its functional and branch gates")
    else:
        counts = summary.get("actual_selector_counts", {})
        require(summary.get("native_production_parity") is True and summary.get("native_diagnostic_parity") is True
                and set(counts) == {"events:interfaces", "events:queue-policy", "jobs:traits"}
                and all(type(count) is int and count > 0 for count in counts.values()), "Events/jobs comparator did not establish its functional and branch gates")
    entry["diagnostic_pair"] = {"passed": True, "summary": summary, "instrumentation": instrumentation, "original_artifact_sha256": original_diagnostic, "derived_artifact_sha256": derived_diagnostic}


def run_extensions(candidate, names: list[str]) -> None:
    require(names and len(names) == len(set(names)) and all(name in POLICY for name in names), "Unknown or repeated extension")
    require(all(candidate.report.get("gates", {}).get(gate, {}).get("passed") is True for gate in ("production_pair", "diagnostic_pair")), "Extensions require both complete baseline gates")
    owned_application(candidate)
    baseline = candidate.output / "baseline-report.json"
    require(not baseline.exists(), "Immutable baseline report already exists")
    baseline_data = json.loads(json.dumps(candidate.report))
    baseline_data["status"] = "passed"
    baseline_data["snapshot_scope"] = "Complete baseline gates only; opted-in follow-up extensions have not run in this immutable snapshot"
    baseline_data["ended_at_utc"] = dt.datetime.now(dt.timezone.utc).isoformat()
    baseline.write_text(json.dumps(candidate.redact(baseline_data), indent=2) + "\n")
    baseline_hash = digest(baseline)
    candidate.report["baseline_snapshot"] = {"file": baseline.name, "sha256": baseline_hash, "passed": True}
    candidate.report["extensions"] = {}
    baseline_artifact = candidate.app / ".elide-production"
    baseline_files = snapshot(baseline_artifact)
    lock_hash = digest(candidate.app / "composer.lock")
    candidate.save()
    for name in names:
        print("Baseline gates passed; running opt-in extension: " + name, flush=True)
        entry = {"status": "running", "started_at_utc": dt.datetime.now(dt.timezone.utc).isoformat(), "raw_stdout_policy": "Successful structured transcripts stay private with public hash/size markers; failing or malformed stdout and stderr use normal path redaction; public report contains comparison aggregates"}
        candidate.report["extensions"][name] = entry
        candidate.save()
        try:
            run_one(candidate, name, entry)
            require(digest(baseline) == baseline_hash and snapshot(baseline_artifact) == baseline_files
                    and digest(candidate.app / "composer.lock") == lock_hash, "Extension modified baseline evidence, production artifacts or dependency lock")
            entry["status"] = "passed"
        except Exception as error:
            entry["status"] = "failed"
            entry["failure"] = {"type": type(error).__name__, "message": str(error)}
            raise
        finally:
            entry["ended_at_utc"] = dt.datetime.now(dt.timezone.utc).isoformat()
            entry.update(integrity(candidate, baseline, baseline_hash, baseline_artifact, baseline_files, lock_hash))
            candidate.save()
        if not all(entry[key] for key in ("baseline_snapshot_unchanged", "baseline_artifact_unchanged", "dependency_lock_unchanged")):
            entry["status"] = "failed"
            entry["failure"] = {"type": "ValueError", "message": "Extension modified baseline evidence, production artifacts or dependency lock"}
            candidate.save()
            raise ValueError(entry["failure"]["message"])
