"""Check the synthetic CPU aggregates and report where samples landed."""

from collections import Counter
import json
from pathlib import Path
import sys

from profile import COUNT, REV, digest, oracle, require, validate


def read(path):
    return json.loads(path.read_bytes())


def reconstruct(data):
    leaves, inclusive = Counter(), Counter()
    for trace, weight in data['stacks'].items():
        require(type(weight) is int and weight > 0, 'Bad event weight')
        frames = trace.split(';')
        require(all(frames) and not any('/' in frame for frame in frames), 'Bad symbol')
        leaves[frames[-1]] += weight
        inclusive.update({frame: weight for frame in set(frames)})
    require(dict(leaves) == data['leaves'] and dict(inclusive) == data['inclusive'],
            'Leaf or inclusive counts differ from collapsed stacks')
    return leaves, inclusive


def replay(directory):
    source = Path(__file__).resolve().parent
    root = source.parents[1]
    require((directory / 'stage').read_text().strip() == 'completed', 'Incomplete job')
    info = read(directory / 'status.json')
    expected = oracle()
    require(info['completed'] is True and info['diagnostic_only'] is True
            and info['cycles_per_arm'] == COUNT + 1025 and info['response_hash'] == expected
            and info['revision'] == REV and info['compiler_format'] == 92, 'Diagnostic identity')
    sampler = directory / 'sampler.php.txt'
    if sampler.exists():
        require(digest(sampler) == '131cef86babfdfd76035e4752b1281ade11f81d829ab38bcd96e75f789bd5c80',
                'Historical sampler changed')
    else:
        sampler = source / 'sampler.php'
    for name, path in {
        'sampler': sampler,
        'workload': root / 'tools/confirmation/originals/Workload.php',
        'source': root / 'tools/confirmation/originals/application.php',
        'lock': root / 'docs/experiments/results/kernel-b22-vs-alpha4/fixture/sdk-composer.lock',
    }.items():
        require(digest(path) == info[name], 'Input mismatch ' + name)
    for mode in ('native', 'stock'):
        data = read(directory / (mode + '.json'))
        validate(data, mode, expected)
        require(data['event'] == 'EXCIMER_CPU' and data['period_ms'] == 5 and data['excimer'] == '1.2.6'
                and data['php'] == '8.5.13' and data['laravel'] == 'v13.46.0', 'Different runtime')
        require(data['ready'] == dict.fromkeys(
            ['constructor', 'method', 'graph', 'validation_success', 'validation_results'],
            True if mode == 'stock' else None), 'Readiness mismatch')
        leaves, inclusive = reconstruct(data)
        print(mode, data['entries'], 'samples,', data['events'], 'CPU timer events')
        for label, table in [('leaf', leaves), ('inclusive', inclusive)]:
            for name, count in table.most_common(10):
                print(f'  {label:9} {100 * count / data["events"]:5.2f}%  {name}')


if __name__ == '__main__':
    replay(Path(sys.argv[1]))
