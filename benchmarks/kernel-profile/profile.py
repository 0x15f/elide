"""Isolated CPU attribution only. No throughput, score, or confirmation."""
import hashlib
import json
from pathlib import Path
import subprocess
import time

PHP = ['php', '-d', 'opcache.enable_cli=1', '-d', 'opcache.file_update_protection=0',
       '-d', 'opcache.jit=tracing', '-d', 'opcache.jit_buffer_size=64M']
APP = Path('app/benchmarks/application.php')
LOCK = Path('app/composer.lock')
SAMPLER = Path('sampler.php')
OUTPUT = Path('results')
COUNT = 50000
REV = 'a7e952c017fa1eacbd1c47b7aa8d67f56e8212d0'


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def require(test, message):
    if not test:
        raise RuntimeError(message)


def execute(command, timeout):
    process = subprocess.run(command, capture_output=True, timeout=timeout)
    require(process.returncode == 0 and not process.stderr, 'Worker failed or emitted diagnostics')
    return process.stdout


def oracle():
    expected = hashlib.sha256()
    for n in range(1, COUNT + 1026):
        row = dict(name='Example', counts=[1, 2, 3], graph=4, scope=n, hops=3, job=n+2, event=[n+2])
        expected.update(json.dumps(row, separators=(',', ':')).encode())
    return expected.hexdigest()


def prepare():
    require(digest(APP) == '64191b402fea03884339b7adc457bbe321b1f942410c5d9601fa31fd21b377ef'
            and digest(LOCK) == '65c15211a471d3eea56882d3f72739194a2848d845f32d9e74a9008f363e31e7',
            'Unexpected source or lock')
    directory = Path(execute(PHP + [str(APP), '--cached-graphs', '--export-fixture'], 120)
                     .decode().strip()).resolve(strict=True)
    require(directory.parent == Path('/tmp') and directory.name.startswith('elide-application-benchmark-'),
            'Unexpected fixture path')
    workload = directory / 'app/Workload.php'
    require(digest(workload) == '337ee63a3c10456de4e65dfc8856155f2bd8c617296c2073a62227131d99d366',
            'Workload changed')
    stock = directory / '.elide-stock'
    manifest = json.loads((stock / 'manifest.json').read_bytes())
    require(manifest['format'] == 92 and manifest['artifacts'], 'Unexpected compiler')
    for name, expected in manifest['artifacts'].items():
        require(digest(stock / name) == expected, 'Changed generated artifact')
    source = directory / 'run.php'
    worker = source.read_text()
    boundary = '$samples = [];'
    require(worker.count(boundary) == 1, 'Unexpected cycle boundary')
    target = directory / 'sample.php'
    sampler = SAMPLER.read_text()
    require(sampler.startswith('<?php\n'), 'Unexpected sampler')
    target.write_text(worker.split(boundary)[0] + sampler.removeprefix('<?php\n'))
    metadata = dict(diagnostic_only=True, revision=REV, compiler_format=manifest['format'],
                    lock=digest(LOCK), source=digest(APP), workload=digest(workload),
                    original_worker=digest(source), sampled_worker=digest(target),
                    manifest=digest(stock / 'manifest.json'), sampler=digest(SAMPLER))
    return target, metadata


def validate(data, mode, expected):
    require(data['mode'] == mode and data['correct_cycles'] == COUNT + 1025
            and data['sampled_cycles'] == COUNT and data['response_hash'] == expected,
            'Response digest or cycle count mismatch')
    require(len(data['runtime']) == 3 and all(p['jit'] is True and p['opcache'] is True
            and p['kind'] == 'tracing' for p in data['runtime']), 'JIT unavailable')
    require(data['events'] >= data['entries'] >= 10
            and sum(data['stacks'].values()) == sum(data['leaves'].values()) == data['events'],
            'Stack aggregate inconsistent')


def main():
    stage = 'prepare'
    state = dict(diagnostic_only=True, completed=False)
    try:
        target, metadata = prepare()
        expected = oracle()
        state.update(metadata)
        deadline = time.monotonic() + 175
        for stage in ('native', 'stock'):
            remaining = deadline - time.monotonic()
            require(remaining > 0, 'Sampler deadline expired')
            raw = execute(PHP + ['-d', 'extension=excimer.so', str(target), stage,
                          'measure', 'constructors', 'graphs', 'cached', str(COUNT)], remaining)
            data = json.loads(raw)
            validate(data, stage, expected)
            (OUTPUT / (stage + '.json')).write_text(json.dumps(data, indent=2) + '\n')
        state.update(completed=True, response_hash=expected, cycles_per_arm=1025 + COUNT)
    except Exception as error:
        state.update(failed_stage=stage, error_type=type(error).__name__)
        raise SystemExit('Kernel diagnostic failed at ' + stage + ' (' + type(error).__name__ + ')') from None
    finally:
        (OUTPUT / 'status.json').write_text(json.dumps(state, indent=2) + '\n')


if __name__ == '__main__':
    main()
