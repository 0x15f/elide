"""Paired variable-argument comparison. See fallback.md for the fixed protocol."""
import argparse
import json
import math
from pathlib import Path
import platform
import statistics
import subprocess

from experiment import ARMS, FLAGS, HELPER, HERE, check

PAIRS = 120
COUNT = 2_000_000
HASHES = {'rawdog': HELPER, 'elide': '08b9d948210d863bf9adf0a245efa6e6c594ea2decfc1f5e7cf228dca96de24d'}
EXPRESSION = 'aaf54d9ca8acc38f056551d5ce0223de2b40da6d364c7b9ea3f555ea24f89ea8'
WORKER = '73a3ffaf4b8639296920d01181459eb5ce9c3a4f041e22bd3e2b927f6d478c79'


def schedule():
    for mode in ('opcache-jit-off', 'opcache-tracing-jit'):
        for pair in range(PAIRS):
            for arm in ARMS[::-1] if pair % 2 else ARMS:
                yield mode, pair, arm


def validate(row, mode, pair, arm):
    check((row['mode'], row['pair'], row['arm']) == (mode, pair, arm), 'Order')
    check(row['worker'] == WORKER and row['helper'] == HASHES[arm]
          and row['expression'] == EXPRESSION, 'Unverified source')
    check(row['php'] == '8.5.13' and row['opcache'] is True
          and row['jit'] is (mode == 'opcache-tracing-jit'), 'Runtime')
    check(row['settings'] == [s.split('=', 1)[1] for s in FLAGS[mode][1::2]], 'Flags')
    check(row['count'] == COUNT and row['checksum'] == COUNT * 9, 'Operations')
    check(type(row['elapsed_ns']) is int and row['elapsed_ns'] > 0, 'Elapsed time')


def replay(path):
    rows = [json.loads(line) for line in path.read_text().splitlines()]
    check(len(rows) == len(list(schedule())), 'Incomplete run')
    costs = {}
    for row, key in zip(rows, schedule()):
        validate(row, *key)
        costs[key] = row['elapsed_ns'] / COUNT
    for mode in FLAGS:
        a, b = [[costs[mode, i, arm] for i in range(PAIRS)] for arm in ARMS]
        logs = [math.log(y / x) for x, y in zip(a, b)]
        mean = statistics.mean(logs)
        margin = 1.981 * statistics.stdev(logs) / math.sqrt(PAIRS)
        low, high = math.exp(mean - margin), math.exp(mean + margin)
        print(mode, 'median ns/op', statistics.median(a), statistics.median(b),
              'Elide / upstream cost', math.exp(mean), '95% CI', low, high,
              'within 5%', low >= 0.95 and high <= 1.05)


def measure(folder, helper):
    check(platform.system() == 'Darwin' and platform.machine() == 'arm64', 'Host')
    folder = folder.resolve()
    check(not folder.is_relative_to(HERE.parents[1]), 'Use a fresh external directory')
    folder.mkdir(mode=0o700, exist_ok=False)
    sources = {'elide': HERE.parents[1] / 'src/Runtime/rawdog.php', 'rawdog': helper.resolve(strict=True)}
    path = folder / 'fallback.jsonl'
    with path.open('x') as results:
        for mode, pair, arm in schedule():
            stem = folder / f'{mode}-{pair}-{arm}'
            with stem.with_suffix('.out').open('xb') as out, stem.with_suffix('.err').open('xb') as err:
                proc = subprocess.run(['php', *FLAGS[mode], HERE / 'fallback.php', arm, sources[arm],
                                       str(COUNT)], stdout=out, stderr=err, timeout=120)
            stem.with_suffix('.exit').write_text(str(proc.returncode))
            check(proc.returncode == 0 and not stem.with_suffix('.err').read_bytes(), 'Worker failed')
            row = dict(json.loads(stem.with_suffix('.out').read_bytes()), mode=mode, pair=pair)
            print(json.dumps(row, separators=(',', ':')), file=results, flush=True)
            validate(row, mode, pair, arm)
    replay(path)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--measure', type=Path)
    parser.add_argument('--helper', type=Path)
    parser.add_argument('--verify', type=Path, default=HERE / 'fallback.jsonl')
    args = parser.parse_args()
    if args.measure:
        if not args.helper:
            parser.error('Measurement requires --helper')
        measure(args.measure, args.helper)
    else:
        replay(args.verify)
