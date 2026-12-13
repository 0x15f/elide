"""Recompute exploratory stock comparisons from all worker records."""
from pathlib import Path
import hashlib
import json
import math
import re
import statistics

ROOT = Path(__file__).resolve().parents[2]
PRIOR = ('4fb6ba95e49addd28e7bf213641c9a05ab390b3b', 84)
SCREENS = [
    ('13a40af9782deb140b9cef3004263f2ca8b2efc8', 86, 12, 6000, 2.201),
    ('0c82539c66e10cd297149276c5857c7d36e5dc3a', 90, 20, 20000, 2.093024054408263),
    ('a7e952c017fa1eacbd1c47b7aa8d67f56e8212d0', 92, 20, 20000, 2.093024054408263),
    ('37445a622b2a3877ade316655f5ef39b07464166', 93, 20, 20000, 2.093024054408263),
]
NORMALIZED = b'{"name":"Example","counts":[1,2,3],"graph":4,"scope":0,"hops":3,"job":2,"event":[2]}'


def check(ok, source):
    if not ok:
        raise ValueError(f'Unexpected observation at {source}')


def digest(path):
    return hashlib.sha256((ROOT / path).read_bytes()).hexdigest()


def distinct_keys(pairs):
    result = {}
    for key, value in pairs:
        check(key not in result, 'duplicate JSON key ' + key)
        result[key] = value
    return result


def number(value):
    return type(value) in (int, float) and math.isfinite(value) and value > 0


def verify(candidate, fmt, pairs, measured, critical):
    data = ROOT / 'docs/experiments/results' / ('stock-screen-' + candidate[:7])
    revisions = {'prior': PRIOR, 'candidate': (candidate, fmt)}

    files = set()

    def read(name):
        files.add(name)
        return (data / name).read_text()

    def record(name):
        return json.loads(read(name), object_pairs_hook=distinct_keys)

    check(re.fullmatch('sha256:[0-9a-f]{64}', read('image').strip()), 'image')
    inputs = ROOT / 'tools/confirmation/originals'
    app = (inputs / 'application.php').read_bytes().split(b"<<<'SOURCE'\n")
    http = (inputs / 'http.php').read_bytes()
    check(app[1].split(b'\nSOURCE;')[0] == (inputs / 'Workload.php').read_bytes(), 'fixture')
    server = (b"<?php const ELIDE_BENCHMARK_VALIDATION_EXPECTED = true;\n"
              b"const ELIDE_BENCHMARK_VALIDATION_RESULTS_EXPECTED = true;\n"
              + app[2].split(b'$samples = [];')[0]
              + http.split(b"<<<'SERVER'\n")[1].split(b'\nSERVER;')[0])
    workers, artifacts = {}, {}
    for arm, (commit, version) in revisions.items():
        check(read(arm + '.commit').strip() == commit and not read(arm + '.stderr'), arm)
        build = record(arm + '.json')
        check(build['compiler_format'] == version, arm)
        check(build['lock'] == digest('docs/experiments/results/kernel-b22-vs-alpha4/fixture/sdk-composer.lock'), arm)
        check(build['workload'] == digest('tools/confirmation/originals/Workload.php'), arm)
        check(hashlib.sha256(server).hexdigest() == build['socket'], arm)
        artifacts[arm] = build['artifacts']
        check({'framework/Container.php', 'BuildsServices.php', 'CallsServices.php',
               'ControllerDispatcher.php'} <= artifacts[arm].keys(), arm)
        check(all(re.fullmatch('[0-9a-f]{64}', value) for value in artifacts[arm].values()), arm)
        if version >= 90:
            check({'framework/Arr.php', 'framework/Str.php'} <= artifacts[arm].keys(), arm)
        for pair in range(pairs):
            path = f'{pair:02}-{arm}/'
            ready = record(path + 'ready.json')
            check(ready['cached_graph_ready'] is None and ready['pure_graph_ready'] is None, path)
            check(ready['php'] == '8.5.13' and ready['laravel'] == 'v13.46.0', path)
            check(ready['internal_warmup_requests'] == 1024 and not read(path + 'server.log'), path)
            check(ready['runtime_flags'] == {'opcache.enable_cli': '1', 'opcache.file_update_protection': '0',
                                              'opcache.jit': 'tracing', 'opcache.jit_buffer_size': '64M'}, path)
            check(all(ready[k] is True for k in ['jit', 'opcache', 'constructor_ready', 'method_ready',
                                                 'graph_ready', 'validation_success_ready', 'validation_results_ready']), path)
            for phase, count in [('warm', 256), ('measured', measured)]:
                sample = record(path + phase + '.json')
                check(not read(path + phase + '.stderr') and type(sample['requests']) is int and sample['requests'] == count, path)
                check(sample['response_hash'] == hashlib.sha256(NORMALIZED * count).hexdigest(), path)
                check(sample['client_diagnostics'] is None and sample['server_diagnostics'] == [], path)
                check(all(number(sample[k]) for k in ('elapsed_ms', 'throughput', 'p50_us', 'p95_us', 'p99_us')), path)
                check(0 < sample['p50_us'] <= sample['p95_us'] <= sample['p99_us'], path)
                elapsed = sample['elapsed_ms']
                check(elapsed > 0 and math.isclose(sample['throughput'], count * 1000 / elapsed, rel_tol=1e-12), path)
                if phase == 'measured':
                    workers[arm, pair] = elapsed
    check(artifacts['prior'] != artifacts['candidate'], 'identical artifacts')
    summary = record('summary.json')
    check(files == {p.relative_to(data).as_posix() for p in data.rglob('*') if p.is_file()}, 'inventory')
    check(summary['exploratory'] is True and summary['pairs'] == pairs and summary['measured'] == 2 * pairs * measured
          and summary['warm'] == 2 * pairs * 256, 'counts')
    ratios = [workers['prior', i] / workers['candidate', i] for i in range(pairs)]
    logs = list(map(math.log, ratios))
    center = statistics.mean(logs)
    width = critical * statistics.stdev(logs) / math.sqrt(len(logs))
    reported = [summary['throughput_ratio'], *summary['two_sided_95'], *summary['paired_ratios']]
    computed = [math.exp(center), math.exp(center - width), math.exp(center + width), *ratios]
    check(all(map(number, reported)), "summary ratios")
    check(all(math.isclose(a, b, rel_tol=1e-12) for a, b in zip(reported, computed, strict=True)), 'summary')
    print(f'{candidate[:7]} {pairs} pairs, {sum(r > 1 for r in ratios)} candidate wins, ratio {computed[0]:.6f}, 95% interval {computed[1:3]}')


if __name__ == '__main__':
    for screen in SCREENS:
        verify(*screen)
