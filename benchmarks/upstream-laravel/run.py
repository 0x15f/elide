#!/usr/bin/env python3
"""Isolated official Laravel benchmark. Setup/parity are separate from load runs."""
import argparse
import datetime
import gzip
import hashlib
import json
import math
import os
import pathlib
import secrets
import shutil
import subprocess
import tempfile
import time
import urllib.request

HERE = pathlib.Path(__file__).resolve().parent
PIN = "820bd6cde24f4b7cd7d0956874f724309ea0cb3e"
URL = "https://github.com/laravel/laravel-framework-benchmarking-2026.git"
WORKLOAD_SHA256 = "29e9c9deea8cf5d71d650011139c5f516e92e4a97418e78d97a6c0bcaa8c0ead"


def logging_policy():
    return {"driver": "json-file", "options": {"max-size": "10m", "max-file": "3"}}


def validate_logging_policy(policy):
    if policy != logging_policy():
        raise ValueError("Owned Docker diagnostic logs require exact json-file/10m/3 policy")


def generator_logging_arguments():
    policy = logging_policy()
    return ["--log-driver", policy["driver"], "--log-opt", "max-size=10m", "--log-opt", "max-file=3"]


def validate_logging_candidate(current, candidate):
    if set(current["services"]) != {"app", "db"}:
        raise ValueError("Logging policy is limited to the two owned benchmark services")
    expected = json.loads(json.dumps(current))
    for role in ("app", "db"):
        validate_logging_policy(candidate["services"][role].get("logging"))
        expected["services"][role]["logging"] = logging_policy()
    if candidate != expected:
        raise ValueError("Candidate changes more than the owned Docker logging policy")


def prepare_logging_policy(state):
    current = json.loads(pathlib.Path(state["compose"]).read_text())
    candidate = json.loads(json.dumps(current))
    for role in ("app", "db"):
        candidate["services"][role]["logging"] = logging_policy()
    validate_logging_candidate(current, candidate)
    path = pathlib.Path(state["root"]) / ("compose-logging-candidate-" + secrets.token_hex(6) + ".json")
    durable_json(path, candidate)
    path.chmod(0o600)
    return path


def archive_owned_logs(state, execute=None, compose_execute=None):
    execute = execute or command
    compose_execute = compose_execute or compose
    if not state["project"].startswith("elide-bench-"):
        raise ValueError("Refusing non-benchmark log ownership")
    directory = pathlib.Path(tempfile.mkdtemp(prefix="owned-logs-", dir=state["root"]))
    metadata = {"started_at": stamp(), "scope": "All currently available owned Docker logs; rotated older diagnostics may be unavailable", "roles": {}}
    for role in ("app", "db"):
        identifier = compose_execute(state, "ps", "-a", "-q", role, capture=True).stdout.strip()
        if not identifier:
            metadata["roles"][role] = {"status": "not-present-no-existing-logs"}
            continue
        if len(identifier.splitlines()) != 1:
            raise RuntimeError("Expected one owned container for log archival: " + role)
        inspected = json.loads(execute(["docker", "inspect", identifier], capture_output=True, text=True).stdout)[0]
        labels = inspected.get("Config", {}).get("Labels", {})
        if labels.get("com.docker.compose.project") != state["project"] or labels.get("com.docker.compose.service") != role:
            raise RuntimeError("Container log ownership mismatch")
        with (directory / (role + ".stdout.log")).open("xb") as out, (directory / (role + ".stderr.log")).open("xb") as err:
            execute(["docker", "logs", "--timestamps", identifier], stdout=out, stderr=err)
            for stream in (out, err):
                stream.flush()
                os.fsync(stream.fileno())
        metadata["roles"][role] = {"container_id": inspected["Id"], "image_id": inspected["Image"], "logging": inspected["HostConfig"]["LogConfig"], "state": {key: inspected["State"].get(key) for key in ("Running", "Status", "StartedAt", "FinishedAt", "ExitCode", "OOMKilled")}}
    metadata["finished_at"] = stamp()
    metadata["sha256"] = {path.name: file_sha256(path) for path in directory.glob("*.log")}
    durable_json(directory / "archive.json", metadata)
    return directory


def apply_logging_policy(state, candidate, execute=None, compose_execute=None, archive=None):
    execute = execute or command
    compose_execute = compose_execute or compose
    archive = archive or archive_owned_logs
    live = pathlib.Path(state["compose"])
    current = json.loads(live.read_text())
    proposed = json.loads(pathlib.Path(candidate).read_text())
    validate_logging_candidate(current, proposed)
    parent_evidence = pathlib.Path(tempfile.mkdtemp(prefix="pre-logging-policy-", dir=state["root"]))
    retained = {}
    for name in ("protocol-manifest.json", "parity.json", "preflight.json", "runtime.json", "seed-counts.json"):
        source = pathlib.Path(state["root"]) / name
        if source.is_file():
            shutil.copy2(source, parent_evidence / name)
            retained[name] = file_sha256(parent_evidence / name)
    durable_json(parent_evidence / "sha256.json", retained)
    # Complete archival is a prerequisite; a failure leaves the live config untouched.
    saved = archive(state, execute=execute, compose_execute=compose_execute)
    backup = pathlib.Path(state["root"]) / ("compose-before-logging-" + secrets.token_hex(6) + ".json")
    durable_json(backup, current)
    backup.chmod(0o600)
    durable_json(live, proposed)
    live.chmod(0o600)
    compose_execute(state, "up", "-d", "--wait", "--force-recreate", "db")
    compose_execute(state, "up", "-d", "--no-deps", "--force-recreate", "app")
    proof = effective_service_logging(state, execute)
    result = {"archive": str(saved), "parent_evidence": str(parent_evidence), "parent_sha256": retained, "previous_config": str(backup), "effective": proof}
    durable_json(pathlib.Path(state["root"]) / "logging-policy-transition.json", result)
    return result


def effective_service_logging(state, execute=None):
    execute = execute or command
    proof = {}
    for role in ("app", "db"):
        actual = json.loads(execute(["docker", "inspect", "--format", "{{json .HostConfig.LogConfig}}", state["project"] + "-" + role + "-1"], capture_output=True, text=True).stdout)
        normalized = {"driver": actual["Type"], "options": actual["Config"]}
        validate_logging_policy(normalized)
        proof[role] = actual
    return proof


def effective_generator_logging(name, execute=None):
    execute = execute or command
    actual = json.loads(execute(["docker", "inspect", "--format", "{{json .HostConfig.LogConfig}}", name], capture_output=True, text=True).stdout)
    validate_logging_policy({"driver": actual["Type"], "options": actual["Config"]})
    return actual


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
                "logging": logging_policy(),
                "environment": {"MYSQL_ROOT_PASSWORD": secrets.token_hex(24), "MYSQL_DATABASE": "chirper", "MYSQL_USER": "chirper", "MYSQL_PASSWORD": secrets.token_hex(24)},
                "volumes": ["mysql:/var/lib/mysql"],
                "healthcheck": {"test": ["CMD-SHELL", "mysqladmin ping -h 127.0.0.1 --silent"], "interval": "2s", "timeout": "2s", "retries": 90},
            },
            "app": {
                "build": {"context": str(context)}, "image": project + ":php",
                "cpus": 1, "mem_limit": "4g", "ports": ["127.0.0.1::8000"],
                "logging": logging_policy(),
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
    for role in ("app", "db"):
        validate_logging_policy(config["services"][role].get("logging"))
    archive_owned_logs(state)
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
        command(["docker", "create", "--name", name, "--network", state["project"] + "_default", *generator_logging_arguments(), "grafana/k6:2.3.0", "run", "--include-system-env-vars=false", "--env", "BASE_URL=http://app:8000", "--env", "PROFILE=steady", "/preflight.js"])
        try:
            log_proof = json.loads(command(["docker", "inspect", "--format", "{{json .HostConfig.LogConfig}}", name], capture_output=True, text=True).stdout)
            validate_logging_policy({"driver": log_proof["Type"], "options": log_proof["Config"]})
            durable_json(root / ("preflight-logging-" + mode + ".json"), log_proof)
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
    logging = effective_service_logging(state)
    for mode in ("native", "elide"):
        actual = json.loads((root / ("preflight-logging-" + mode + ".json")).read_text())
        validate_logging_policy({"driver": actual["Type"], "options": actual["Config"]})
        logging["generator-" + mode] = actual
    evidence = {"frozen_at": stamp(), "upstream_commit": PIN, "workload_sha256": hashlib.sha256(workload(state).read_bytes()).hexdigest(), "harness_sha256": files, "common_config_sha256": common_config_hash(state), "images": images, "docker_resources": {k: resources.get(k) for k in ("NCPU", "MemTotal", "OSType", "Architecture", "OperatingSystem", "KernelVersion", "ServerVersion")}, "live_frankenphp_workers": workers, "order": "pair0 native/elide; pair1 elide/native; repeat alternating", "transport": "local private Docker HTTP; gzip minimum_length=1; same host app/database/generator"}
    evidence["profile_change"] = "Docker diagnostic logging policy only; workload/runtime/primary evidence unchanged"
    transition = root / "logging-policy-transition.json"
    if transition.is_file():
        evidence["predecessor_manifest_sha256"] = json.loads(transition.read_text())["parent_sha256"].get("protocol-manifest.json")
    evidence["docker_logging"] = {"expected": logging_policy(), "effective": logging, "limitation": "Server diagnostics may rotate; HTTP outcomes/checks/drops come exclusively from uncapped primary k6 evidence"}
    (root / "protocol-manifest.json").write_text(json.dumps(evidence, indent=2) + "\n")
    print(root / "protocol-manifest.json")


def durable_json(path, value):
    temporary = path.with_name(path.name + ".tmp-" + secrets.token_hex(4))
    with temporary.open("x") as stream:
        stream.write(json.dumps(value, indent=2) + "\n")
        stream.flush()
        os.fsync(stream.fileno())
    temporary.replace(path)


def stop_optional_process(process, timeout=2):
    """Only signal the exact Popen child; cleanup never controls primary evidence."""
    result = {"pid": process.pid, "status": "unavailable-until-independently-validated"}
    try:
        if process.poll() is not None:
            result["exit_code"] = process.wait(timeout=timeout)
            return result
        process.terminate()
        try:
            result["exit_code"] = process.wait(timeout=timeout)
        except subprocess.TimeoutExpired:
            result["forced_kill"] = True
            process.kill()
            result["exit_code"] = process.wait(timeout=timeout)
    except Exception as error:
        result["cleanup_error"] = repr(error)
    return result


def file_sha256(path):
    digest = hashlib.sha256()
    with path.open("rb") as stream:
        while block := stream.read(1024 * 1024):
            digest.update(block)
    return digest.hexdigest()


def verify_primary_files(destination):
    required = ("start-utc.txt", "end-utc.txt", "summary.txt", "k6-version.txt", "k6-config.json", "workload-exit.json", "samples.json.gz", "k6.stderr.txt")
    for name in required:
        if not (destination / name).is_file():
            raise RuntimeError("Missing primary evidence: " + name)
    for name in required:
        with (destination / name).open("rb") as stream:
            os.fsync(stream.fileno())
    start_time = datetime.datetime.fromisoformat((destination / "start-utc.txt").read_text().strip().replace("Z", "+00:00"))
    end_time = datetime.datetime.fromisoformat((destination / "end-utc.txt").read_text().strip().replace("Z", "+00:00"))
    if start_time.tzinfo is None or end_time.tzinfo is None or end_time <= start_time:
        raise RuntimeError("Invalid run boundaries")
    if not (destination / "summary.txt").stat().st_size:
        raise RuntimeError("Empty primary summary")
    if not (destination / "k6-version.txt").read_text().startswith("k6 v2.3.0"):
        raise RuntimeError("Unexpected k6 version")
    if json.loads((destination / "k6-config.json").read_text()) != {}:
        raise RuntimeError("Nonempty generator configuration")
    workload_exit = json.loads((destination / "workload-exit.json").read_text())["k6_exit_code"]
    total = 0
    load_outcome = load_duration = False
    with gzip.open(destination / "samples.json.gz", "rt", encoding="utf-8") as stream:
        for line in stream:
            total += len(line.encode("utf-8"))
            if not line.strip():
                continue
            item = json.loads(line)
            if not isinstance(item, dict) or item.get("type") not in ("Metric", "Point") or not isinstance(item.get("metric"), str) or not isinstance(item.get("data"), dict):
                raise RuntimeError("Invalid k6 raw record structure")
            if item["type"] != "Point":
                continue
            data = item["data"]
            value = data.get("value")
            timestamp = datetime.datetime.fromisoformat(data["time"].replace("Z", "+00:00"))
            if timestamp.tzinfo is None or isinstance(value, bool) or not isinstance(value, (int, float)) or not math.isfinite(value) or not isinstance(data.get("tags", {}), dict):
                raise RuntimeError("Invalid k6 raw point")
            if data.get("tags", {}).get("phase") == "load":
                if item["metric"] == "http_req_failed":
                    if value not in (0, 1):
                        raise RuntimeError("Invalid HTTP outcome sample")
                    load_outcome = True
                if item["metric"] == "http_req_duration":
                    if value < 0:
                        raise RuntimeError("Invalid HTTP duration sample")
                    load_duration = True
    if not load_outcome or not load_duration:
        raise RuntimeError("Missing load-phase HTTP outcome/duration evidence")
    return {"gzip_integrity": True, "json_structure": True, "load_evidence_present": True, "uncompressed_bytes": total, "k6_exit_code": workload_exit,
            "sha256": {name: file_sha256(destination / name) for name in required}}


def current_freeze(state, execute=command):
    recorded = json.loads((pathlib.Path(state["root"]) / "protocol-manifest.json").read_text())
    current = {"at": stamp(), "harness_sha256": {}, "common_config_sha256": common_config_hash(state), "images": {}}
    for name in recorded["harness_sha256"]:
        current["harness_sha256"][name] = hashlib.sha256((HERE / name).read_bytes()).hexdigest()
    for image in recorded["images"]:
        current["images"][image] = execute(["docker", "image", "inspect", "--format", "{{.Id}}", image], capture_output=True, text=True).stdout.strip()
    logging_matches = True
    if "docker_logging" in recorded:
        current["docker_logging"] = effective_service_logging(state, execute)
        logging_matches = all(current["docker_logging"][role] == recorded["docker_logging"]["effective"][role] for role in ("app", "db"))
    current["matches_frozen_protocol"] = (current["harness_sha256"] == recorded["harness_sha256"]
        and current["common_config_sha256"] == recorded["common_config_sha256"]
        and all(current["images"][image] == identity["id"] for image, identity in recorded["images"].items()) and logging_matches)
    return current


def stop_failed_generator(name, execute=command):
    """Stop only this trial's exact container, retain it, and bound every CLI call."""
    result = {"container": name, "retained": True, "traffic_stopped": False}

    def action(kind, args, timeout):
        try:
            execute(args, capture_output=True, text=True, timeout=timeout)
            result[kind] = "succeeded"
            return True
        except Exception as error:
            result[kind + "_error"] = repr(error)
            return False

    if not action("stop", ["docker", "stop", "--time", "5", name], 10):
        action("kill", ["docker", "kill", name], 5)
    for attempt in range(2):
        try:
            inspected = execute(["docker", "inspect", name], capture_output=True, text=True, timeout=5)
            terminal = json.loads(inspected.stdout)[0]["State"]
            result["terminal_state"] = terminal
            if not terminal.get("Running", False):
                result["traffic_stopped"] = True
                break
            if attempt == 0 and "kill" not in result and "kill_error" not in result:
                action("kill", ["docker", "kill", name], 5)
        except Exception as error:
            result["inspect_error"] = repr(error)
            break
    return result


def run_trial(state, profile, pair, mode, destination, execute=command, spawn=subprocess.Popen):
    """Host files exist from container creation. Optional telemetry cannot discard them."""
    destination = pathlib.Path(destination).resolve()
    destination.mkdir(mode=0o700)  # Never overwrite any attempt, including failures.
    name = state["project"] + "-k6-" + secrets.token_hex(5)
    status = {"container": name, "profile": profile, "pair": pair, "mode": mode, "created_at": stamp(),
              "state": "preparing", "primary_verified": False, "container_retained": True,
              "telemetry": {"status": "unavailable-until-independently-validated"}}
    durable_json(destination / "status.json", status)
    created = False
    stats = None
    telemetry_streams = []
    failure = None
    shell = ("echo '{}' >/results/k6-config.json; k6 version >/results/k6-version.txt; "
             "date -u +%Y-%m-%dT%H:%M:%S.%3NZ >/results/start-utc.txt; "
             "k6 run --config /results/k6-config.json --include-system-env-vars=false --quiet --no-color "
             "--summary-mode full --summary-trend-stats 'avg,min,med,max,p(50),p(90),p(95),p(99),p(99.9)' "
             "--out json=/results/samples.json.gz --env BASE_URL=http://app:8000 --env PROFILE=" + profile +
             " /workload.js >/results/summary.txt 2>/results/k6.stderr.txt; status=$?; "
             "date -u +%Y-%m-%dT%H:%M:%S.%3NZ >/results/end-utc.txt; "
             "printf '{\"k6_exit_code\":%s}\\n' \"$status\" >/results/workload-exit.json; exit \"$status\"")
    try:
        shutil.copy2(workload(state), destination / "benchmark.js")
        creation = execute(["docker", "create", "--name", name, "--network", state["project"] + "_default",
            *generator_logging_arguments(),
            "--cpus=2", "--memory=8g", "--user", "0", "--mount", "type=bind,src=" + str(destination) + ",dst=/results",
            "--entrypoint", "sh", state["project"] + ":k6", "-c", shell], capture_output=True, text=True)
        created = True
        status["container_id"] = creation.stdout.strip()
        status["generator_logging"] = effective_generator_logging(name, execute)
        durable_json(destination / "logging-policy.json", status["generator_logging"])
        durable_json(destination / "status.json", status)
        execute(["docker", "cp", workload(state), name + ":/workload.js"])
        try:
            telemetry_streams = [(destination / "docker-stats.raw").open("wb"), (destination / "docker-stats.stderr").open("wb")]
            stats = spawn(["docker", "stats", "--no-trunc", "--format", "{{json .}}", state["project"] + "-app-1", state["project"] + "-db-1", name], stdout=telemetry_streams[0], stderr=telemetry_streams[1])
            status["telemetry"]["pid"] = stats.pid
        except Exception as error:
            status["telemetry"]["start_error"] = repr(error)
        status["state"] = "running"
        status["container_launch_utc"] = stamp()
        durable_json(destination / "status.json", status)
        with (destination / "container.stdout.txt").open("wb") as out, (destination / "container.stderr.txt").open("wb") as err:
            try:
                result = execute(["docker", "start", "-a", name], stdout=out, stderr=err)
                status["attach_exit_code"] = result.returncode
            except subprocess.CalledProcessError as error:
                status["attach_exit_code"] = error.returncode
                status["attach_error"] = repr(error)
            out.flush()
            err.flush()
            os.fsync(out.fileno())
            os.fsync(err.fileno())
        status["container_exit_observed_utc"] = stamp()
        inspection = execute(["docker", "inspect", name], capture_output=True, text=True).stdout
        durable_json(destination / "generator-inspect.json", json.loads(inspection))
        terminal = json.loads(inspection)[0]["State"]
        status["workload_exit_code"] = terminal["ExitCode"]
        status["oom_killed"] = terminal.get("OOMKilled", False)
        if status["oom_killed"]:
            raise RuntimeError("Generator was OOM killed; retain host evidence and container")
        if terminal.get("Running", False) or terminal.get("Status") not in ("exited", "dead"):
            raise RuntimeError("Generator is not terminal; retain container for recovery")
        status["primary"] = verify_primary_files(destination)
        status["primary_verified"] = True
        if status["attach_exit_code"] or terminal["ExitCode"] or status["primary"]["k6_exit_code"]:
            raise RuntimeError("Generator failed; host evidence retained")
        status["state"] = "completed"
    except BaseException as error:
        failure = error
        status["state"] = "failed"
        status["error"] = repr(error)
    finally:
        # Raw request evidence is already in the host bind, even if inspect fails.
        # Never parse telemetry during a workload or make its cleanup fatal.
        if stats is not None:
            status["telemetry"].update(stop_optional_process(stats))
        for stream in telemetry_streams:
            try:
                stream.flush()
                os.fsync(stream.fileno())
                stream.close()
            except Exception as error:
                status["telemetry"]["file_error"] = repr(error)
        try:
            after = current_freeze(state, execute)
            durable_json(destination / "postrun-freeze.json", after)
            if not after["matches_frozen_protocol"]:
                raise RuntimeError("Postrun source/configuration/image identity changed")
        except Exception as error:
            status["postrun_freeze_error"] = repr(error)
            status["state"] = "failed"
            if failure is None:
                failure = error
                status["error"] = repr(error)
        if created and failure is not None:
            status["failed_generator_cleanup"] = stop_failed_generator(name, execute)
        status["finalized_at"] = stamp()
        # Persist terminal status before cleanup; a host-write failure retains container.
        durable_json(destination / "status.json", status)
        if created and failure is None and status["primary_verified"]:
            try:
                execute(["docker", "rm", name])
                status["container_retained"] = False
            except Exception as error:
                status["container_cleanup_error"] = repr(error)
            durable_json(destination / "status.json", status)
    if failure is not None:
        raise failure
    return status


def run(state, profile, pairs):
    root = pathlib.Path(state["root"])
    if not all((root / name).is_file() for name in ("parity.json", "preflight.json")):
        raise RuntimeError("Run setup, parity and preflight before timing")
    before = current_freeze(state)
    if not before["matches_frozen_protocol"]:
        raise RuntimeError("Source, configuration or image changed after protocol freeze")
    attempt = root / ("attempt-" + profile + "-" + secrets.token_hex(6))
    attempt.mkdir(mode=0o700)
    durable_json(attempt / "prerun-freeze.json", before)
    shutil.copy2(root / "protocol-manifest.json", attempt / "protocol-manifest.json")
    overall = {"state": "running", "started_at": stamp(), "profile": profile, "pairs": pairs, "trials": []}
    durable_json(attempt / "attempt-status.json", overall)
    print("Attempt: " + str(attempt), flush=True)
    try:
        for pair in range(pairs):
            for mode in (("native", "elide") if pair % 2 == 0 else ("elide", "native")):
                start(state, mode)
                effective_service_logging(state)
                destination = attempt / f"{profile}-{pair:02d}-{mode}"
                trial = run_trial(state, profile, pair, mode, destination)
                overall["trials"].append({"mode": mode, "pair": pair, "directory": str(destination), "state": trial["state"]})
        overall["state"] = "completed"
    except BaseException as error:
        overall["state"] = "failed"
        overall["error"] = repr(error)
        raise
    finally:
        overall["finalized_at"] = stamp()
        finalization_error = None
        try:
            after = current_freeze(state)
            durable_json(attempt / "postrun-freeze.json", after)
            if not after["matches_frozen_protocol"]:
                raise RuntimeError("Post-attempt source/configuration/image identity changed")
        except Exception as error:
            overall["postrun_freeze_error"] = repr(error)
            overall["state"] = "failed"
            finalization_error = error
        durable_json(attempt / "attempt-status.json", overall)
        if finalization_error is not None:
            raise finalization_error


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("action", choices=("prepare", "setup", "parity", "preflight", "freeze", "prepare-logging", "apply-logging", "run", "cleanup"))
    parser.add_argument("--state", type=pathlib.Path)
    parser.add_argument("--profile", choices=("ramp", "steady"), default="steady")
    parser.add_argument("--pairs", type=int, default=2)
    parser.add_argument("--logging-config", type=pathlib.Path)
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
    elif options.action == "prepare-logging":
        print(prepare_logging_policy(state))
    elif options.action == "apply-logging":
        if not options.logging_config:
            parser.error("--logging-config is required")
        result = apply_logging_policy(state, options.logging_config)
        durable_json(pathlib.Path(state["root"]) / ("logging-apply-" + secrets.token_hex(6) + ".json"), result)
        print(json.dumps(result, indent=2))
    elif options.action == "run":
        if options.pairs < 1:
            parser.error("--pairs must be positive")
        run(state, options.profile, options.pairs)
    else:
        compose(state, "down", "--volumes", "--remove-orphans")


if __name__ == "__main__":
    main()
