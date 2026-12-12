#!/usr/bin/env python3
"""Summarize pinned upstream k6 samples without loading the sample file into memory.

Rules: laravel/laravel-framework-benchmarking-2026 README at
820bd6cde24f4b7cd7d0956874f724309ea0cb3e, section 5. Durations for the
winning window are collected in a second streaming pass for exact interpolation.
"""

import argparse
import datetime as dt
import gzip
import json
import math
from pathlib import Path


def instant(value):
    return dt.datetime.fromisoformat(value.strip().replace("Z", "+00:00"))


def points(path):
    opener = gzip.open if path.suffix == ".gz" else open
    with opener(path, "rt", encoding="utf-8") as stream:
        for line_number, line in enumerate(stream, 1):
            try:
                item = json.loads(line)
                if item.get("type") == "Point":
                    yield item["metric"], item["data"]
            except (ValueError, KeyError, TypeError) as error:
                raise ValueError(f"{path}:{line_number}: invalid k6 sample: {error}") from error


def percentile(ordered, percentage):
    if not ordered:
        return None
    position = (len(ordered) - 1) * percentage / 100
    lower = math.floor(position)
    upper = math.ceil(position)
    return ordered[lower] + (ordered[upper] - ordered[lower]) * (position - lower)


def summarize(directory, profile):
    start = instant((directory / "start-utc.txt").read_text(encoding="utf-8"))
    end = instant((directory / "end-utc.txt").read_text(encoding="utf-8"))
    if start.tzinfo is None or end.tzinfo is None or end <= start:
        raise ValueError(f"{directory}: require increasing timezone-aware start/end timestamps")
    samples = directory / "samples.json.gz"
    if not samples.is_file():
        samples = directory / "samples.json"
    full_count = int((end - start).total_seconds() // 10)
    windows = [{"index": index, "successful_requests": 0, "http_failures": 0,
                "failed_checks": 0, "dropped_arrivals": 0}
               for index in range(full_count)]
    totals = {"successful_requests": 0, "http_failures": 0, "failed_checks": 0,
              "dropped_arrivals": 0, "http_5xx": 0, "timeouts_error_code_1050": 0}

    def bucket(data):
        timestamp = instant(data["time"])
        if timestamp.tzinfo is None:
            raise ValueError("sample timestamp must include timezone")
        index = math.floor((timestamp - start).total_seconds() / 10)
        return windows[index] if 0 <= index < full_count else None

    for metric, data in points(samples):
        if metric not in ("http_req_failed", "checks", "dropped_iterations"):
            continue
        tags = data.get("tags", {})
        if metric != "dropped_iterations" and tags.get("phase") != "load":
            continue
        window = bucket(data)
        value = data["value"]
        if metric == "dropped_iterations":
            key, count = "dropped_arrivals", value
        elif metric == "checks":
            key, count = "failed_checks", 1 if value == 0 else 0
        else:
            if value not in (0, 1):
                raise ValueError("http_req_failed must have value zero or one")
            key, count = ("successful_requests" if value == 0 else "http_failures"), 1
            status = str(tags.get("status", ""))
            if status.isdigit() and 500 <= int(status) <= 599:
                totals["http_5xx"] += 1
            if str(tags.get("error_code", "")) == "1050":
                totals["timeouts_error_code_1050"] += 1
        totals[key] += count
        if window is not None:
            window[key] += count

    eligible = [window for window in windows
                if profile == "steady" or window["http_failures"] == 0]
    # max retains the first item on equal keys, giving the required earliest tie.
    winner = max(eligible, key=lambda window: window["successful_requests"], default=None)
    selected = None
    if winner is not None:
        selected = dict(winner)
        selected["start_utc"] = (start + dt.timedelta(seconds=winner["index"] * 10)).isoformat()
        selected["end_utc"] = (start + dt.timedelta(seconds=(winner["index"] + 1) * 10)).isoformat()
        selected["successful_rps"] = winner["successful_requests"] / 10
        durations = []
        for metric, data in points(samples):
            if metric != "http_req_duration" or data.get("tags", {}).get("phase") != "load":
                continue
            window = bucket(data)
            if window is not None and window["index"] == winner["index"]:
                durations.append(data["value"])
        durations.sort()
        selected["duration_samples_including_failures"] = len(durations)
        selected["latency_ms_including_failures"] = {
            f"p{percentage}": percentile(durations, percentage) for percentage in (50, 95, 99)
        }
    return {"run_directory": str(directory.resolve()), "profile": profile,
            "start_utc": start.isoformat(), "end_utc": end.isoformat(),
            "full_window_count": full_count, "whole_run": totals,
            "selected_window": selected,
            "selection": "most successes; earliest tie" if profile == "steady"
            else "most successes among zero-HTTP-failure full windows; earliest tie",
            "note": "HTTP outcomes and checks filter phase=load; drops include every phase. "
                    "Partial windows are excluded from selection, but included in whole-run totals."}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--profile", choices=("ramp", "steady"), required=True)
    parser.add_argument("directories", type=Path, nargs="+")
    arguments = parser.parse_args()
    try:
        result = [summarize(directory, arguments.profile) for directory in arguments.directories]
    except (OSError, ValueError, KeyError, TypeError) as error:
        parser.exit(2, f"summarize: {error}\n")
    print(json.dumps(result, indent=2, allow_nan=False))


if __name__ == "__main__":
    main()
