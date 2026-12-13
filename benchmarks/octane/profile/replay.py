"""Validate worker identity, response digests and CPU profiles, then reproduce route attribution."""
import argparse
from collections import Counter
import json
import os
from pathlib import Path
import re
import sys

from prepare import ARCH, COMMIT, HERE, OCTANE, digest

sys.path.insert(1, str(OCTANE))
from analyze import sample

SERVER = '6de7f97cde9d91f3c1558f60535b3dfcea81789bc5ce19eeb1f81662b4cc9f19'
WORKLOAD = {
    'rawdog': '41b7592e22583370950eb99d839a38322dff13e5f10408311c41884ca9664185',
    'elide': 'f5ea3dab1b2f5cb1cad84708a3b2a0d6faf02cef53dbb45bbeefb55e803c800a',
}
ROUTES = {'feed': 3000, 'item': 1000, 'framework': 1000}
SYMBOL = re.compile(r'(?:(?:[A-Za-z_]\w*\\)+[A-Za-z_]\w*::)?(?:[A-Za-z_]\w*|\{closure\}|\[other\])', re.ASCII)


def check(test, message):
    if not test:
        raise ValueError(message)


def read(path):
    return json.loads(path.read_bytes())


def profile(data, arm, arch, generation, pid):
    check(set(data) == {'event', 'period_ms', 'excimer', 'arch', 'arm', 'pid',
                        'generation', 'count', 'routes', 'events', 'stacks'}, 'Unexpected profile keys')
    check(data['event'] == 'EXCIMER_CPU' and data['period_ms'] == 2 and data['excimer'] == '1.2.6',
          'Unexpected timer')
    check(data['arch'] == {'amd64': 'x86_64', 'arm64': 'aarch64'}[arch] and data['arm'] == arm
          and data['pid'] == pid and data['generation'] == generation and data['count'] == 5256,
          'Worker identity differs')
    check(set(data['routes']) == set(ROUTES), 'Missing route')
    leaves = {key: Counter() for key in ROUTES}
    inclusive = {key: Counter() for key in ROUTES}
    outside = 0
    for key, events in data['stacks'].items():
        frames = key.split(';')
        check(all(SYMBOL.fullmatch(f) for f in frames), 'Unexpected stack symbol')
        check(type(events) is int and events > 0, 'Invalid CPU event count')
        tags = [r for r in ROUTES if 'OctaneDiagnostic\\Observer::' + r in frames]
        if not tags:
            outside += events
            continue
        check(len(tags) == 1, 'Ambiguous route tag')
        route = tags[0]
        leaves[route][frames[0]] += events
        for frame in sorted(set(frames)):
            inclusive[route][frame] += events
    events = sum(sum(c.values()) for c in leaves.values()) + outside
    check(events == data['events'] and events >= 100 and outside < events * 0.2, 'Insufficient route coverage')
    result = {'events': events, 'outside_callbacks': outside, 'routes': {}}
    for route, count in ROUTES.items():
        record = data['routes'][route]
        check(set(record) == {'requests', 'queries', 'sql_us', 'callback_ns'}
              and all(type(x) is int and x > 0 for x in record.values()), 'Invalid timing fields')
        check(record['requests'] == count and record['queries'] == count * (1 if route == 'framework' else 2)
              and record['callback_ns'] > record['sql_us'] * 1000, 'Unexpected query totals')
        n = sum(leaves[route].values())
        check(n >= 10 and inclusive[route][r'Illuminate\Foundation\Http\Kernel::handle'] >= 5,
              f'Insufficient HTTP kernel coverage for {route}')
        result['routes'][route] = {
            'events': n, 'worker_cpu_sample_percent': round(100 * n / events, 2),
            'queries': record['queries'], 'query_us_per_request': round(record['sql_us'] / count, 2),
            'callback_us_per_request': round(record['callback_ns'] / (1000 * count), 2),
            'query_percent_of_callback_wall': round(100000 * record['sql_us'] / record['callback_ns'], 2),
            'leaf_events': dict(leaves[route].most_common(12)),
            'inclusive_events': dict(inclusive[route].most_common()),
        }
    return result


def replay(root):
    inputs = read(root / 'inputs.json')
    proof = read(root / 'probe.json')
    parity = read(root / 'dependency-parity.json')
    check(inputs['commit'] == COMMIT == parity['candidate_commit']
          and inputs['archive'] == parity['archive_sha256']
          and parity['status'] == 'EXACT-SHARED-DEPENDENCY-PARITY'
          and parity['workload_sha256'] == WORKLOAD['rawdog'], 'Source identity mismatch')
    check(inputs['base'] == ARCH[inputs['arch']] and proof['server'] == SERVER
          and re.fullmatch('[0-9a-f]{64}', proof['database'])
          and re.fullmatch('sha256:[0-9a-f]{64}', (root / 'image').read_text().strip()),
          'Unknown image, server or database')
    for name in ('client.py', 'analyze.py', 'run_arm.py', 'fixture/Workload.php', 'fixture/seed.php'):
        check(inputs['files'][name] == digest(OCTANE / name), 'Changed benchmark source')
    for name in ('prepare.py', 'run.py', 'Observer.php', 'observer.ini', 'replay.py'):
        check(proof['scripts'][name] == digest(HERE / name), f'Changed diagnostic: {name}')
    runtime = read(root / 'runtime.json')
    check(runtime['php'] == '8.5.13' and runtime['os'] == 'Linux' and runtime['zts'] is False
          and 'sqlite' in runtime['pdo'] and runtime['jit']['on'] is True, 'Unexpected setup runtime')
    os.environ['OCTANE_EXTENSION'] = inputs['extension']
    output = {'kind': 'instrumented-diagnostic', 'extension': inputs['extension'],
              'arch': inputs['arch'], 'commit': COMMIT}
    for arm in WORKLOAD:
        directory = root / arm
        health, generation, _ = sample(directory, arm)
        check(health['workload_sha256'] == WORKLOAD[arm]
              and health[inputs['extension']] == runtime[inputs['extension']], 'Unexpected worker runtime or code')
        output[arm] = profile(read(directory / 'profile.json'), arm, inputs['arch'], generation, health['pid'])
    return output


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('results', type=Path)
    args = parser.parse_args()
    data = replay(args.results)
    check(data == read(args.results / 'summary.json'), 'Published summary mismatch')
    for arm in WORKLOAD:
        for route, item in data[arm]['routes'].items():
            print(arm, route, item['events'], 'events, SQL wall share',
                  item['query_percent_of_callback_wall'], '%')
            print('  Leading leaves', list(item['leaf_events'].items())[:5])
