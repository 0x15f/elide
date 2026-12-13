"""Recompute the exploratory 13a40af stock comparison from all worker records."""
from pathlib import Path
import hashlib
import json
import math
import statistics

ROOT = Path(__file__).resolve().parents[2]
DATA = ROOT / 'docs/experiments/results/stock-screen-13a40af'
REVISIONS = {'prior': ('4fb6ba95e49addd28e7bf213641c9a05ab390b3b', 84),
             'candidate': ('13a40af9782deb140b9cef3004263f2ca8b2efc8', 86)}


def check(ok, source):
    if not ok:
        raise ValueError(f'Unexpected observation at {source}')


def digest(path):
    return hashlib.sha256((ROOT / path).read_bytes()).hexdigest()


def verify():
    files = set()

    def read(name):
        files.add(name)
        return (DATA / name).read_text()

    def record(name):
        return json.loads(read(name))

    check(read('image').strip().startswith('sha256:'), 'image')
    hashes, workers = {}, {}
    for arm, (commit, version) in REVISIONS.items():
        check(read(arm + '.commit').strip() == commit and not read(arm + '.stderr'), arm)
        build = record(arm + '.json')
        check(build['compiler_format'] == version, arm)
        check(build['lock'] == digest('docs/experiments/results/kernel-b22-vs-alpha4/fixture/sdk-composer.lock'), arm)
        check(build['workload'] == digest('tools/confirmation/originals/Workload.php'), arm)
        check(hashes.setdefault('socket', build['socket']) == build['socket'], arm)
        for pair in range(12):
            path = f'{pair:02}-{arm}/'
            ready = record(path + 'ready.json')
            check(ready['php'] == '8.5.13' and ready['laravel'] == 'v13.46.0', path)
            check(ready['internal_warmup_requests'] == 1024 and not read(path + 'server.log'), path)
            check(ready['runtime_flags'] == {'opcache.enable_cli': '1', 'opcache.file_update_protection': '0',
                                              'opcache.jit': 'tracing', 'opcache.jit_buffer_size': '64M'}, path)
            check(all(ready[k] is True for k in ['jit', 'opcache', 'constructor_ready', 'method_ready',
                                                 'graph_ready', 'validation_success_ready', 'validation_results_ready']), path)
            for phase, count in [('warm', 256), ('measured', 6000)]:
                sample = record(path + phase + '.json')
                check(not read(path + phase + '.stderr') and sample['requests'] == count, path)
                check(hashes.setdefault(phase, sample['response_hash']) == sample['response_hash'], path)
                elapsed = sample['elapsed_ms']
                check(elapsed > 0 and math.isclose(sample['throughput'], count * 1000 / elapsed, rel_tol=1e-12), path)
                if phase == 'measured':
                    workers[arm, pair] = elapsed
    summary = record('summary.json')
    check(files == {p.relative_to(DATA).as_posix() for p in DATA.rglob('*') if p.is_file()}, 'inventory')
    check(summary['exploratory'] is True and summary['pairs'] == 12 and summary['measured'] == 144000
          and summary['warm'] == 6144, 'counts')
    ratios = [workers['prior', i] / workers['candidate', i] for i in range(12)]
    logs = list(map(math.log, ratios))
    center = statistics.mean(logs)
    width = 2.201 * statistics.stdev(logs) / math.sqrt(len(logs))
    reported = [summary['throughput_ratio'], *summary['two_sided_95'], *summary['paired_ratios']]
    computed = [math.exp(center), math.exp(center - width), math.exp(center + width), *ratios]
    check(all(math.isclose(a, b, rel_tol=1e-12) for a, b in zip(reported, computed, strict=True)), 'summary')
    print(f'12 pairs, {sum(r > 1 for r in ratios)} candidate wins, ratio {computed[0]:.6f}, 95% interval {computed[1:3]}')


if __name__ == '__main__':
    verify()
