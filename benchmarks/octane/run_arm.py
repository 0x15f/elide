"""Run one Octane sample in a fresh, network-isolated container."""

import argparse
import http.client
import json
import os
import pathlib
import re
import subprocess
import time

PORT = 18081


def validate(health, arm):
    if arm not in ("rawdog", "elide"):
        raise ValueError("Invalid arm")
    extension = os.environ.get("OCTANE_EXTENSION", "swoole")
    version = {"swoole": "6.3.1", "openswoole": "26.11.1"}.get(extension)
    if version is None:
        raise ValueError("Unknown Octane extension")
    baseline = arm == "rawdog"
    expected = {
        "php": "8.5.13",
        extension: version,
        "octane": "v2.27.0",
        "rawdog_installed": baseline,
        "rawdog_function": baseline,
        "elide_installed": not baseline,
        "app_class": r"Illuminate\Foundation\Application" if baseline else r"Elide\Generated\Application",
        "opcache": True,
        "jit": True,
        "jit_kind": 5,
        "raw_compiled": not baseline,
        "rawdog_calls": 3 if baseline else 0,
    }
    if not isinstance(health, dict) or set(health) != set(expected) | {"pid", "jit_buffer_size", "workload_sha256"}:
        raise ValueError("Unexpected health response fields")
    for key, value in expected.items():
        if type(health[key]) is not type(value) or health[key] != value:
            raise ValueError(f"Unexpected {arm} worker {key}: {health[key]!r}")
    if type(health["pid"]) is not int or health["pid"] <= 0:
        raise ValueError("Missing worker PID")
    size = health["jit_buffer_size"]
    if type(size) is not int or not 63 * 1024**2 <= size <= 64 * 1024**2:
        raise ValueError("Unexpected tracing JIT buffer size")
    digest = health["workload_sha256"]
    if not isinstance(digest, str) or not re.fullmatch("[0-9a-f]{64}", digest):
        raise ValueError("Invalid workload hash")


def healthcheck(server, arm, path, startup=False):
    connection = http.client.HTTPConnection("127.0.0.1", PORT, timeout=5)
    deadline = time.monotonic() + 20
    try:
        while True:
            if server.poll() is not None:
                raise RuntimeError(f"Octane exited with status {server.returncode}")
            try:
                connection.connect()
                break
            except ConnectionRefusedError:
                if not startup or time.monotonic() >= deadline:
                    raise
                time.sleep(0.1)
        connection.request("GET", "/bench/health", headers={"Accept": "application/json"})
        response = connection.getresponse()
        body = response.read()
        with path.open("xb") as stream:
            stream.write(body)
        if response.status != 200:
            raise RuntimeError(f"Health check returned HTTP {response.status}")
        health = json.loads(body)
        validate(health, arm)
        return health
    finally:
        connection.close()


def run(arm, directory, ownership=False):
    result = directory / "result.json"
    server = subprocess.Popen(["sh", "/opt/octane/start.sh", arm, str(PORT)])
    try:
        before = healthcheck(server, arm, directory / "health.json", startup=True)
        subprocess.run(
            ["python3", "/scripts/client.py", "--port", str(PORT), "--output", result],
            check=True, timeout=180,
        )
        after = healthcheck(server, arm, directory / "after.json")
        generation = json.loads(result.read_text())["generation"]
        if before != after or not generation.startswith(f"{before['pid']}-"):
            raise RuntimeError("Worker identity or runtime changed during sample")
        if ownership:
            from ownership import inspect_worker
            inspect_worker(arm, directory, PORT, generation, before["pid"])
    finally:
        if server.poll() is None:
            server.terminate()
            try:
                server.wait(timeout=20)
            except subprocess.TimeoutExpired:
                server.kill()
                server.wait()
                raise


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("arm", choices=("rawdog", "elide"))
    parser.add_argument("directory", type=pathlib.Path)
    parser.add_argument("--ownership", action="store_true")
    args = parser.parse_args()
    run(args.arm, args.directory, args.ownership)
