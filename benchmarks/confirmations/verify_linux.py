"""Offline integrity and arithmetic check for both published Linux confirmations."""
import hashlib
import json
from pathlib import Path
import sys

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "tools/confirmation"))
from audit import audit


def verify(candidate, count):
    bundle = ROOT / f"docs/experiments/results/linux-confirmation-{candidate}"
    manifest = json.loads((bundle / "manifest.json").read_text())
    records = manifest["verbatim_records"]
    if len({row["file"] for row in records}) != count or len(records) != count:
        raise ValueError("Incomplete or duplicate record inventory")
    for record in records:
        path = bundle / record["file"]
        if path.is_symlink() or bundle not in path.resolve().parents:
            raise ValueError("Unexpected record path")
        data = path.read_bytes()
        if (len(data) != record["original_bytes"]
                or hashlib.sha256(data).hexdigest() != record["original_sha256"]):
            raise ValueError(path)
    result = bundle / "attempt/result"

    def load(name):
        return json.loads((result / (name + ".json")).read_bytes())

    recomputed = audit(load("kernel"), load("socket"), load("ready-copy"))
    recomputed["approval_sha256"] = hashlib.sha256((result / "approval-record.json").read_bytes()).hexdigest()
    if recomputed != load("audit"):
        raise ValueError("Audit or approval differs")
    for stage in ("kernel", "socket"):
        current = recomputed[stage]
        if current != load("formal-decision")[stage]:
            raise ValueError(f"Published {stage} statistics differ")
        print(stage, json.dumps(current, indent=2))
    passed = all(recomputed[s]["criterion_met"] for s in ("kernel", "socket"))
    if passed != load("formal-decision")["target_met"]:
        raise ValueError("Combined decision differs")
    print(f"{candidate} {count} records verified. Both lower bounds meet 1.60:", passed)


if __name__ == "__main__":
    verify("1c86a9a", 185)
    verify("4fb6ba9", 187)
