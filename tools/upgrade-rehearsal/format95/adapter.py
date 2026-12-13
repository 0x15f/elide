"""Run the original release handoff protocol against format 95 in an isolated module."""
import argparse
import hashlib
import importlib.util
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent
ORIGINAL = {
    'probe.php': 'af930889e67c479b7275cd4b251b411cc46b94bb44098a0ca49630a9ccc89266',
    'rehearse.py': 'f2efd8526687e5e4341f315054861cf1d75aaaca6bf9f42cb0eb952067d7286f',
    'Read.php.stub': 'da1d37e10276a27cb494b5e84d639e5578a2a82bee9e0be18b1ef2ffb14eadca',
}
CANDIDATE = '26517c5a1bf069ff3cb114245507d68f5e1b5f1f'


def load():
    for name, digest in ORIGINAL.items():
        if hashlib.sha256((HERE.parent / name).read_bytes()).hexdigest() != digest:
            raise ValueError('Historical protocol changed: ' + name)
    spec = importlib.util.spec_from_file_location('upgrade95', HERE.parent / 'rehearse.py')
    runner = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(runner)
    runner.PINS['candidate'] = (CANDIDATE, 95, 'dev-main')
    original_protocol = runner.protocol
    runner.protocol = lambda: {**original_protocol(), 'format95/adapter.py': runner.sha(Path(__file__).read_bytes())}
    return runner


if __name__ == '__main__':
    engine = load()
    parser = argparse.ArgumentParser(description=__doc__)
    actions = parser.add_subparsers(dest='action', required=True)
    run = actions.add_parser('run')
    run.add_argument('work', type=Path)
    run.add_argument('framework', choices=engine.FRAMEWORKS)
    run.add_argument('--composer', type=Path, required=True)
    replay = actions.add_parser('verify')
    replay.add_argument('proof', type=Path)
    args = parser.parse_args()
    if args.action == 'run':
        work = args.work.resolve()
        engine.require(not work.exists(), 'Use an unused directory')
        try:
            engine.measure(work, args.framework, args.composer.resolve(strict=True))
        except Exception as exc:
            if work.is_dir() and not work.is_relative_to(engine.ROOT):
                engine.save(work / 'failure.json', {'framework': args.framework, 'error': type(exc).__name__,
                                                     'protocol': engine.protocol(), 'status': 'failed'})
            raise
    else:
        engine.verify(json.loads(args.proof.read_bytes()))
    print('Verified immutable upgrade and rollback across formats 83 and 95')
