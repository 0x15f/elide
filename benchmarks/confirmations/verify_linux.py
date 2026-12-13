"""Offline integrity and arithmetic check for published Linux confirmations and preflight failures."""
import hashlib
import json
from pathlib import Path
import sys

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "tools/confirmation"))
from audit import audit


def inventory(candidate, count, manifest_sha256=None):
    bundle = ROOT / f"docs/experiments/results/linux-confirmation-{candidate}"
    raw = (bundle / "manifest.json").read_bytes()
    if manifest_sha256 is not None and hashlib.sha256(raw).hexdigest() != manifest_sha256:
        raise ValueError("Evidence manifest differs")
    manifest = json.loads(raw)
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
    return bundle


def verify_preflight_failure():
    bundle = inventory("37445a6", 2, "b1544b8ceec186a445b0d23d0ad668e16e36cd6f2fa4e28d2a02512e586c2759")
    status = (bundle / "cleanup-status.json").read_bytes()
    cleanup = json.loads((bundle / "cleanup-manifest.json").read_bytes())
    if cleanup["files"] != {"cleanup-status.json": {
        "sha256": hashlib.sha256(status).hexdigest(), "bytes": len(status)
    }}:
        raise ValueError("Preflight cleanup inventory differs")
    record = json.loads(status)
    if (record["run_id"] != "49069715460" or record["status"] != "NO-OWNED-RUNTIME-RECORDED"
            or record["target_cid"] is not None or record["prepared_proof_overwritten"] is not False):
        raise ValueError("Expected source rejection before runtime creation")
    print("37445a6 source preflight failed. Both cleanup records verified. No measurements.")


def verify(candidate, count, manifest_sha256=None):
    bundle = inventory(candidate, count, manifest_sha256)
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
    verify_preflight_failure()
    verify("3eb78bb", 199, "620f11b42978dde9bf5d0de5b2d12fa2d08ae42e7540591127893627bcd4ca6e")
