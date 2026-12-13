"""Apply the existing format 95 upgrade protocol to the untagged version rehearsal."""
import argparse
import hashlib
import importlib.util
import json
from pathlib import Path
import subprocess

HERE = Path(__file__).resolve().parent
BASE = '26517c5a1bf069ff3cb114245507d68f5e1b5f1f'
PREVIEW = '23b0c4a2d70e265f641011058d3b15d2e973dcab'
VERSION = '1.0.0-rc.1'
ADAPTER = HERE.parent / 'format95/adapter.py'


def load(source=None):
    if hashlib.sha256(ADAPTER.read_bytes()).hexdigest() != '57a82c0ffd504bfd6a2daa36f2be3eb9a719c3cd1d53e00e76dc9d2574f103c1':
        raise ValueError('Format 95 adapter changed')
    spec = importlib.util.spec_from_file_location('upgrade95_adapter', ADAPTER)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    runner = module.load()
    runner.require(runner.PINS['candidate'] == (BASE, 95, 'dev-main'), 'Wrong development pin')
    if source is not None:
        # A regenerated preview may exist only in the detached rehearsal clone.
        # Keep fixture files and probes in this checkout.
        runner.ROOT = source.resolve(strict=True)

    def git(*args):
        return subprocess.check_output(['git', *args], cwd=runner.ROOT)

    runner.require(git('rev-parse', PREVIEW + '^').decode().strip() == BASE, 'Wrong preview parent')
    compiler = git('show', PREVIEW + ':src/Compiler/Compiler.php')
    metadata = json.loads(git('show', PREVIEW + ':.release/release.json'))
    runner.require(f"public const VERSION = '{VERSION}';".encode() in compiler
                   and metadata['version'] == VERSION and metadata['previous'] == '0.1.0-alpha.4',
                   'Wrong compiler or release version')
    runner.PINS['candidate'] = (PREVIEW, 95, VERSION)
    protocol = runner.protocol
    runner.protocol = lambda: {**protocol(), 'preview/adapter.py': runner.sha(Path(__file__).read_bytes())}
    return runner


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, help='Git checkout containing the pinned rehearsal commit')
    actions = parser.add_subparsers(dest='action', required=True)
    run = actions.add_parser('run')
    run.add_argument('work', type=Path)
    run.add_argument('framework')
    run.add_argument('--composer', type=Path, required=True)
    replay = actions.add_parser('verify')
    replay.add_argument('proof', type=Path)
    args = parser.parse_args()
    engine = load(args.source)
    if args.action == 'run':
        work = args.work.resolve()
        engine.require(args.framework in engine.FRAMEWORKS, 'Unexpected Laravel version')
        engine.require(not work.exists() and not work.is_relative_to(HERE.parents[2])
                       and not work.is_relative_to(engine.ROOT), 'Use a new external directory')
        try:
            engine.measure(work, args.framework, args.composer.resolve(strict=True))
        except Exception as exc:
            if work.is_dir():
                engine.save(work / 'failure.json', {'framework': args.framework, 'error': type(exc).__name__,
                                                     'protocol': engine.protocol(), 'status': 'failed'})
            raise
    else:
        engine.verify(json.loads(args.proof.read_bytes()))
    print('Verified untagged version rehearsal, immutable upgrade and rollback')
