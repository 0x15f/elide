"""Fixed, separate imported-helper comparison. No network or installation."""
import argparse
import hashlib
import json
import math
from pathlib import Path
import platform
import statistics
import subprocess

HERE = Path(__file__).resolve().parent
OLD = HERE.parent / 'rawdog-expression'
FLAGS = json.loads((OLD / 'data/protocol.json').read_text())['configs']
HELPER = json.loads((OLD / 'data/source-certificate.json').read_text())['rawdog_sha256']
LOOPS = {
    'elide': 'b693fbb58ee9dedd965ebf6a0eada9453f3e516ddccb835bb1939a8a0787417d',
    'rawdog': 'd117ff11d785d4971a0411d80337dd90e397127d5f2a1f80238cda4a83dd1bc0',
}
BLOCKS = 30
COUNT = 2_000_000
ARMS = ('rawdog', 'elide')


def check(ok, detail):
    if not ok:
        raise ValueError(detail)


def plan():
    for mode in ('opcache-jit-off', 'opcache-tracing-jit'):
        for pair in range(BLOCKS):
            for arm in ARMS[::-1] if pair % 2 else ARMS:
                yield mode, pair, arm


def verify(data):
    rows = data['observations']
    check(len(rows) == len(list(plan())), 'Incomplete experiment')
    check(data['helper'] == HELPER, 'Helper mismatch')
    costs = {}
    for (mode, pair, arm), row in zip(plan(), rows):
        check([mode, pair, arm] == [row['mode'], row['pair'], row['arm']], 'Order')
        check(row['loaded_source_sha256'] == LOOPS[arm] == data['sources'][arm], 'Activation')
        check(row['rawdog_loaded'] is (arm == 'rawdog'), 'Helper presence')
        check(row['php'] == '8.5.13' and row['opcache_enabled'] is True, 'Runtime')
        check(row['jit']['on'] is (mode == 'opcache-tracing-jit'), 'JIT')
        check(row['settings'] == dict(s.split('=', 1) for s in FLAGS[mode][1::2]), 'Flags')
        check(row['warm_iterations'] == 4096 and row['iterations'] == COUNT
              and row['checksum'] == COUNT * 9 and row['timing_executed'] is True, 'Loop')
        ns = row['elapsed_ns'] / COUNT
        check(ns > 0 and math.isclose(ns, row['checked_loop_ns_per_operation'], rel_tol=1e-12), 'Time')
        costs[mode, pair, arm] = ns
    for mode in FLAGS:
        samples = {a: [costs[mode, p, a] for p in range(BLOCKS)] for a in ARMS}
        logs = [math.log(a/b) for a, b in zip(samples['rawdog'], samples['elide'])]
        mean = statistics.mean(logs)
        error = statistics.stdev(logs) / math.sqrt(BLOCKS)
        low, high = [math.exp(mean + t * error) for t in (-2.0452296421327, 2.0452296421327)]
        print(mode, {a: statistics.median(v) for a, v in samples.items()},
              'speedup', math.exp(mean), '95% CI', low, high, 'faster', low > 1)


def run(helper, output, autoload):
    output = output.resolve()
    check(not output.is_relative_to(HERE.parents[1]), 'Use a fresh directory outside the checkout')
    output.mkdir(parents=True, exist_ok=False)

    def invoke(stem, args):
        with (output / (stem+'.out')).open('xb') as stdout, (output / (stem+'.err')).open('xb') as stderr:
            p = subprocess.run(['php', *args], stdout=stdout, stderr=stderr, timeout=120)
            (output / (stem+'.exit')).write_text(str(p.returncode))
            check(p.returncode == 0 and not stderr.tell(), stem)
        return json.loads((output / (stem+'.out')).read_text())

    content = helper.read_bytes()
    check(hashlib.sha256(content).hexdigest() == HELPER, 'Use pinned rawdog v0.1.0')
    pinned = output / 'functions.php'
    pinned.write_bytes(content)
    source = invoke('prepare', [HERE/'prepare.php', autoload.resolve(), output])
    check(all(source[k] == v for k, v in LOOPS.items()), 'Loop source mismatch')
    data = {'sources': source, 'helper': HELPER, 'system': platform.system(),
            'machine': platform.machine(), 'observations': []}
    for mode, pair, arm in plan():
        args = [*FLAGS[mode], OLD/'worker.php', '--root', output/'fixture',
                '--arm', arm, '--count', str(COUNT)]
        args.extend(['--without-rawdog'] if arm == 'elide' else ['--rawdog', pinned])
        row = invoke(f'{mode}-{pair}-{arm}', args)
        data['observations'].append(dict(row, mode=mode, pair=pair))
    (output/'results.json').write_text(json.dumps(data, indent=2)+'\n')
    verify(data)


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--measure', type=Path, metavar='FRESH_OUTPUT')
    parser.add_argument('--helper', type=Path)
    parser.add_argument('--autoload', type=Path, default=HERE.parents[1]/'vendor/autoload.php')
    parser.add_argument('--verify', type=Path, default=HERE/'results.json')
    args = parser.parse_args()
    if args.measure:
        if not args.helper:
            parser.error('--helper is required when measuring')
        run(args.helper, args.measure, args.autoload)
    else:
        verify(json.loads(args.verify.read_text()))
