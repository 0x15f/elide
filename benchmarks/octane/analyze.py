"""Validate the complete fixed sample before estimating Elide/rawdog throughput."""

import argparse
import json
import math
import pathlib
import re
import statistics

from run_arm import validate

PAIRS = 20
CRITICAL = 1.96
EXPECTED = {
    "status": "ok",
    "phase": "complete",
    "concurrency": 8,
    "verified": 5000,
    "warmup": 256,
    "warmup_sha256": "8edc65fdc0db183de28227223b61b813a46780cb2f357ca65ac54f42e5b60540",
    "response_sha256": "7289505abf5cb41a0c74ed76eedf3f473914681206cc2420ba72add72f83d261",
}


def schedule():
    for pair in range(PAIRS):
        for arm in (("rawdog", "elide") if pair % 2 == 0 else ("elide", "rawdog")):
            yield pair, arm


def sample(folder, arm):
    if (folder / "exit").read_text().strip() != "0":
        raise ValueError(f"{folder}: worker did not exit successfully")
    health = json.loads((folder / "health.json").read_text())
    after = json.loads((folder / "after.json").read_text())
    validate(health, arm)
    validate(after, arm)
    if health != after:
        raise ValueError(f"{folder}: worker changed during sample")
    result = json.loads((folder / "result.json").read_text())
    if set(result) != set(EXPECTED) | {"generation", "elapsed_ns"}:
        raise ValueError(f"{folder}: unexpected client fields")
    for key, value in EXPECTED.items():
        if type(result[key]) is not type(value) or result[key] != value:
            raise ValueError(f"{folder}: invalid {key}")
    generation = result["generation"]
    if not isinstance(generation, str) or not re.fullmatch(r"%d-[0-9a-f]{12}" % health["pid"], generation):
        raise ValueError(f"{folder}: invalid worker generation or PID")
    elapsed = result["elapsed_ns"]
    if type(elapsed) is not int or elapsed <= 0:
        raise ValueError(f"{folder}: invalid elapsed time")
    return health, generation, elapsed


def analyze(root):
    folders = {path.name for path in root.iterdir() if path.is_dir()}
    if folders != {f"{pair:02}-{arm}" for pair, arm in schedule()}:
        raise ValueError("Expected exactly the scheduled sample directories")
    database = (root / "database.sha256").read_text().strip()
    if not re.fullmatch("[0-9a-f]{64}", database):
        raise ValueError("Invalid database digest")
    times = {"rawdog": [], "elide": []}
    workloads = {}
    generations = set()
    buffers = set()
    for pair, arm in schedule():
        folder = root / f"{pair:02}-{arm}"
        health, generation, elapsed = sample(folder, arm)
        if generation in generations:
            raise ValueError(f"{folder}: reused worker generation")
        generations.add(generation)
        buffers.add(health["jit_buffer_size"])
        digest = health["workload_sha256"]
        if workloads.setdefault(arm, digest) != digest:
            raise ValueError(f"{folder}: workload changed within arm")
        times[arm].append(elapsed)
    if workloads["rawdog"] == workloads["elide"] or len(buffers) != 1:
        raise ValueError("Expected distinct arm sources and one shared JIT buffer size")

    # Equal request counts make Elide/rawdog throughput the inverse elapsed ratio.
    ratios = [a / b for a, b in zip(times["rawdog"], times["elide"], strict=True)]
    logs = list(map(math.log, ratios))
    center = statistics.mean(logs)
    deviation = statistics.stdev(logs)
    lower = math.exp(center - CRITICAL * deviation / math.sqrt(PAIRS))
    return {
        "pairs": PAIRS,
        "verified": 2 * PAIRS * EXPECTED["verified"],
        "warmup": 2 * PAIRS * EXPECTED["warmup"],
        "database_sha256": database,
        "workload_sha256": workloads,
        "paired_speedups": ratios,
        "geometric_mean": math.exp(center),
        "log_sample_sd": deviation,
        "critical": CRITICAL,
        "conservative_lower_95": lower,
        "improvement": lower > 1.0,
        "noninferiority": lower >= 0.95,
        "median_rps": {
            arm: statistics.median(EXPECTED["verified"] * 1_000_000_000 / ns for ns in durations)
            for arm, durations in times.items()
        },
    }


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("results", type=pathlib.Path)
    print(json.dumps(analyze(parser.parse_args().results), indent=2, allow_nan=False))
