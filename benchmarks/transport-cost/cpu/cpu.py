"""Fixed Linux task CPU diagnostic. No compiler or acceptance measurements."""
import argparse
import json
import os
from pathlib import Path
import platform
import re
import selectors
import statistics
import subprocess
import sys
import tempfile

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
import diagnose as d
import linux

KIND = 'TRANSPORT-CPU-DIAGNOSTIC-ONLY'
COMPOSER = '564e8ef1c09f08d3e3244b652e61379ee5153a8ea014debce0490ac9f81ec8de'
PINNED = {
    'diagnose.py': 'e735f9a83f47be70f07b9dc3dc740e0dc1f2a0838f6546b000940f464baae909',
    'linux.py': '1525c0d6199fb75d77f21a68147b37e56883ba5af708cf47f54f6dfce365faef',
}
ROLES = ('client', 'worker')
FIELDS = ('pid', 'started_ticks', 'user_ticks', 'system_ticks', 'cpu_ns',
          'wait_ns', 'slices', 'from_ns', 'to_ns')
OPTIONS = ['native', 'measure', 'constructors', 'graphs', 'cached']


def observer():
    original, _ = d.sources(d.HTTP.read_bytes())
    # Only the measured call sets an observer. No new work inside the timer.
    edits = {
        '$timed = loadHttp': '$cpu = [];\n$timed = loadHttp',
        "'sample' => $timed": "'sample' => $timed, 'cpu' => $cpu",
        '    $start = hrtime(true);': """    global $cpu;
    if (isset($cpu)) {
        $cpu['before'] = ['worker' => snapshot((int) $GLOBALS['argv'][3]), 'client' => snapshot(getmypid())];
    }
    $start = hrtime(true);""",
        '        $elapsed = hrtime(true) - $start;': """        $elapsed = hrtime(true) - $start;
        if (isset($cpu)) {
            $cpu['after'] = ['client' => snapshot(getmypid()), 'worker' => snapshot((int) $GLOBALS['argv'][3])];
        }""",
    }
    for site, replacement in edits.items():
        d.require(original.count(site) == 1, 'Unexpected client boundary')
        original = original.replace(site, replacement)
    return original + (HERE / 'snapshot.php').read_text().split('declare(strict_types=1);', 1)[1]


def inputs():
    for name, digest in PINNED.items():
        d.require(linux.digest(HERE.parent / name) == digest, 'Transport protocol drift')
    files = {'context/Dockerfile': linux.DOCKERFILE, 'composer.phar': COMPOSER,
             'app/composer.lock': linux.LOCK}
    for name in (*PINNED, 'cpu/cpu.py', 'cpu/run.sh', 'cpu/snapshot.php'):
        files['app/benchmarks/transport-cost/' + name] = linux.digest(HERE.parent / name)
    return ''.join(f'{v}  {k}\n' for k, v in files.items())


def delta(row, role, hz):
    a = row['cpu']['before'][role]
    b = row['cpu']['after'][role]
    for s in (a, b):
        d.require(set(s) == set(FIELDS) and all(type(v) is int and v >= 0 for v in s.values())
                  and s['pid'] > 0 and s['started_ticks'] and s['cpu_ns'] and s['slices']
                  and 0 < s['from_ns'] <= s['to_ns'], 'Invalid task counters')
    d.require(a['pid'] == b['pid'] == row['pids'][role] and a['started_ticks'] == b['started_ticks'],
              'Process changed')
    diff = {k: b[k] - a[k] for k in FIELDS}
    d.require(all(v >= 0 for v in diff.values()) and diff['cpu_ns'] and diff['slices'],
              'Missing or regressing task counters')
    inner = b['from_ns'] - a['to_ns']
    outer = b['to_ns'] - a['from_ns']
    elapsed = round(row['sample']['elapsed_ms'] * 1e6)
    # Schedstat may charge the last scheduling interval at a boundary. Compare
    # with independently rounded process ticks, allowing 4 ticks for both edges.
    tick_ns = 1e9 / hz
    ticks = diff['user_ticks'] + diff['system_ticks']
    d.require(0 < elapsed <= inner and outer - elapsed <= 100_000_000, 'Counter window drift')
    d.require(ticks > 0 and abs(ticks * tick_ns - diff['cpu_ns']) <= 4 * tick_ns
              and diff['cpu_ns'] <= outer + 4 * tick_ns, 'CPU clocks disagree')
    requests = row['sample']['requests']
    return {'cpu_us': diff['cpu_ns'] / (1000 * requests),
            'wait_us': diff['wait_ns'] / (1000 * requests),
            'slices': diff['slices'], 'window_overhead_us': (outer - elapsed) / 1000}


def analyze(rows, hz):
    client = observer()
    _, servers = d.sources(d.HTTP.read_bytes())
    d.require(type(hz) is int and hz == 100, 'Expected Linux x64 USER_HZ')
    schedule = list(d.schedule(False))
    d.require(len(rows) == len(schedule) == 18, 'Incomplete CPU diagnostic')
    seen = set()
    measurements = []
    for row, key in zip(rows, schedule):
        d.require(row['kind'] == KIND, 'Wrong diagnostic')
        d.validate(dict(row, kind=d.KIND), key, False, client, servers)
        state = row['state']
        d.require(state == rows[0]['state'] and state['php'] == '8.5.13'
                  and state['laravel'] == 'v13.46.0' and row['system'] == 'Linux'
                  and row['machine'] == 'x86_64'
                  and all(v is None for k, v in state.items() if k.endswith('_ready')), 'Worker drift')
        d.require(set(row['cpu']) == {'before', 'after'} and set(row['pids']) == set(ROLES)
                  and all(set(s) == set(ROLES) for s in row['cpu'].values()), 'Missing counters')
        point = {'arm': key[2], 'block': key[0], 'wall_us': 1e6 / row['sample']['throughput']}
        for role in ROLES:
            point[role] = delta(row, role, hz)
            pid = row['pids'][role]
            d.require(type(pid) is int and pid not in seen, 'Repeated process')
            seen.add(pid)
        before, after = row['cpu']['before'], row['cpu']['after']
        d.require(before['worker']['to_ns'] <= before['client']['from_ns']
                  and after['client']['to_ns'] <= after['worker']['from_ns'], 'Counter order')
        measurements.append(point)
    medians = {}
    for arm in d.ARMS:
        points = [p for p in measurements if p['arm'] == arm]
        medians[arm] = {'wall_us': statistics.median(p['wall_us'] for p in points)}
        for role in ROLES:
            medians[arm][role] = {field: statistics.median(p[role][field] for p in points)
                                  for field in ('cpu_us', 'wait_us')}
    return {'kind': KIND, 'checked_http_responses': 18 * 20256,
            'median_us_per_completion': medians, 'hypothetical_native_divided_by_25_us':
            medians['native']['wall_us'] / 25, 'measurements': measurements}


def verify(folder, finished=True):
    if finished:
        d.require((folder / 'stage').read_text() == 'completed\n', 'Incomplete stage')
    d.require(re.fullmatch('[a-f0-9]{40}\n', (folder / 'diagnostic-commit').read_text())
              and re.fullmatch('sha256:[a-f0-9]{64}\n?', (folder / 'image').read_text()), 'Missing identities')
    d.require((folder / 'inputs.sha256').read_text() == inputs(), 'Input mismatch')
    raw = (folder / 'before.json').read_bytes()
    d.require(raw == (folder / 'after.json').read_bytes(), 'Environment changed')
    witness = json.loads(raw)
    linux.validate(witness['base'])
    d.require(witness['kind'] == KIND and witness['observer_sha256'] == d.sha(observer().encode()),
              'Observer drift')
    report = analyze([json.loads(line) for line in (folder / 'rows.jsonl').read_bytes().splitlines()],
                     witness['ticks_per_second'])
    d.require(json.loads((folder / 'summary.json').read_bytes()) == report, 'Summary disagreement')
    return report


def sample(root, key, log):
    block, position, arm = key
    with subprocess.Popen([*d.PHP, root / f'{arm}.php', *OPTIONS], stdout=subprocess.PIPE,
                          stderr=log, stdin=subprocess.DEVNULL) as worker:
        try:
            with selectors.DefaultSelector() as selector:
                selector.register(worker.stdout, selectors.EVENT_READ)
                d.require(selector.select(60), 'Startup timeout')
            state = json.loads(worker.stdout.readline(8192))
            address = state.pop('address')
            d.require(re.fullmatch(r'127\.0\.0\.1:[1-9]\d{0,4}', address), 'Unexpected listener')
            with subprocess.Popen([*d.PHP, root / 'observer.php', address, '20000', str(worker.pid)],
                                  stdout=subprocess.PIPE, stderr=log, stdin=subprocess.DEVNULL) as client:
                try:
                    stdout, _ = client.communicate(timeout=180)
                except subprocess.TimeoutExpired:
                    client.kill()
                    raise
                d.require(client.returncode == 0 and worker.poll() is None, 'Client or worker exited')
        finally:
            if worker.poll() is None:
                worker.terminate()
                try:
                    worker.wait(timeout=5)
                except subprocess.TimeoutExpired:
                    worker.kill()
                    raise
    d.require(log.tell() == 0, 'Unexpected PHP stderr')
    _, servers = d.sources(d.HTTP.read_bytes())
    return {'kind': KIND, 'smoke': False, 'block': block, 'position': position, 'arm': arm,
            'state': state, 'system': platform.system(), 'machine': platform.machine(),
            'client_sha256': linux.digest(root / 'observer.php'),
            'server_sha256': d.sha(servers[arm].encode()), 'pids': {'worker': worker.pid, 'client': client.pid},
            **json.loads(stdout)}


def measure(folder):
    d.require(platform.system() == 'Linux' and platform.machine() == 'x86_64', 'Linux x64 required')
    hz = os.sysconf('SC_CLK_TCK')

    def witness(phase):
        report = {'kind': KIND, 'base': linux.capture(root), 'ticks_per_second': hz,
                  'observer_sha256': linux.digest(root / 'observer.php')}
        d.require(report['observer_sha256'] == d.sha(observer().encode()), 'Observer source changed')
        with (folder / f'{phase}.json').open('x') as stream:
            print(json.dumps(report, indent=2), file=stream)

    with tempfile.TemporaryDirectory(prefix='elide-transport-cpu-') as temp:
        made = subprocess.run([*d.PHP, d.APP, '--cached-graphs', '--export-fixture'],
                              env=dict(os.environ, TMPDIR=temp), capture_output=True, timeout=180, check=True)
        root = Path(made.stdout.decode().strip()).resolve()
        d.require(not made.stderr and root.parent == Path(temp).resolve()
                  and re.fullmatch('elide-application-benchmark-[a-f0-9]{12}', root.name), 'Fixture export')
        d.require(linux.digest(root / 'app/Workload.php') == d.WORKLOAD_SHA, 'Synthetic source drift')
        bootstrap = (root / 'run.php').read_text().split('$samples = [];')[0]
        d.require(d.sha(bootstrap.encode()) == linux.PREFIX, 'Unexpected bootstrap')
        client, servers = d.sources(d.HTTP.read_bytes())
        (root / 'client.php').write_text(client)
        (root / 'observer.php').write_text(observer())
        for arm, server in servers.items():
            (root / f'{arm}.php').write_text(bootstrap + server)
        witness('before')
        rows = []
        with (folder / 'rows.jsonl').open('x') as stream, tempfile.TemporaryFile() as log:
            for key in d.schedule(False):
                row = sample(root, key, log)
                print(json.dumps(row, separators=(',', ':')), file=stream, flush=True)
                rows.append(row)
                d.validate(dict(row, kind=d.KIND), key, False, observer(), servers)
                for role in ROLES:
                    delta(row, role, hz)
        witness('after')
    with (folder / 'summary.json').open('x') as stream:
        print(json.dumps(analyze(rows, hz), indent=2), file=stream)
    return verify(folder, finished=False)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action', choices=['run', 'check', 'verify'])
    parser.add_argument('folder', type=Path)
    args = parser.parse_args()
    if args.action == 'run':
        result = measure(args.folder)
    else:
        result = verify(args.folder, finished=args.action == 'verify')
    print(json.dumps(result['median_us_per_completion'], indent=2))
