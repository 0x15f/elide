"""Rebuild and test one reviewed, untagged release against the published alpha."""
import argparse
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import re
import subprocess
import sys

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
ADAPTER = HERE.parent / 'format95/adapter.py'
PREPARE = ROOT / 'tools/stable/prepare_preview.py'
COMPILER = 'src/Compiler/Compiler.php'
SHA = r'[0-9a-f]{40}'


def require(ok, message):
    if not ok:
        raise ValueError(message)


def pin(commit):
    require(re.fullmatch(SHA, commit), 'Use the full lowercase preview SHA')
    path = HERE / 'pins' / (commit + '.json')
    require(path.is_file() and not path.is_symlink(), 'Unknown release rehearsal')
    record = json.loads(path.read_bytes())
    require(set(record) == {'parent', 'commit', 'version', 'format'}
            and record['commit'] == commit and re.fullmatch(SHA, record['parent'])
            and re.fullmatch(r'[0-9]+\.[0-9]+\.[0-9]+-(alpha|beta|rc)\.[1-9][0-9]*', record['version'])
            and type(record['format']) is int and record['format'] > 83, 'Invalid release pin')
    return record


def check_source(source, record):
    def git(*args):
        return subprocess.check_output(['git', '--no-replace-objects', *args], cwd=source)

    commit, parent = record['commit'], record['parent']
    require(git('rev-list', '--parents', '-1', 'HEAD').decode().split() == [commit, parent],
            'Unexpected preview commit or parent')
    base = git('show', parent + ':' + COMPILER)
    release = json.loads(git('show', commit + ':.release/release.json'))
    require(release['version'] == record['version'] and release['previous'] != record['version']
            and release['changesets'], 'Unexpected release metadata')
    original = f"public const VERSION = '{release['previous']}';".encode()
    version = f"public const VERSION = '{record['version']}';".encode()
    fmt = f"public const FORMAT = {record['format']};".encode()
    require(base.count(original) == 1 and base.count(fmt) == 1
            and git('show', commit + ':' + COMPILER) == base.replace(original, version),
            'Unexpected compiler version, format or source change')
    changes = set(git('diff', '--no-renames', '--name-only', parent, commit).decode().splitlines())
    allowed = {COMPILER, '.release/release.json', 'CHANGELOG.md'}
    for name in release['changesets']:
        require(re.fullmatch(r'[a-z0-9-]+\.json', name), 'Unexpected changeset name')
        allowed.add('.changeset/' + name)
    require(changes == allowed, 'Unexpected files in rehearsal')


def load(commit, source):
    record = pin(commit)
    check_source(source, record)
    require(hashlib.sha256(ADAPTER.read_bytes()).hexdigest() ==
            '57a82c0ffd504bfd6a2daa36f2be3eb9a719c3cd1d53e00e76dc9d2574f103c1', 'Adapter drift')
    spec = importlib.util.spec_from_file_location('upgrade95', ADAPTER)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    engine = module.load()  # Checks all three original protocol hashes.
    engine.ROOT = source
    engine.PINS['candidate'] = (commit, record['format'], record['version'])
    protocol = engine.protocol
    descriptor = HERE / 'pins' / (commit + '.json')
    engine.protocol = lambda: {**protocol(), 'candidates/candidate.py': engine.sha(Path(__file__).read_bytes()),
                               'candidates/pins/' + descriptor.name: engine.sha(descriptor.read_bytes())}
    return engine


def main():
    os.environ['GIT_NO_REPLACE_OBJECTS'] = '1'
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('commit')
    parser.add_argument('source', type=Path, help='Reconstructed preview directory')
    actions = parser.add_subparsers(dest='action', required=True)
    actions.add_parser('prepare')
    run = actions.add_parser('run')
    run.add_argument('work', type=Path)
    run.add_argument('framework')
    run.add_argument('--composer', type=Path, required=True)
    actions.add_parser('verify').add_argument('proof', type=Path)
    args = parser.parse_args()
    source = args.source.resolve()
    if args.action == 'prepare':
        record = pin(args.commit)
        revision = subprocess.check_output([sys.executable, '-B', PREPARE, record['parent'],
                                            source, record['version']]).decode().strip()
        require(revision == args.commit, 'Rebuilt preview differs from the reviewed commit')
        check_source(source, record)
        print(revision)
        return
    engine = load(args.commit, source)
    if args.action == 'verify':
        engine.verify(json.loads(args.proof.read_bytes()))
    else:
        work = args.work.resolve()
        require(args.framework in engine.FRAMEWORKS, 'Unexpected Laravel version')
        require(not work.exists() and not work.is_relative_to(ROOT)
                and not work.is_relative_to(source), 'Use a new external directory')
        try:
            engine.measure(work, args.framework, args.composer.resolve(strict=True))
        except Exception as exc:
            if work.is_dir():
                engine.save(work / 'failure.json', {'framework': args.framework, 'error': type(exc).__name__,
                                                     'protocol': engine.protocol(), 'status': 'failed'})
            raise
    print('Verified versioned upgrade and rollback for ' + args.commit)


if __name__ == '__main__':
    main()
