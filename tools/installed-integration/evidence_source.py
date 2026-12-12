#!/usr/bin/env python3
"""Read immutable production hashes from available Git objects, never Composer VCS."""
from __future__ import annotations

import argparse
from functools import lru_cache
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess


def git(root: Path, *arguments: str, input_bytes: bytes | None = None) -> bytes:
    environment = dict(os.environ)
    environment.update({"GIT_NO_LAZY_FETCH": "1", "GIT_NO_REPLACE_OBJECTS": "1",
                        "GIT_OPTIONAL_LOCKS": "0", "GIT_TERMINAL_PROMPT": "0"})
    result = subprocess.run(["git", "--no-replace-objects", "-C", str(root), *arguments],
                            input=input_bytes, capture_output=True, env=environment, timeout=30)
    if result.returncode != 0:
        raise ValueError("Historical evidence source is unavailable; fetch full repository history before validation")
    return result.stdout


@lru_cache(maxsize=32)
def source_blobs(root: Path, commit: str) -> dict[str, bytes]:
    if re.fullmatch(r"[a-f0-9]{40}", commit) is None:
        raise ValueError("Historical evidence requires an exact 40-hex source commit")
    if git(root, "cat-file", "-t", commit).strip() != b"commit":
        raise ValueError("Historical source identity must name a commit, not a tree or blob")
    tree = git(root, "ls-tree", "-rz", "--full-tree", commit, "--", "src", "bin", "composer.json")
    entries = []
    for entry in tree.split(b"\0"):
        if not entry:
            continue
        header, path = entry.split(b"\t", 1)
        mode, kind, object_id = header.split()
        if kind != b"blob" or mode not in (b"100644", b"100755"):
            raise ValueError("Historical production inventory contains unsupported non-file entries")
        entries.append((path.decode("utf-8"), object_id))
    if not entries or "composer.json" not in {path for path, _ in entries}:
        raise ValueError("Historical production inventory is incomplete")
    data = git(root, "cat-file", "--batch", input_bytes=b"\n".join(object_id for _, object_id in entries) + b"\n")
    position = 0
    files = {}
    for path, expected_id in entries:
        end = data.index(b"\n", position)
        object_id, kind, size = data[position:end].split()
        if object_id != expected_id or kind != b"blob":
            raise ValueError("Historical source object identity mismatch")
        position = end + 1
        length = int(size)
        content = data[position:position + length]
        position += length
        if len(content) != length or data[position:position + 1] != b"\n":
            raise ValueError("Truncated historical source object")
        position += 1
        files[path] = content
    if position != len(data):
        raise ValueError("Unexpected historical source object output")
    return files


def source_inventory(root: Path, commit: str) -> dict[str, str]:
    return {path: hashlib.sha256(content).hexdigest() for path, content in source_blobs(root.resolve(), commit).items()}


def cached_protocol_inventory(root: Path, commit: str) -> dict[str, str]:
    source_inventory(root, commit)  # Also rejects missing/non-commit identities.
    prefix = "tools/installed-integration/extensions/cached-boot/"
    names = {"install.php", "prepare.php", "probe.php", "instrument.php", "compare.py", "README.md"}
    tree = git(root, "ls-tree", "-z", commit, "--", *(prefix + name for name in sorted(names)))
    hashes = {}
    for entry in tree.split(b"\0"):
        if not entry:
            continue
        header, path = entry.split(b"\t", 1)
        mode, kind, object_id = header.split()
        if mode not in (b"100644", b"100755") or kind != b"blob":
            raise ValueError("Cached protocol source must contain only regular files")
        name = path.decode("utf-8").removeprefix(prefix)
        hashes[name] = hashlib.sha256(git(root, "cat-file", "blob", object_id.decode("ascii"))).hexdigest()
    if set(hashes) != names:
        raise ValueError("Cached protocol source inventory is incomplete")
    return hashes


def compiler_header(root: Path, commit: str) -> dict:
    source = source_blobs(root.resolve(), commit)["src/Compiler/Compiler.php"].decode("utf-8")
    version = re.search(r"public const VERSION = '([^']+)'", source)
    format_ = re.search(r"public const FORMAT = (\d+)", source)
    if version is None or format_ is None:
        raise ValueError("Historical compiler version/format is unavailable")
    return {"version": version.group(1), "format": int(format_.group(1))}


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--repo", type=Path, default=Path(__file__).resolve().parents[2])
    parser.add_argument("--commit", required=True)
    parser.add_argument("--compiler-header", action="store_true")
    parser.add_argument("--metadata", action="store_true")
    args = parser.parse_args()
    value = compiler_header(args.repo, args.commit) if args.compiler_header else source_inventory(args.repo, args.commit)
    if args.metadata:
        value = {"source_commit": args.commit, "files": source_inventory(args.repo, args.commit), "compiler": compiler_header(args.repo, args.commit)}
    print(json.dumps(value, sort_keys=True))


if __name__ == "__main__":
    main()
