"""Pure evidence validation. Shared runner owns all execution and persistence."""

SELECTORS = {
    "events:interfaces": "events-eligible",
    "events:queue-policy": "events-eligible",
    "jobs:traits": "jobs-eligible",
}


def compare_modes(native, production, diagnostic, instrumentation):
    """Validate decoded fresh-process outputs; return a JSON-safe gate summary."""
    for output, mode in zip((native, production, diagnostic), ("native", "production", "diagnostic")):
        if not isinstance(output, dict):
            raise ValueError(f"events/jobs {mode}: output must be an object")
        evidence = output.get("evidence")
        if not isinstance(evidence, dict) or evidence.get("mode") != mode:
            raise ValueError(f"events/jobs {mode}: incorrect mode evidence")
        if not isinstance(output.get("behavior"), dict):
            raise ValueError(f"events/jobs {mode}: behavior must be an object")
        snapshots = evidence.get("snapshots")
        if not isinstance(snapshots, dict):
            raise ValueError(f"events/jobs {mode}: snapshots must be an object")
        for phase, counts in snapshots.items():
            if not isinstance(phase, str) or not isinstance(counts, dict):
                raise ValueError(f"events/jobs {mode}: malformed phase counters")
            for key, count in counts.items():
                if not isinstance(key, str) or type(count) is not int or count < 0:
                    raise ValueError(f"events/jobs {mode}: counters must be nonnegative integers")
        if mode != "diagnostic" and any(snapshots.values()):
            raise ValueError(f"events/jobs {mode}: contaminated normal output")
    if native["behavior"] != production["behavior"]:
        raise ValueError("events/jobs untouched production parity failed")
    if native["behavior"] != diagnostic["behavior"]:
        raise ValueError("events/jobs diagnostic parity failed")
    if not isinstance(instrumentation, dict):
        raise ValueError("events/jobs instrumentation must be an object")
    injections = instrumentation.get("injections")
    if not isinstance(injections, dict) or set(injections) != set(SELECTORS):
        raise ValueError("events/jobs instrumentation selector inventory differs")
    for key, count in injections.items():
        if type(count) is not int or count != 1:
            raise ValueError(f"events/jobs selector must have one exact source match: {key}")
    files = instrumentation.get("files")
    expected_files = {"framework/Dispatcher.php", "framework/BusDispatcher.php"}
    if not isinstance(files, dict) or set(files) != expected_files:
        raise ValueError("events/jobs instrumentation file inventory differs")
    def digest(value):
        return isinstance(value, str) and len(value) == 64 and all(c in "0123456789abcdef" for c in value)
    for hashes in files.values():
        if not isinstance(hashes, dict) or not digest(hashes.get("original")) or not digest(hashes.get("diagnostic")):
            raise ValueError("events/jobs instrumentation file hashes malformed")
        if hashes["original"] == hashes["diagnostic"]:
            raise ValueError("events/jobs diagnostic file was not changed")
    for name in ("original_manifest_sha256", "diagnostic_manifest_sha256"):
        if not digest(instrumentation.get(name)):
            raise ValueError("events/jobs instrumentation manifest hash malformed")
    if instrumentation["diagnostic_manifest_sha256"] != diagnostic["evidence"].get("manifest_sha256"):
        raise ValueError("events/jobs diagnostic manifest evidence differs")
    actual = {}
    phases = diagnostic["evidence"]["snapshots"]
    for key, phase in SELECTORS.items():
        counts = phases.get(phase)
        if not isinstance(counts, dict):
            raise ValueError(f"events/jobs eligible phase absent: {phase}")
        count = counts.get(key)
        if type(count) is not int or count <= 0:
            raise ValueError(f"events/jobs actual eligible branch absent: {key}")
        actual[key] = count
    return {
        "extension": "events-jobs",
        "native_production_parity": True,
        "native_diagnostic_parity": True,
        "actual_selector_counts": actual,
        "claim": "real synchronous queue roundtrip and recorded enqueue intent; no async worker lifecycle",
    }
