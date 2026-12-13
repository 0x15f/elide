"""Replay the format 83, 95 and 96 failures and the format 97 correction."""
from pathlib import Path
import json
import subprocess
import tempfile

HERE = Path(__file__).resolve().parent
VERSIONS = {
    83: ('e799701a4302d696768024b88521693a0abcafbc', ['right', 'decoy', 'decoy']),
    95: ('26517c5a1bf069ff3cb114245507d68f5e1b5f1f', ['right', 'decoy', 'decoy']),
    96: ('21502867bb453bc8823a8861bf75d532e0aa9f94', ['right', 'right', 'decoy']),
    97: ('0a7cbc8cb3a50ee45583b406433e9c68d504712f', ['right', 'right', 'right']),
}
RUNTIME = {
    'php': '8.5.13',
    'framework': '7129f8a374a0fa604800440050edb827a3d9113e',
    'parser': '95d3450d7b8421795182fb4e310aa3c949423fa7',
}


def source(root, commit):
    git = ['git', '--no-replace-objects']
    entries = subprocess.check_output([*git, 'ls-tree', '-rz', commit, '--', 'src'])
    objects = {}
    for entry in entries.rstrip(b'\0').split(b'\0'):
        header, name = entry.split(b'\t', 1)
        mode, kind, obj = header.split()
        path = Path(name.decode())
        if kind != b'blob' or mode != b'100644' or path.parts[0] != 'src' or '..' in path.parts:
            raise ValueError('Unexpected file in source tree')
        objects[path] = obj
    blobs = subprocess.check_output([*git, 'cat-file', '--batch'], input=b'\n'.join(objects.values()) + b'\n')
    for path, obj in objects.items():
        header, _, blobs = blobs.partition(b'\n')
        actual, kind, size = header.split()
        length = int(size)
        if (actual, kind) != (obj, b'blob') or blobs[length:length + 1] != b'\n':
            raise ValueError('Unexpected blob')
        (root / path).parent.mkdir(parents=True, exist_ok=True)
        (root / path).write_bytes(blobs[:length])
        blobs = blobs[length + 1:]
    if blobs:
        raise ValueError('Extra Git output')


def replay(version, commit, observed):
    with tempfile.TemporaryDirectory(prefix='elide-alias-') as scratch:
        root = Path(scratch).resolve()
        source(root, commit)
        for mode in ('build', 'native', 'compiled'):
            process = subprocess.run(['php', HERE / 'probe.php', root, mode], capture_output=True,
                                     check=True, timeout=30)
            if process.stderr:
                raise ValueError('Unexpected diagnostic')
            keys = ['right'] * 3 if mode == 'native' else observed
            results = [] if mode == 'build' else [[k + i for k in keys] for i in ('1', '2')]
            row = json.loads(process.stdout)
            if row != dict(RUNTIME, mode=mode, format=version, results=results):
                raise ValueError(f'Unexpected runtime or outcome for {commit} {mode}: {row}')
            if mode != 'build':
                print(version, mode, results)


if __name__ == '__main__':
    for version, (commit, expected) in VERSIONS.items():
        replay(version, commit, expected)
