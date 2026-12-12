#!/usr/bin/env python3
"""Installed-package integration candidate; execute only after fixture review.

This runner intentionally performs no repository checkout/vendor mutations. It
archives the package, installs that archive into a disposable official Laravel
application scaffold, and uses separate PHP processes for compile/probe modes.
It is integration correctness evidence, not a throughput benchmark.
"""
from __future__ import annotations

import argparse
import base64
import datetime as dt
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import signal
import stat
import subprocess
import sys
import zipfile


PAIR_POLICY = {
    ("8.5", "12.77.0"): ("12.x", "13b943329224ce9908dc72fadf34c1d4f90c07b9"),
    ("8.5", "13.46.0"): ("13.x", "7129f8a374a0fa604800440050edb827a3d9113e"),
    ("8.6", "13.46.0"): ("13.x", "7129f8a374a0fa604800440050edb827a3d9113e"),
}
EXPECTED_SELECTORS = {
    "di": {"eligible": ["constructor:App\\ElideProbe\\Root"], "fallback": ["di:fallback"]},
    "method": {"eligible": ["method:methodProbe"], "fallback": ["method:fallback"]},
    "graphs": {"eligible": ["graph:succeeded"], "fallback": ["graph:fallback"]},
    "facade": {"eligible": ["facade:value"], "fallback": ["facade:fallback"]},
    "pipeline": {"eligible": ["pipeline:handle"], "fallback": ["pipeline:fallback"]},
    "route": {"eligible": ["route:show"], "fallback": ["route:fallback"]},
}
REQUIRED_OPTIMIZED_FEATURES = tuple(EXPECTED_SELECTORS)


def counters(value) -> dict:
    if value == []:
        return {}
    if not isinstance(value, dict) or any(not isinstance(key, str) or type(count) is not int or count < 0 for key, count in value.items()):
        raise ValueError("Counter snapshots must be flat string-to-nonnegative-integer maps")
    return value


def digest(path: Path) -> str:
    return hashlib.sha256(path.read_bytes()).hexdigest()


def protocol_snapshot(directory: Path) -> dict[str, str]:
    """Record reviewed protocol sources, never bytecode or prior result bodies."""
    names = ["run.py", "test_evidence.py", "test_extensions.py", "instrument.php", "README.md",
             "assertions-design.md", "instrumentation-spec.md",
             "fixture/install.php", "fixture/prepare.php", "fixture/probe.php", "extension_runner.py", "cached_boot_runner.py", "validate_cached_boot.py", "test_cached_boot.py"]
    files = [directory / name for name in names]
    files.extend(sorted((directory / "fixture/app").glob("*.php.stub")))
    return {str(path.relative_to(directory)): digest(path) for path in files}


def validate_production_inventory(actual, expected) -> None:
    """A distribution must contain every reviewed production file, exactly."""
    actual, expected = set(actual), set(expected)
    if actual != expected:
        raise ValueError(f"Archive production inventory differs from checkout; missing={sorted(expected - actual)}, extra={sorted(actual - expected)}")


def artifact_snapshot(directory: Path) -> dict[str, str]:
    return {str(path.relative_to(directory)): digest(path) for path in directory.rglob("*") if path.is_file()}


def validate_unchanged_production(directory: Path, expected: dict[str, str]) -> None:
    """Diagnostic work cannot change, add or remove production artifacts."""
    if artifact_snapshot(directory) != expected:
        raise ValueError("Diagnostic preparation/instrumentation changed the production artifact")


def now() -> str:
    return dt.datetime.now(dt.timezone.utc).isoformat()


class Candidate:
    def __init__(self, args: argparse.Namespace):
        self.args = args
        self.source = args.package_root.resolve(strict=True)
        self.fixture = args.fixture_root.resolve(strict=True)
        self.output = args.output_dir.resolve()
        if self.output.is_relative_to(self.source):
            raise ValueError("Output must be outside the package checkout; repository/vendor mutations are forbidden.")
        if self.output.exists() and any(self.output.iterdir()):
            raise ValueError("Use a fresh empty output directory; previous evidence must be retained.")
        self.output.mkdir(parents=True, exist_ok=True, mode=0o700)
        self.app = self.output / "application"
        self.environment = {key: os.environ[key] for key in (
            "PATH", "SYSTEMROOT", "SSL_CERT_FILE", "SSL_CERT_DIR", "CURL_CA_BUNDLE",
            "LANG", "LC_ALL", "TMPDIR", "TEMP", "TMP",
        ) if key in os.environ}
        for name in ("home", "composer-home", "composer-cache", "private-logs", "public-logs"):
            (self.output / name).mkdir(mode=0o700)
        self.environment.update({
            "HOME": str(self.output / "home"),
            "COMPOSER_HOME": str(self.output / "composer-home"),
            "COMPOSER_CACHE_DIR": str(self.output / "composer-cache"),
            "COMPOSER_AUTH": "{}", "COMPOSER_NO_INTERACTION": "1",
            "APP_ENV": "testing", "APP_DEBUG": "false",
            "APP_KEY": "base64:" + base64.b64encode(b"e" * 32).decode(),
            "APP_URL": "http://localhost", "LOG_CHANNEL": "stderr",
            "DB_CONNECTION": "sqlite", "DB_DATABASE": str(self.app / "database/database.sqlite"),
            "SESSION_DRIVER": "array", "CACHE_STORE": "array", "QUEUE_CONNECTION": "sync",
        })
        self.php = str(Path(shutil.which(args.php) or args.php).resolve(strict=True))
        self.composer = str(Path(shutil.which(args.composer) or args.composer).resolve(strict=True))
        self.composer_prefix = [self.php, self.composer]
        self.report: dict = {
            "schema_version": 1, "kind": "installed-package-laravel-integration",
            "status": "running", "started_at_utc": now(), "commands": [],
            "requested_pair": {"php": args.php_version, "framework": args.framework_version},
            "environment_policy": "Allowlisted process environment; disposable HOME/Composer directories; synthetic app key; no inherited service credentials.",
            "scope": "Official Laravel application scaffold plus application-owned controlled feature fixture, using the installed Composer distribution archive.",
            "claim_boundary": "Positive generated-branch invocation and guarded-fallback controls are independent of response parity. This is not all-Laravel conformance, a real daemon lifecycle test, or performance evidence.",
            "package_distribution_mode": "pinned-candidate-archive",
            "package_mode": args.package_mode,
            "official_published_elide_dist_exercised": False,
            "published_dist_mode": "deferred; this candidate accepts only the explicitly labeled reviewed archive mode",
            "candidate_protocol_sha256": protocol_snapshot(Path(__file__).parent),
        }

    def redact(self, value):
        if isinstance(value, str):
            substitutions = sorted([
                (str(self.app), "<APP>"), (str(self.output), "<RESULTS>"),
                (str(self.source), "<PACKAGE_SOURCE>"), (str(self.fixture), "<FIXTURE>"),
                (self.environment["APP_KEY"], "<SYNTHETIC_APP_KEY>"),
            ], key=lambda row: -len(row[0]))
            for old, replacement in substitutions:
                value = value.replace(old, replacement)
            return value
        if isinstance(value, list):
            return [self.redact(item) for item in value]
        if isinstance(value, dict):
            return {key: self.redact(item) for key, item in value.items()}
        return value

    def save(self):
        (self.output / "report.json").write_text(json.dumps(self.redact(self.report), indent=2) + "\n")

    def command(self, label: str, command: list[str], cwd: Path | None = None, *, timeout: int = 600, private_stdout: bool = False) -> str:
        started = now()
        try:
            process = subprocess.Popen(command, cwd=cwd or self.output, env=self.environment,
                                       stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                                       start_new_session=True)
        except OSError as error:
            self.report["commands"].append({
                "label": label, "argv": command, "cwd": str(cwd or self.output),
                "started_at_utc": started, "ended_at_utc": now(), "exit_code": None,
                "timed_out": False, "spawn_failed": True,
                "exception": {"type": type(error).__name__, "message": str(error)}, "logs": {},
            })
            self.save()
            raise
        timed_out = False
        try:
            stdout, stderr = process.communicate(timeout=timeout)
        except subprocess.TimeoutExpired:
            timed_out = True
            os.killpg(process.pid, signal.SIGTERM)
            try:
                stdout, stderr = process.communicate(timeout=5)
            except subprocess.TimeoutExpired:
                os.killpg(process.pid, signal.SIGKILL)
                stdout, stderr = process.communicate()
        files = {}
        for stream, data in (("stdout", stdout), ("stderr", stderr)):
            raw = self.output / "private-logs" / f"{label}.{stream}.log"
            raw.write_bytes(data)
            public = self.output / "public-logs" / raw.name
            if private_stdout and stream == "stdout" and process.returncode == 0 and not timed_out:
                public.write_text(json.dumps({"private_stdout_omitted": True, "bytes": len(data), "raw_sha256": digest(raw)}) + "\n")
            else:
                public.write_text(self.redact(data.decode("utf-8", "replace")))
            files[stream] = {"public_path": str(public.relative_to(self.output)),
                             "raw_sha256": digest(raw), "public_sha256": digest(public)}
        self.report["commands"].append({
            "label": label, "argv": command, "cwd": str(cwd or self.output),
            "started_at_utc": started, "ended_at_utc": now(),
            "exit_code": process.returncode, "timed_out": timed_out, "logs": files,
        })
        self.save()
        if timed_out or process.returncode != 0:
            raise RuntimeError(f"{label} failed: exit={process.returncode}, timed_out={timed_out}; retained logs contain the command outcome")
        return stdout.decode("utf-8")

    def php_script(self, label: str, script: Path, *arguments: str, private_stdout: bool = False) -> dict:
        text = self.command(label, [self.php, str(script), *arguments], self.app, private_stdout=private_stdout)
        try:
            result = json.loads(text)
        except json.JSONDecodeError:
            self.invalid_structured_output(label, text, private_stdout)
            raise
        if not isinstance(result, dict):
            self.invalid_structured_output(label, text, private_stdout)
            raise ValueError(f"{label} must emit one JSON object without console prefixes")
        return result

    def invalid_structured_output(self, label: str, text: str, private_stdout: bool) -> None:
        command = next(item for item in reversed(self.report["commands"]) if item["label"] == label)
        command["structured_output_invalid"] = True
        if private_stdout:
            public = self.output / command["logs"]["stdout"]["public_path"]
            public.write_text(self.redact(text))
            command["logs"]["stdout"]["public_sha256"] = digest(public)
            command["stdout_diagnostic"] = "Malformed structured output published with normal path redaction; original bytes retained privately"
        self.save()

    def archive(self) -> tuple[Path, dict]:
        self.report["package_commit"] = self.command("package-commit", ["git", "rev-parse", "HEAD"], self.source).strip()
        dirty = self.command("production-dirty", ["git", "status", "--porcelain", "--", "src", "bin", "composer.json"], self.source)
        if dirty.strip():
            raise ValueError("Production source is dirty; use a reviewable committed package candidate.")
        archive_dir = self.output / "archive"
        archive_dir.mkdir()
        self.command("archive", [*self.composer_prefix, "archive", "--format=zip", "--file=elide", f"--dir={archive_dir}", "--no-interaction"], self.source)
        archive = archive_dir / "elide.zip"
        with zipfile.ZipFile(archive) as zipped:
            for item in zipped.infolist():
                path = Path(item.filename)
                prohibited = {"vendor", "tests", "benchmarks", "tools", "site", ".git", ".github", ".cache", "build"}
                if path.is_absolute() or ".." in path.parts or any(part in prohibited or part.startswith(".elide") for part in path.parts):
                    raise ValueError(f"Package archive includes unsafe/development/generated path: {item.filename}")
                if any(part == ".env" or part.startswith(".env.") for part in path.parts) or item.filename == "composer.lock":
                    raise ValueError(f"Package archive includes private/development configuration: {item.filename}")
                if stat.S_ISLNK(item.external_attr >> 16):
                    raise ValueError("Installed candidate archive must not contain symlinks")
            metadata = json.loads(zipped.read("composer.json"))
            production = {name: hashlib.sha256(zipped.read(name)).hexdigest() for name in zipped.namelist()
                          if name.startswith(("src/", "bin/")) and not name.endswith("/") or name == "composer.json"}
        expected_paths = {"composer.json"}
        for directory in ("src", "bin"):
            expected_paths.update(str(path.relative_to(self.source)) for path in (self.source / directory).rglob("*") if path.is_file())
        validate_production_inventory(production, expected_paths)
        for path, sha in production.items():
            if digest(self.source / path) != sha:
                raise ValueError(f"Archive production source differs from checkout: {path}")
        self.report["package_archive"] = {"sha256": digest(archive), "production_files_sha256": production,
                                            "metadata_name": metadata["name"], "root_vendor_used": False}
        return archive, metadata

    def install(self, archive: Path, metadata: dict):
        skeleton_ref, framework_commit = PAIR_POLICY[(self.args.php_version, self.args.framework_version)]
        major = skeleton_ref.split(".")[0]
        if self.args.skeleton_version:
            skeleton_version = self.args.skeleton_version
        else:
            available = json.loads(self.command("scaffold-versions", [*self.composer_prefix, "show", "laravel/laravel", "--all", "--format=json", "--no-interaction"]))
            versions = [version for version in available.get("versions", []) if re.fullmatch(rf"v?{major}\.\d+\.\d+", version)]
            if not versions:
                raise ValueError("No stable official Laravel scaffold version matches the selected framework major")
            skeleton_version = max(versions, key=lambda version: tuple(int(part) for part in version.lstrip("v").split(".")))
        scaffold = json.loads(self.command("scaffold-metadata", [*self.composer_prefix, "show", "laravel/laravel", skeleton_version, "--all", "--format=json", "--no-interaction"]))
        self.command("scaffold-dist", [*self.composer_prefix, "create-project", "laravel/laravel", str(self.app), skeleton_version,
                                      "--prefer-dist", "--no-install", "--no-scripts", "--no-plugins", "--no-interaction"], timeout=1200)
        self.report["scaffold"] = {"package": "laravel/laravel", "version": skeleton_version,
                                   "source": scaffold.get("source"), "dist": scaffold.get("dist"),
                                   "acquisition": "official-composer-dist; no VCS repository override"}
        composer_path = self.app / "composer.json"
        composer = json.loads(composer_path.read_text())
        repositories = composer.setdefault("repositories", [])
        if not isinstance(repositories, list):
            raise ValueError("Unexpected scaffold repository configuration; review before adding the archive repository")
        repositories.insert(0, {"type": "package", "canonical": True, "package": {
            "name": metadata["name"], "version": "dev-main", "type": metadata["type"],
            "require": metadata["require"], "autoload": metadata["autoload"], "bin": metadata["bin"],
            "dist": {"type": "zip", "url": archive.as_uri(), "shasum": hashlib.sha1(archive.read_bytes()).hexdigest()},
        }})
        composer.setdefault("require", {})[metadata["name"]] = "dev-main"
        composer["require"]["laravel/framework"] = self.args.framework_version
        composer.setdefault("config", {})["allow-plugins"] = False
        composer_path.write_text(json.dumps(composer, indent=2) + "\n")
        if (self.app / ".env.example").exists():
            shutil.copy2(self.app / ".env.example", self.app / ".env")
        self.command("install", [*self.composer_prefix, "update", "--no-dev", "--no-scripts", "--no-plugins", "--prefer-dist", "--no-interaction"], self.app, timeout=1200)
        lock = json.loads((self.app / "composer.lock").read_text())
        packages = lock["packages"] + lock.get("packages-dev", [])
        framework = next(item for item in packages if item["name"] == "laravel/framework")
        if framework["version"].lstrip("v") != self.args.framework_version or framework.get("source", {}).get("reference") != framework_commit:
            raise ValueError("Resolved framework version/source reference differs from the exact matrix pin")
        installed = self.app / "vendor" / metadata["name"]
        for path, sha in self.report["package_archive"]["production_files_sha256"].items():
            if not (installed / path).is_file() or digest(installed / path) != sha:
                raise ValueError(f"Installed archive source mismatch: {path}")
        self.report["dependencies"] = {
            "composer_lock_sha256": digest(self.app / "composer.lock"),
            "framework_source_reference": framework_commit,
            "resolved_versions": [{"name": item["name"], "version": item["version"], "source_reference": item.get("source", {}).get("reference")} for item in packages],
            "installed_package_path": str(installed), "installed_archive_files_verified": True,
        }
        (self.app / "database").mkdir(exist_ok=True)
        (self.app / "database/database.sqlite").touch()
        copied_fixture = self.app / "elide-integration-fixture"
        shutil.copytree(self.fixture, copied_fixture)
        self.fixture = copied_fixture
        self.php_script("fixture-install", self.fixture / "install.php", str(self.app))
        self.command("autoload", [*self.composer_prefix, "dump-autoload", "--no-dev", "--no-scripts", "--no-plugins", "--optimize"], self.app)
        self.command("package-discovery", [self.php, "artisan", "package:discover", "--no-interaction"], self.app)
        self.command("installed-cli-version", [self.php, "vendor/bin/elide", "version"], self.app)

    def probes(self):
        self.report["preparation"] = {}
        self.report["runs"] = {"native": self.php_script("probe-native", self.fixture / "probe.php", str(self.app), "native")}
        self.validate_identity("native", self.report["runs"]["native"])
        self.report["preparation"]["production"] = self.php_script("prepare-production", self.fixture / "prepare.php", str(self.app), "production")
        self.report["runs"]["production"] = self.php_script("probe-production", self.fixture / "probe.php", str(self.app), "production")
        self.validate_identity("production", self.report["runs"]["production"])
        if self.report["runs"]["production"].get("behavior") != self.report["runs"]["native"].get("behavior"):
            raise ValueError("Observable behavior differs between native and uninstrumented production")
        production = self.app / ".elide-production"
        production_hashes = artifact_snapshot(production)
        self.report["gates"] = {"production_pair": {"passed": True, "behavior_parity": True, "installed_package_identity": True,
                                                    "production_artifact_sha256": production_hashes}}
        self.save()
        self.report["preparation"]["instrumented"] = self.php_script("prepare-instrumented", self.fixture / "prepare.php", str(self.app), "instrumented")
        diagnostic = self.app / ".elide-instrumented"
        diagnostic_original = artifact_snapshot(diagnostic)
        instrumenter = Path(__file__).resolve().parent / "instrument.php"
        self.report["instrumentation"] = self.php_script("instrument", instrumenter, str(self.app), ".elide-instrumented")
        instrumentation = self.report["instrumentation"]
        if instrumentation.get("original_manifest_sha256") != diagnostic_original.get("manifest.json"):
            raise ValueError("Diagnostic instrumenter did not retain the original manifest hash")
        for path, hashes in instrumentation.get("files", {}).items():
            if Path(path).is_absolute() or ".." in Path(path).parts:
                raise ValueError("Instrumenter reported an unsafe artifact path")
            if hashes.get("original_sha256") != diagnostic_original.get(path) or hashes.get("instrumented_sha256") != digest(diagnostic / path):
                raise ValueError(f"Diagnostic original/derived artifact hash mismatch: {path}")
        if instrumentation.get("manifest_sha256") != digest(diagnostic / "manifest.json"):
            raise ValueError("Diagnostic manifest hash was not refreshed")
        verify_code = "require $argv[1].'/vendor/autoload.php'; echo json_encode(\\Elide\\Runtime\\Artifact::verify($argv[1].'/'.$argv[2], autoloadFramework: false), JSON_THROW_ON_ERROR);"
        for mode in ("production", "instrumented"):
            self.command(f"verify-{mode}", [self.php, "-r", verify_code, str(self.app), f".elide-{mode}"], self.app)
        validate_unchanged_production(production, production_hashes)
        self.report["runs"]["instrumented"] = self.php_script("probe-instrumented", self.fixture / "probe.php", str(self.app), "instrumented")
        self.validate_identity("instrumented", self.report["runs"]["instrumented"])
        if self.report["runs"]["instrumented"].get("behavior") != self.report["runs"]["native"].get("behavior"):
            raise ValueError("Observable behavior differs between native and diagnostic generated execution")
        self.validate_activation()

    def controllers_lazy_probes(self):
        """Additional opt-in installed producer; baseline outputs stay untouched."""
        self.report["gates"]["controllers_lazy"] = {"passed": False, "status": "running", "intrinsic": "controllers.lazy"}
        self.save()
        frozen = {name: artifact_snapshot(self.app / (".elide-" + name)) for name in ("production", "instrumented")}
        profile = {"preparation": {}, "runs": {}}
        self.report["controllers_lazy"] = profile
        native = self.php_script("lazy-probe-native", self.fixture / "probe.php", str(self.app), "native")
        self.validate_identity("native", native)
        profile["runs"]["native"] = native
        production = self.app / ".elide-lazy-production"
        production_hashes = None
        for mode in ("lazy-production", "lazy-instrumented"):
            profile["preparation"][mode] = self.php_script("prepare-" + mode, self.fixture / "prepare.php", str(self.app), mode)
            expected_intrinsics = set(self.report["preparation"]["production"].get("intrinsics", [])) | {"controllers.lazy"}
            if set(profile["preparation"][mode].get("intrinsics", [])) != expected_intrinsics:
                raise ValueError("Lazy installed profile must add only controllers.lazy to baseline intrinsics")
            if mode == "lazy-production":
                production_hashes = artifact_snapshot(production)
            else:
                validate_unchanged_production(production, production_hashes)
        diagnostic = self.app / ".elide-lazy-instrumented"
        original_diagnostic = artifact_snapshot(diagnostic)
        # The entire target file remains unchanged; no optimization coverage is removed.
        if digest(production / "ControllerDispatcher.php") != digest(self.app / ".elide-production/ControllerDispatcher.php"):
            raise ValueError("controllers.lazy changed the full-coverage generated controller file")
        if digest(diagnostic / "ControllerDispatcher.php") != digest(production / "ControllerDispatcher.php"):
            raise ValueError("Independent lazy production/diagnostic controller files differ before counters")
        instrumenter = Path(__file__).resolve().parent / "instrument.php"
        instrumentation = self.php_script("lazy-instrument", instrumenter, str(self.app), ".elide-lazy-instrumented")
        profile["instrumentation"] = instrumentation
        validate_unchanged_production(production, production_hashes)
        if instrumentation.get("original_manifest_sha256") != original_diagnostic.get("manifest.json"):
            raise ValueError("Lazy diagnostic original manifest proof missing")
        for relative, hashes in instrumentation.get("files", {}).items():
            if Path(relative).is_absolute() or ".." in Path(relative).parts:
                raise ValueError("Unsafe lazy diagnostic artifact path")
            if hashes.get("original_sha256") != original_diagnostic.get(relative) or hashes.get("instrumented_sha256") != digest(diagnostic / relative):
                raise ValueError("Lazy diagnostic artifact fingerprint mismatch")
        if instrumentation.get("manifest_sha256") != digest(diagnostic / "manifest.json"):
            raise ValueError("Lazy diagnostic refreshed manifest proof missing")
        verify_code = "require $argv[1].'/vendor/autoload.php'; echo json_encode(\\Elide\\Runtime\\Artifact::verify($argv[1].'/'.$argv[2], autoloadFramework: false), JSON_THROW_ON_ERROR);"
        for mode in ("lazy-production", "lazy-instrumented"):
            self.command("verify-" + mode, [self.php, "-r", verify_code, str(self.app), ".elide-" + mode], self.app)
            run = self.php_script("probe-" + mode, self.fixture / "probe.php", str(self.app), mode)
            self.validate_identity(mode, run)
            profile["runs"][mode] = run
            if run.get("behavior") != native.get("behavior") or run.get("behavior") != self.report["runs"]["native"].get("behavior"):
                raise ValueError("Lazy execution changed the independent native business transcript")
            validate_unchanged_production(production, production_hashes)
        # Apply every existing exact six-feature positive/fallback boundary to NEW evidence.
        baseline_runs, baseline_instrumentation = self.report["runs"], self.report["instrumentation"]
        baseline_diagnostic_gate = self.report["gates"]["diagnostic_pair"]
        try:
            self.report["runs"] = {"instrumented": profile["runs"]["lazy-instrumented"]}
            self.report["instrumentation"] = instrumentation
            self.validate_activation()
            diagnostic_gate = self.report["gates"]["diagnostic_pair"]
        finally:
            self.report["runs"], self.report["instrumentation"] = baseline_runs, baseline_instrumentation
            self.report["gates"]["diagnostic_pair"] = baseline_diagnostic_gate
        new_evidence = profile["runs"]["lazy-instrumented"]["evidence"]
        for key in ("counters", "snapshots"):
            if new_evidence.get(key) != baseline_runs["instrumented"]["evidence"].get(key):
                raise ValueError("Lazy diagnostic branch transcript differs from baseline: " + key)
        visibility = self.validate_lazy_visibility(profile)
        for name, hashes in frozen.items():
            validate_unchanged_production(self.app / (".elide-" + name), hashes)
        profile["baseline_artifacts_unchanged"] = True
        self.report["gates"]["controllers_lazy"] = {
            "passed": True, "status": "passed", "intrinsic": "controllers.lazy",
            "independent_native": True, "production_pair": {"passed": True, "behavior_parity": True, "untouched_artifact": True},
            "diagnostic_pair": diagnostic_gate, "visibility": visibility,
            "full_controller_source_unchanged": True, "baseline_artifacts_unchanged": True,
            "normal_verified": True, "production_artifact_sha256": production_hashes,
            "positive_counts": counters(new_evidence["counters"]["eligible"]),
            "fallback_counts": counters(new_evidence["counters"]["fallback"]),
            "scope": "Installed controllers.lazy producer; full target coverage, not timing evidence",
        }
        self.save()

    def validate_lazy_visibility(self, profile: dict) -> dict:
        visibility = {}
        for mode in ("lazy-production", "lazy-instrumented"):
            evidence = profile["runs"][mode].get("evidence", {}).get("controllers_lazy", {})
            artifact = self.app / (".elide-" + mode)
            if "controllers.lazy" not in evidence.get("intrinsics", []) or evidence.get("normal_verified") is not True:
                raise ValueError("Lazy intrinsic/normal verification not observed: " + mode)
            for phase in ("after_activation", "before_first_resolution"):
                observation = evidence.get(phase)
                if not isinstance(observation, dict) or set(observation) != {"definitions", "dispatcher"} or any(value is not False for value in observation.values()):
                    raise ValueError("Both generated symbols must remain cold: " + mode + "/" + phase)
            observation = evidence.get("after_first_resolution")
            if not isinstance(observation, dict) or set(observation) != {"definitions", "dispatcher"} or any(value is not True for value in observation.values()):
                raise ValueError("First contract resolution did not autoload both generated symbols")
            if evidence.get("bound_class") != "Elide\\Generated\\ControllerDispatcher":
                raise ValueError("Lazy contract did not resolve the generated dispatcher")
            application = profile["runs"][mode]["evidence"].get("classes", {}).get("Elide\\Generated\\Application", {})
            if application.get("generated") is not True or Path(application.get("file", "")).resolve() != (artifact / "Application.php").resolve():
                raise ValueError("Lazy actual application did not own generated Application.php")
            for field in ("first_dispatcher_file", "first_definitions_file"):
                if Path(evidence.get(field, "")).resolve() != (artifact / "ControllerDispatcher.php").resolve():
                    raise ValueError("Lazy first use did not own the original generated file")
            for field, filename in (("autoload_sha256", "autoload.php"), ("controller_sha256", "ControllerDispatcher.php")):
                if evidence.get(field) != digest(artifact / filename):
                    raise ValueError("Lazy runtime source fingerprint differs from actual artifact")
            visibility[mode] = {**evidence, "application_class": "Elide\\Generated\\Application", "application_file": application["file"]}
        return visibility

    def validate_identity(self, mode: str, run: dict):
        evidence = run.get("evidence", {})
        installed = Path(evidence.get("installed_elide_file", "")).resolve()
        if not installed.is_relative_to((self.app / "vendor/0x15f/elide").resolve()):
            raise ValueError(f"{mode} bypassed the installed package")
        if evidence.get("mode") != mode or not evidence.get("php_version", "").startswith(self.args.php_version + "."):
            raise ValueError(f"{mode} actual PHP/mode does not match the matrix")
        if evidence.get("framework_version", "").lstrip("v") != self.args.framework_version:
            raise ValueError(f"{mode} actual Laravel does not match the matrix")
        for phase in ("eligible", "fallback"):
            hits = counters(evidence.get("counters", {}).get(phase, {}))
            if not mode.endswith("instrumented") and any(hits.values()):
                raise ValueError(f"Diagnostic counters contaminated {mode} run")
        if mode != "native":
            artifact = (self.app / f".elide-{mode}").resolve()
            if Path(evidence.get("artifact_dir", "")).resolve() != artifact:
                raise ValueError(f"{mode} used the wrong artifact")
            for name, ownership in evidence.get("classes", {}).items():
                path = Path(ownership["file"]).resolve()
                if bool(ownership.get("generated")) != path.is_relative_to(artifact):
                    raise ValueError(f"{mode} class {name} ownership flag differs from its actual artifact path")
                if path.is_relative_to(self.source):
                    raise ValueError(f"{mode} class {name} bypassed the installed app and came from the development checkout")
            for name in ("Elide\\Generated\\Application", "Illuminate\\Pipeline\\Pipeline", "Illuminate\\Support\\Facades\\Facade"):
                if not evidence.get("classes", {}).get(name, {}).get("generated"):
                    raise ValueError(f"{mode} required generated class was not active: {name}")

    def validate_activation(self):
        """The fixture/instrumenter contract is fixed in assertions-design.md.

        Required categories are fixed here, not inferred from a successful boot
        or from whatever counters happened to appear in the diagnostic output.
        """
        instrumented = self.report["runs"]["instrumented"]
        selectors = self.report["instrumentation"].get("selectors", {})
        evidence = instrumented.get("evidence", {})
        eligible_counts = counters(evidence.get("counters", {}).get("eligible", {}))
        fallback_counts = counters(evidence.get("counters", {}).get("fallback", {}))
        if not set(REQUIRED_OPTIMIZED_FEATURES) <= set(selectors):
            raise ValueError("Instrumentation selector policy lacks required optimized features")
        for feature in REQUIRED_OPTIMIZED_FEATURES:
            selector = selectors[feature]
            if selector != EXPECTED_SELECTORS[feature]:
                raise ValueError(f"{feature} selector policy differs from the reviewed exact branch sites")
            eligible = selector.get("eligible", [])
            fallback = selector.get("fallback", [])
            if not eligible or not fallback:
                raise ValueError(f"{feature} requires explicit positive and fallback selectors")
            if sum(eligible_counts.get(key, 0) for key in eligible) < 1:
                raise ValueError(f"No positive optimized invocation for {feature}")
            if sum(fallback_counts.get(key, 0) for key in fallback) < 1:
                raise ValueError(f"No exercised guarded fallback for {feature}")
            for key in eligible + fallback:
                if self.report["instrumentation"].get("injections", {}).get(key, 0) < 1:
                    raise ValueError(f"Missing syntactic instrumenter injection for {key}")
        snapshots = evidence.get("snapshots", {})
        required_phases = {"eligible", "constructor-override-fallback", "method-rebound-fallback", "graph-fallback", "dynamic-fallbacks", "http", "mutated"}
        if not required_phases <= set(snapshots):
            raise ValueError("Instrumented evidence lacks required isolated phase snapshots")
        expected_eligible = {}
        for phase in ("eligible", "http"):
            for key, count in counters(snapshots[phase].get("integration", {})).items():
                expected_eligible[key] = expected_eligible.get(key, 0) + count
        if eligible_counts != expected_eligible or fallback_counts != counters(snapshots["dynamic-fallbacks"].get("integration", {})):
            raise ValueError("Aggregate counters do not match only the reviewed eligible/fallback phases")
        before_method = counters(snapshots.get("constructor-override-fallback", {}).get("integration", {}))
        after_method = counters(snapshots.get("method-rebound-fallback", {}).get("integration", {}))
        after_graph = counters(snapshots.get("graph-fallback", {}).get("integration", {}))
        if after_method.get("method:methodProbe", 0) != before_method.get("method:methodProbe", 0):
            raise ValueError("Method rebinding still executed the compiled method-injection branch")
        if after_method.get("method:fallback", 0) <= before_method.get("method:fallback", 0):
            raise ValueError("Method rebinding did not exercise the named fallback branch")
        if after_graph.get("graph:succeeded", 0) != after_method.get("graph:succeeded", 0):
            raise ValueError("Graph callback mutation still executed the optimized graph branch")
        self.report["gates"]["diagnostic_pair"] = {"passed": True, "behavior_parity": True,
                               "positive_generated_paths": list(REQUIRED_OPTIMIZED_FEATURES),
                               "guarded_fallback_paths": list(REQUIRED_OPTIMIZED_FEATURES),
                               "validator_coverage": "behavior parity only; no validator generated-branch selector is claimed"}

    def run(self):
        try:
            self.report["actual_php"] = self.command("php-runtime", [self.php, "-r", "echo PHP_VERSION, ' ', PHP_BINARY;"]).strip()
            if not self.report["actual_php"].startswith(self.args.php_version + "."):
                raise ValueError("The supplied PHP executable does not match requested matrix version")
            self.report["composer_version"] = self.command("composer-version", [*self.composer_prefix, "--version", "--no-ansi"]).strip()
            settings_code = "echo json_encode(['php'=>PHP_VERSION,'binary'=>PHP_BINARY,'int_size'=>PHP_INT_SIZE,'zend'=>zend_version(),'opcache_enable_cli'=>ini_get('opcache.enable_cli'),'opcache_jit'=>ini_get('opcache.jit'),'zend_assertions'=>ini_get('zend.assertions')],JSON_THROW_ON_ERROR);"
            self.report["runtime_settings"] = json.loads(self.command("runtime-settings", [self.php, "-r", settings_code]))
            archive, metadata = self.archive()
            self.install(archive, metadata)
            self.probes()
            if self.args.controllers_lazy:
                self.controllers_lazy_probes()
            if self.args.extensions:
                from extension_runner import run_extensions
                run_extensions(self, self.args.extensions)
            self.report["status"] = "passed"
        except Exception as error:
            lazy_gate = self.report.get("gates", {}).get("controllers_lazy")
            if lazy_gate is not None and lazy_gate.get("passed") is not True:
                lazy_gate["status"] = "failed"
            self.report["status"] = "failed"
            self.report["failure"] = {"type": type(error).__name__, "message": str(error)}
            raise
        finally:
            self.report["ended_at_utc"] = now()
            self.save()


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--package-root", type=Path, required=True)
    parser.add_argument("--output-dir", type=Path, required=True)
    parser.add_argument("--fixture-root", type=Path, default=Path(__file__).resolve().parent / "fixture")
    parser.add_argument("--php", default="php")
    parser.add_argument("--composer", default="/private/tmp/elide-composer-php85.phar" if Path("/private/tmp/elide-composer-php85.phar").is_file() else "composer", help="Composer PHP phar/script; always executed by --php, never its host shebang")
    parser.add_argument("--package-mode", choices=("pinned-candidate-archive",), default="pinned-candidate-archive", help="Published Packagist dist mode is explicitly deferred; no VCS repository is used")
    parser.add_argument("--controllers-lazy", action="store_true", help="Additional installed controllers.lazy producer gate after the complete unchanged baseline")
    parser.add_argument("--extensions", nargs="+", choices=("security", "events-jobs", "cached-boot"), default=[], help="Opt-in follow-up gates after the complete baseline; each mode uses a fresh PHP process")
    parser.add_argument("--php-version", choices=("8.5", "8.6"), required=True)
    parser.add_argument("--framework-version", choices=("12.77.0", "13.46.0"), required=True)
    parser.add_argument("--skeleton-version", help="Optional exact reviewed laravel/laravel version; otherwise resolve and record latest stable version for the framework major")
    args = parser.parse_args()
    if (args.php_version, args.framework_version) not in PAIR_POLICY:
        parser.error("Unsupported PHP/Laravel matrix combination")
    if len(args.extensions) != len(set(args.extensions)):
        parser.error("An extension may only run once in a fresh consumer")
    candidate = Candidate(args)
    try:
        candidate.run()
    except Exception as error:
        print(f"Integration failed; retained report: {candidate.output / 'report.json'} ({error})", file=sys.stderr)
        return 1
    print(candidate.output / "report.json")
    return 0


if __name__ == "__main__":
    sys.exit(main())
