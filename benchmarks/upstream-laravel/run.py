#!/usr/bin/env python3
"""Isolated official Laravel benchmark. Setup/parity are separate from load runs."""
import argparse
import datetime
import gzip
import hashlib
import json
import os
import pathlib
import secrets
import shutil
import subprocess
import tempfile
import threading
import time
import urllib.request

HERE = pathlib.Path(__file__).resolve().parent
PIN = "820bd6cde24f4b7cd7d0956874f724309ea0cb3e"
URL = "https://github.com/laravel/laravel-framework-benchmarking-2026.git"
WORKLOAD_SHA256 = "29e9c9deea8cf5d71d650011139c5f516e92e4a97418e78d97a6c0bcaa8c0ead"


def workload(state):
    path = pathlib.Path(state["root"]) / "context" / "harness" / "workload.js"
    if hashlib.sha256(path.read_bytes()).hexdigest() != WORKLOAD_SHA256:
        raise RuntimeError("Pinned upstream workload hash mismatch")
    return path


def common_config_hash(state):
    config = json.loads(pathlib.Path(state["compose"]).read_text())
    config["services"]["app"]["environment"].pop("ELIDE_UPSTREAM_MODE", None)
    return hashlib.sha256(json.dumps(config, sort_keys=True, separators=(",", ":")).encode()).hexdigest()


def command(args, **kwargs):
    return subprocess.run([str(a) for a in args], check=True, **kwargs)


def stamp():
    return datetime.datetime.now(datetime.timezone.utc).isoformat(timespec="milliseconds").replace("+00:00", "Z")


def compose(state, *args, capture=False):
    try:
        return command(["docker", "compose", "-p", state["project"], "-f", state["compose"], *args],
                       capture_output=capture, text=True)
    except subprocess.CalledProcessError as error:
        if capture:
            print(error.stdout or "", end="")
            print(error.stderr or "", end="")
        raise


def prepare():
    root = pathlib.Path(tempfile.mkdtemp(prefix="elide-official-benchmark-"))
    clone = root / "upstream"
    public_git_env = dict(os.environ, GIT_CONFIG_GLOBAL="/dev/null", GIT_CONFIG_NOSYSTEM="1", GIT_TERMINAL_PROMPT="0")
    command(["git", "clone", "--quiet", URL, clone], env=public_git_env)
    command(["git", "-C", clone, "checkout", "--quiet", "--detach", PIN])
    context = root / "context"
    context.mkdir()
    shutil.copytree(clone / "laravel-php", context / "app")
    (context / "app" / ".elide-upstream-owned").write_text(PIN + "\n")
    harness = context / "harness"
    harness.mkdir()
    for name in ("activate.php", "check-lock.php", "php.ini"):
        shutil.copy2(HERE / name, harness / name)
    shutil.copy2(clone / "k6" / "benchmark.js", harness / "workload.js")
    if hashlib.sha256((harness / "workload.js").read_bytes()).hexdigest() != WORKLOAD_SHA256:
        raise RuntimeError("Pinned upstream workload hash mismatch")
    shutil.copy2(HERE / "Dockerfile", context / "Dockerfile")
    shutil.copy2(HERE / "Dockerfile.k6", context / "Dockerfile.k6")
    # Only public pinned app source and this public harness enter the image context.
    key = "base64:" + __import__("base64").b64encode(secrets.token_bytes(32)).decode()
    project = "elide-bench-" + secrets.token_hex(6)
    config = {
        "services": {
            "db": {
                "image": "mysql:8.4", "cpus": 1, "mem_limit": "4g",
                "environment": {"MYSQL_ROOT_PASSWORD": secrets.token_hex(24), "MYSQL_DATABASE": "chirper", "MYSQL_USER": "chirper", "MYSQL_PASSWORD": secrets.token_hex(24)},
                "volumes": ["mysql:/var/lib/mysql"],
                "healthcheck": {"test": ["CMD-SHELL", "mysqladmin ping -h 127.0.0.1 --silent"], "interval": "2s", "timeout": "2s", "retries": 90},
            },
            "app": {
                "build": {"context": str(context)}, "image": project + ":php",
                "cpus": 1, "mem_limit": "4g", "ports": ["127.0.0.1::8000"],
                "volumes": ["app:/app"],
                "environment": {"APP_ENV": "production", "APP_DEBUG": "false", "APP_KEY": key, "APP_URL": "http://app:8000", "DB_CONNECTION": "mysql", "DB_HOST": "db", "DB_PORT": "3306", "DB_DATABASE": "chirper", "DB_USERNAME": "chirper", "LOG_CHANNEL": "stderr", "LOG_LEVEL": "warning", "OCTANE_SERVER": "frankenphp", "OCTANE_WORKERS": "4", "BENCHMARK_CPU_PROFILE": "false", "ELIDE_UPSTREAM_MODE": "native"},
            },
        }, "volumes": {"mysql": {}, "app": {}}
    }
    config["services"]["app"]["environment"]["DB_PASSWORD"] = config["services"]["db"]["environment"]["MYSQL_PASSWORD"]
    path = root / "compose.json"
    path.write_text(json.dumps(config, indent=2) + "\n")
    path.chmod(0o600)
    state = {"project": project, "compose": str(path), "root": str(root), "upstream_commit": PIN, "created": stamp(), "scope": "local same-host Docker, not Laravel Cloud"}
    (root / "state.json").write_text(json.dumps(state, indent=2) + "\n")
    print(root / "state.json")


def setup(state):
    compose(state, "build", "app")
    command(["docker", "build", "-f", pathlib.Path(state["root"]) / "context" / "Dockerfile.k6", "-t", state["project"] + ":k6", pathlib.Path(state["root"]) / "context"])
    compose(state, "up", "-d", "--wait", "db")
    for args in (("artisan", "migrate", "--force"), ("artisan", "config:cache"), ("artisan", "route:cache"),
                 ("elide-upstream-compile.php", "compile", "--project=/app", "--boot", "--json"),
                 ("elide-upstream-compile.php", "verify", "--project=/app", "--json")):
        result = compose(state, "run", "--rm", "--no-deps", "app", "php", *args, capture=True)
        name = args[0].replace(".php", "") + "-" + args[1].replace(":", "-")
        (pathlib.Path(state["root"]) / (name + ".log")).write_text(result.stdout + result.stderr)
    counts = compose(state, "exec", "-T", "db", "sh", "-c", 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -u "$MYSQL_USER" "$MYSQL_DATABASE" -N -e "SELECT COUNT(*) FROM authors; SELECT COUNT(*) FROM chirps;"', capture=True).stdout.split()
    if counts != ["10", "200"]:
        raise RuntimeError("Official seeded dataset count mismatch: " + repr(counts))
    (pathlib.Path(state["root"]) / "seed-counts.json").write_text(json.dumps({"authors": 10, "chirps": 200}) + "\n")
    evidence = compose(state, "run", "--rm", "--no-deps", "app", "php", "-r",
        "require 'vendor/autoload.php'; echo json_encode(['php'=>PHP_VERSION,'laravel'=>Composer\\InstalledVersions::getPrettyVersion('laravel/framework'),'octane'=>Composer\\InstalledVersions::getPrettyVersion('laravel/octane'),'elide'=>Composer\\InstalledVersions::getPrettyVersion('0x15f/elide'),'elide_reference'=>Composer\\InstalledVersions::getReference('0x15f/elide'),'lock_sha256'=>hash_file('sha256','composer.lock'),'original_lock_sha256'=>hash_file('sha256','/harness/upstream-composer.lock'),'extensions'=>get_loaded_extensions(),'workers'=>4,'max_requests'=>500,'opcache'=>ini_get('opcache.enable'),'opcache_cli'=>ini_get('opcache.enable_cli'),'jit'=>ini_get('opcache.jit')],JSON_PRETTY_PRINT);", capture=True)
    (pathlib.Path(state["root"]) / "runtime.json").write_text(evidence.stdout + "\n")


def start(state, mode):
    path = pathlib.Path(state["compose"])
    config = json.loads(path.read_text())
    config["services"]["app"]["environment"]["ELIDE_UPSTREAM_MODE"] = mode
    path.write_text(json.dumps(config, indent=2) + "\n")
    compose(state, "up", "-d", "--no-deps", "--force-recreate", "app")
    binding = compose(state, "port", "app", "8000", capture=True).stdout.strip()
    origin = "http://" + binding
    for _ in range(120):
        try:
            with urllib.request.urlopen(origin + "/up", timeout=2) as response:
                if response.status == 200:
                    return origin
        except Exception:
            time.sleep(0.5)
    compose(state, "logs", "app")
    raise RuntimeError("Application failed readiness")


def parity(state):
    results = {}
    for mode in ("native", "elide"):
        activation = compose(state, "run", "--rm", "--no-deps", "-e", "ELIDE_UPSTREAM_MODE=" + mode, "app", "php", "-r", "require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; echo get_class($app);", capture=True).stdout.strip()
        expected = "Illuminate\\Foundation\\Application" if mode == "native" else "Elide\\Generated\\Application"
        if activation != expected:
            raise RuntimeError("Unexpected application activation: " + repr(activation))
        origin = start(state, mode)
        rows = []
        for endpoint in ("/api/v1/chirps", "/api/v1/chirps?page=2", "/api/v1/chirps?page=3", "/api/v1/chirps/1", "/api/v1/chirps/200", "/api/v1/chirps/201"):
            req = urllib.request.Request(origin + endpoint, headers={"Accept": "application/json", "Accept-Encoding": "gzip", "Host": "app:8000"})
            try:
                response = urllib.request.urlopen(req, timeout=10)
            except __import__("urllib.error", fromlist=["HTTPError"]).HTTPError as error:
                response = error
            with response:
                body = response.read()
                encoding = response.headers.get("Content-Encoding", "")
                if encoding == "gzip":
                    body = gzip.decompress(body)
                elif response.status == 200:
                    raise RuntimeError("Missing required gzip: " + endpoint)
                normalized = json.dumps(json.loads(body), sort_keys=True, separators=(",", ":"))
                rows.append({"endpoint": endpoint, "status": response.status, "json": normalized, "encoding": encoding, "content_type": response.headers.get("Content-Type"), "vary": response.headers.get("Vary")})
        results[mode] = rows
    if results["native"] != results["elide"]:
        raise RuntimeError("Native/Elide HTTP parity mismatch")
    root = pathlib.Path(state["root"])
    (root / "parity.json").write_text(json.dumps({"passed": True, "at": stamp(), "responses": results}, indent=2) + "\n")
    print("Untimed native/Elide response parity passed")


def preflight(state):
    root = pathlib.Path(state["root"])
    for mode in ("native", "elide"):
        start(state, mode)
        name = state["project"] + "-preflight"
        command(["docker", "create", "--name", name, "--network", state["project"] + "_default", "grafana/k6:2.3.0", "run", "--include-system-env-vars=false", "--env", "BASE_URL=http://app:8000", "--env", "PROFILE=steady", "/preflight.js"])
        try:
            command(["docker", "cp", workload(state), name + ":/workload.js"])
            command(["docker", "cp", HERE / "preflight.js", name + ":/preflight.js"])
            result = command(["docker", "start", "-a", name], capture_output=True, text=True)
            (root / ("preflight-" + mode + ".txt")).write_text(result.stdout + result.stderr)
            code = command(["docker", "inspect", "--format", "{{.State.ExitCode}}", name], capture_output=True, text=True).stdout.strip()
            if code != "0":
                raise RuntimeError("Official k6 setup failed for " + mode)
        finally:
            command(["docker", "rm", "-f", name])
    (root / "preflight.json").write_text(json.dumps({"passed": True, "at": stamp(), "scope": "original setup and one no-op iteration; no load"}) + "\n")


def freeze(state):
    root = pathlib.Path(state["root"])
    files = {p.name: hashlib.sha256(p.read_bytes()).hexdigest() for p in HERE.iterdir() if p.is_file()}
    images = {}
    for image in (state["project"] + ":php", state["project"] + ":k6", "mysql:8.4", "grafana/k6:2.3.0"):
        data = json.loads(command(["docker", "image", "inspect", image], capture_output=True, text=True).stdout)[0]
        images[image] = {"id": data["Id"], "repo_digests": data.get("RepoDigests", []), "architecture": data["Architecture"], "os": data["Os"]}
    resources = json.loads(command(["docker", "info", "--format", '{{json .}}'], capture_output=True, text=True).stdout)
    workers = json.loads(compose(state, "exec", "-T", "app", "php", "-r", '$j=json_decode(file_get_contents("http://127.0.0.1:2019/config/"),true); echo json_encode($j["apps"]["frankenphp"]["workers"]);', capture=True).stdout)
    if len(workers) != 1 or workers[0].get("num") != 4:
        raise RuntimeError("Live FrankenPHP worker count differs from protocol")
    evidence = {"frozen_at": stamp(), "upstream_commit": PIN, "workload_sha256": hashlib.sha256(workload(state).read_bytes()).hexdigest(), "harness_sha256": files, "common_config_sha256": common_config_hash(state), "images": images, "docker_resources": {k: resources.get(k) for k in ("NCPU", "MemTotal", "OSType", "Architecture", "OperatingSystem", "KernelVersion", "ServerVersion")}, "live_frankenphp_workers": workers, "order": "pair0 native/elide; pair1 elide/native; repeat alternating", "transport": "local private Docker HTTP; gzip minimum_length=1; same host app/database/generator"}
    (root / "protocol-manifest.json").write_text(json.dumps(evidence, indent=2) + "\n")
    print(root / "protocol-manifest.json")


def run(state, profile, pairs):
    if not all((pathlib.Path(state["root"]) / name).is_file() for name in ("parity.json", "preflight.json")):
        raise RuntimeError("Run setup, parity and preflight before timing")
    manifest = json.loads((pathlib.Path(state["root"]) / "protocol-manifest.json").read_text())
    for name, expected in manifest["harness_sha256"].items():
        if hashlib.sha256((HERE / name).read_bytes()).hexdigest() != expected:
            raise RuntimeError("Harness changed after protocol freeze: " + name)
    if common_config_hash(state) != manifest["common_config_sha256"]:
        raise RuntimeError("Shared server/database configuration changed after protocol freeze")
    for image, expected in manifest["images"].items():
        actual = command(["docker", "image", "inspect", "--format", "{{.Id}}", image], capture_output=True, text=True).stdout.strip()
        if actual != expected["id"]:
            raise RuntimeError("Image changed after protocol freeze: " + image)
    for pair in range(pairs):
        for mode in (("native", "elide") if pair % 2 == 0 else ("elide", "native")):
            start(state, mode)
            name = state["project"] + "-k6"
            destination = pathlib.Path(state["root"]) / f"{profile}-{pair:02d}-{mode}"
            destination.mkdir()
            command(["docker", "create", "--name", name, "--network", state["project"] + "_default", "--cpus=2", "--memory=8g", "--user", "0", "--entrypoint", "sh", state["project"] + ":k6", "-c", "mkdir -p /results; echo '{}' >/results/k6-config.json; k6 version >/results/k6-version.txt; date -u +%Y-%m-%dT%H:%M:%S.%3NZ >/results/start-utc.txt; k6 run --config /results/k6-config.json --include-system-env-vars=false --quiet --no-color --summary-mode full --summary-trend-stats 'avg,min,med,max,p(50),p(90),p(95),p(99),p(99.9)' --out json=/results/samples.json.gz --env BASE_URL=http://app:8000 --env PROFILE=" + profile + " /workload.js >/results/summary.txt; status=$?; date -u +%Y-%m-%dT%H:%M:%S.%3NZ >/results/end-utc.txt; exit $status"])
            try:
                command(["docker", "cp", workload(state), name + ":/workload.js"])
                shutil.copy2(workload(state), destination / "benchmark.js")
                (destination / "container-launch-utc.txt").write_text(stamp() + "\n")
                stats = subprocess.Popen(["docker", "stats", "--no-trunc", "--format", "{{json .}}", state["project"] + "-app-1", state["project"] + "-db-1", name], stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, text=True)
                def collect_stats():
                    with (destination / "docker-stats.jsonl").open("w") as stream:
                        for line in stats.stdout:
                            stream.write(json.dumps({"received_at": stamp(), "sample": json.loads(line)}) + "\n")
                collector = threading.Thread(target=collect_stats, daemon=True)
                collector.start()
                try:
                    result = subprocess.run(["docker", "start", "-a", name])
                finally:
                    stats.terminate()
                    stats.wait(timeout=10)
                    collector.join(timeout=10)
                (destination / "container-exit-utc.txt").write_text(stamp() + "\n")
                command(["docker", "cp", name + ":/results/.", destination])
                inspection = command(["docker", "inspect", name], capture_output=True, text=True).stdout
                (destination / "generator-inspect.json").write_text(inspection)
                if result.returncode or json.loads(inspection)[0]["State"]["ExitCode"]:
                    raise RuntimeError("k6 failed; retained evidence at " + str(destination))
            finally:
                command(["docker", "rm", "-f", name])


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("action", choices=("prepare", "setup", "parity", "preflight", "freeze", "run", "cleanup"))
    parser.add_argument("--state", type=pathlib.Path)
    parser.add_argument("--profile", choices=("ramp", "steady"), default="steady")
    parser.add_argument("--pairs", type=int, default=2)
    options = parser.parse_args()
    if options.action == "prepare":
        return prepare()
    if not options.state:
        parser.error("--state is required")
    state = json.loads(options.state.read_text())
    if options.action == "setup":
        setup(state)
    elif options.action == "parity":
        parity(state)
    elif options.action == "preflight":
        preflight(state)
    elif options.action == "freeze":
        freeze(state)
    elif options.action == "run":
        if options.pairs < 1:
            parser.error("--pairs must be positive")
        run(state, options.profile, options.pairs)
    else:
        compose(state, "down", "--volumes", "--remove-orphans")


if __name__ == "__main__":
    main()
