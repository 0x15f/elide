"""Create two independent applications and verify their shared Composer lock entries."""

import hashlib
import json
import os
from pathlib import Path
import re
import sys
from zipfile import ZipFile

FIXTURE = Path(__file__).resolve().parent
ROOT = Path.cwd()
APPS = ROOT / "apps"
ARCHIVE = ROOT / "elide-candidate.zip"
ARMS = ("rawdog", "elide")
COMMON = {
    "php": "^8.5",
    "laravel/framework": "13.46.0",
    "laravel/octane": "2.27.0",
    "nesbot/carbon": "3.15.2",
}


def dump(path, data):
    path.write_text(json.dumps(data, indent=2) + "\n")


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def candidate(commit):
    with ZipFile(ARCHIVE) as archive:
        if not re.fullmatch("[0-9a-f]{40}", commit) or archive.comment != commit.encode():
            raise ValueError("Expected the git archive of the candidate commit")
        package = json.loads(archive.read("composer.json"))
    if package["name"] != "0x15f/elide":
        raise ValueError("Unexpected candidate package")
    package = {k: package[k] for k in ("name", "type", "description", "license", "require", "autoload", "bin")}
    package.update(version="dev-octane-candidate", dist={
        "type": "zip",
        "url": ARCHIVE.as_uri(),
        "reference": commit,
        "shasum": hashlib.sha1(ARCHIVE.read_bytes()).hexdigest(),
    })
    return package


def create(arm, package):
    root = APPS / arm
    root.mkdir(parents=True)
    for directory in ("app", "config", "bootstrap/cache", "database", "storage/logs",
                      "storage/framework/cache", "storage/framework/sessions",
                      "storage/framework/views", "public"):
        (root / directory).mkdir(parents=True)
    manifest = {
        "name": "elide-public/octane-fixture",
        "type": "project",
        "require": COMMON.copy(),
        "autoload": {"classmap": ["app/"], "psr-4": {"Bench\\": "app/"}},
        "config": {"allow-plugins": {}, "sort-packages": True},
    }
    source = (FIXTURE / "Workload.php").read_text()
    if source.count(r"\Rawdog\rawdog(") != 3:
        raise ValueError("Expected one expression in each route")
    if arm == "rawdog":
        manifest["require"]["0x15f/rawdog"] = "0.1.0"
    else:
        manifest["require"][package["name"]] = package["version"]
        manifest["repositories"] = [{"type": "package", "package": package}]
    dump(root / "composer.json", manifest)
    (root / "app/Workload.php").write_text(source)
    for name in ("HealthController.php", "Models.php"):
        (root / "app" / name).write_bytes((FIXTURE / name).read_bytes())
    if os.getenv("OCTANE_OWNERSHIP") == "true":
        health = root / "app/HealthController.php"
        text = health.read_text()
        marker = "        $extension = extension_loaded("
        if text.count(marker) != 1:
            raise ValueError("Health endpoint layout changed")
        # A PHP include in app/ would disable all source overlays, including rawdog.
        health.write_text(text.replace(marker, """        if (ProbeMiddleware::$generation !== null && request()->header('X-Bench-Ownership') === '1') {
            return app('files')->getRequire(base_path('bootstrap/ownership.php'));
        }
""" + marker))
        (root / "bootstrap/ownership.php").write_bytes((FIXTURE / "ownership.php").read_bytes())
    bootstrap = (FIXTURE / "bootstrap.php").read_bytes()
    if os.getenv("OCTANE_LIFECYCLE") == "true":
        (root / "app/Lifecycle.php").write_bytes((FIXTURE / "Lifecycle.php").read_bytes())
        marker = b"    Route::get('/bench/health', HealthController::class);"
        if bootstrap.count(marker) != 1:
            raise ValueError("Unexpected fixture routing")
        route = br"    Route::get('/bench/lifecycle/{phase}', \Bench\LifecycleController::class);"
        bootstrap = bootstrap.replace(marker, marker + b"\n" + route)
    (root / "bootstrap/app.php").write_bytes(bootstrap)
    (root / "bootstrap/providers.php").write_text("<?php return [];\n")
    (root / "elide.php").write_bytes((FIXTURE / "elide.php").read_bytes())
    (root / "artisan").write_text(r"""<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
exit($app->handleCommand(new Symfony\Component\Console\Input\ArgvInput));
""")
    for path in (FIXTURE / "config").glob("*.php"):
        (root / "config" / path.name).write_bytes(path.read_bytes())
    return {str(p.relative_to(root)): digest(p) for p in sorted(root.rglob("*")) if p.is_file()}


def lock(arm):
    return json.loads((APPS / arm / "composer.lock").read_text())["packages"]


def pin():
    # Keep every shared package pinned to the actual installed baseline, including dist refs.
    path = APPS / "elide/composer.json"
    manifest = json.loads(path.read_text())
    packages = [p for p in lock("rawdog") if p["name"] != "0x15f/rawdog"]
    manifest["repositories"].append({"type": "package", "package": packages})
    dump(path, manifest)


def check(commit):
    workload = digest(FIXTURE / "Workload.php")
    if any(digest(APPS / arm / "app/Workload.php") != workload for arm in ARMS):
        raise ValueError("Application source changed before compilation")
    sets = {arm: {p["name"]: p for p in lock(arm)} for arm in ARMS}
    shared = sets["rawdog"].keys() & sets["elide"].keys()
    extras = {arm: sorted(sets[arm].keys() - shared) for arm in ARMS}
    if extras["rawdog"] != ["0x15f/rawdog"] or extras["elide"] != ["0x15f/elide", "nikic/php-parser"]:
        raise ValueError(f"Unexpected package differences {extras}")
    for name in sorted(shared):
        for key in ("version", "source", "dist"):
            if sets["rawdog"][name].get(key) != sets["elide"][name].get(key):
                raise ValueError(f"Different {key} for {name}")
    pins = [
        ("rawdog", "0x15f/rawdog", "610797b932b207f5347c78c2f6b03ebb03682345"),
        ("rawdog", "laravel/octane", "13cf8263b594cd1dbb638c4d4773e83430fe7dd8"),
        ("elide", "0x15f/elide", commit),
    ]
    for arm, name, expected in pins:
        if sets[arm][name]["dist"]["reference"] != expected:
            raise ValueError(f"Changed dist ref for {name}")
    # Verify that the installed candidate came from the requested dist archive.
    with ZipFile(ARCHIVE) as archive:
        for name in archive.namelist():
            if name.startswith(("src/", "bin/")) and not name.endswith("/"):
                if archive.read(name) != (APPS / "elide/vendor/0x15f/elide" / name).read_bytes():
                    raise ValueError(f"Installed source mismatch for {name}")
    dump(ROOT / "dependency-parity.json", {
        "status": "EXACT-SHARED-DEPENDENCY-PARITY",
        "workload_sha256": workload,
        "common_packages": len(shared),
        "arm_specific": extras,
        "candidate_commit": commit,
        "archive_sha256": digest(ARCHIVE),
        "locks": {arm: digest(APPS / arm / "composer.lock") for arm in ARMS},
    })


if __name__ == "__main__":
    command, commit = sys.argv[1:]
    if command == "create":
        package = candidate(commit)
        sources = {arm: create(arm, package) for arm in ARMS}
        dump(APPS / "source-manifest.json", sources)
    elif command == "pin":
        pin()
    elif command == "check":
        check(commit)
    else:
        raise ValueError("Expected create, pin or check")
