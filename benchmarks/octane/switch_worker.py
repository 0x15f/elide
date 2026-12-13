"""Check an in-flight cold autoload across two immutable Octane releases."""

import errno
import hashlib
import http.client
import json
import os
from pathlib import Path
import re
import select
import signal
import socket
import subprocess
import sys
import time

from run_arm import validate
from switch.prepare import sources

HERE = Path(__file__).resolve().parent
PORT = {'A': 18081, 'B': 18082}
GATE = Path('/tmp')
ORDER = (
    'current-A', 'start-A', 'warm-A', 'held-A', 'current-B', 'start-B', 'warm-B',
    'cold-B', 'resume-A', 'cold-A', 'drain-A', 'warm-read-B', 'stable-B', 'drain-B',
)


def check(condition, message):
    if not condition:
        raise ValueError(message)


def same(left, right):
    return json.dumps(left, sort_keys=True, allow_nan=False) == json.dumps(right, sort_keys=True, allow_nan=False)


def sha(value):
    return hashlib.sha256(value).hexdigest()


def read(path):
    return json.loads(path.read_bytes())


def expected(release, phase, loaded):
    late = phase != 'warm'
    return json.dumps({
        'root': release, 'config': release, 'controller': release,
        'overlay': True, 'cold_before': loaded,
        'late': release if late else None, 'late_overlay': True if late else None,
    }, separators=(',', ':')).encode()


def source_identity(work):
    results = work / 'results'
    commit = (results / 'commit').read_text().strip()
    image = (results / 'image').read_text().strip()
    check(re.fullmatch('[0-9a-f]{40}', commit) and re.fullmatch('sha256:[0-9a-f]{64}', image),
          'Invalid revision or image')
    report = read(work / 'releases.json')
    check(report['candidate_commit'] == commit and
          (results / 'archive.sha256').read_text().strip() == report['archive_sha256'] + '  elide-candidate.zip',
          'Candidate archive identity')
    releases = report['releases']
    check(set(releases) == {'A', 'B'}, 'Release inventory')
    for key, records in releases.items():
        check(all(re.fullmatch('[0-9a-f]{64}', value) for value in records.values()), 'Release digest')
        lock = work / 'apps' / key / 'composer.lock'
        check(records['composer.lock'] == sha(lock.read_bytes()), 'Lock digest')
        packages = {pkg['name']: pkg for pkg in read(lock)['packages']}
        check(packages['0x15f/elide']['dist']['reference'] == commit
              and packages['laravel/octane']['dist']['reference'] == '13cf8263b594cd1dbb638c4d4773e83430fe7dd8'
              and '0x15f/rawdog' not in packages, 'Unexpected locked dependencies')
        for name, source in sources(key).items():
            check(records[name] == sha(source.encode()), 'Unexpected source: ' + name)
    for name in ('composer.lock', '.elide/source/app/Workload.php'):
        check(releases['A'][name] == releases['B'][name], 'Unexpected divergence: ' + name)
    for name in ('bootstrap/cache/config.php', '.elide/manifest.json',
                 '.elide/source/app/SwitchController.php', '.elide/source/app/LateMarker.php'):
        check(releases['A'][name] != releases['B'][name], 'Indistinct release: ' + name)
    return releases


def replay(rows, releases):
    check([row['step'] for row in rows] == list(ORDER), 'Incorrect switch ordering')
    events = {row['step']: row['data'] for row in rows}
    for release in PORT:
        check(events['current-' + release] == release, 'Unexpected symlink target')
        health = events['start-' + release]
        validate(health, 'elide')
        check(health['workload_sha256'] == releases[release]['.elide/source/app/Workload.php'],
              'Workload source not in active release')
        generation = events['warm-' + release]['generation']
        check(re.fullmatch(rf"{health['pid']}-[0-9a-f]{{12}}", generation), 'Worker generation')
        for n, (step, phase, loaded) in enumerate([
            ('warm', 'warm', False),
            ('cold', 'hold' if release == 'A' else 'read', False),
            *([('warm-read', 'read', True)] if release == 'B' else []),
        ], 1):
            check_response(events[step + '-' + release], release, phase, generation, n, loaded)
        check(same(events['drain-' + release], {'exit': 0, 'listener_closed': True, 'worker_gone': True}),
              'Worker did not drain')
    check(events['start-A']['pid'] != events['start-B']['pid'], 'Worker identity collision')
    validate(events['stable-B'], 'elide')
    check(events['stable-B'] == events['start-B'], 'B health changed')
    check(events['held-A'] == events['resume-A'] == events['warm-A']['generation'], 'Wrong gate owner')
    return {'extension': os.environ['OCTANE_EXTENSION'], 'workers': 2, 'switch_requests': 5,
            'health_checks': 3, 'drained': ['A', 'B']}


def begin(port, path, startup=None):
    connection = http.client.HTTPConnection('127.0.0.1', port, timeout=35 if path.endswith('/hold') else 5)
    try:
        if startup is not None:
            deadline = time.monotonic() + 12
            while True:
                check(startup.poll() is None, 'Server exited on startup')
                try:
                    connection.connect()
                    break
                except ConnectionRefusedError:
                    if time.monotonic() >= deadline:
                        raise
                    time.sleep(0.1)
        connection.request('GET', path, headers={'Accept': 'application/json', 'Connection': 'close'})
        return connection
    except BaseException:
        connection.close()
        raise


def healthy(server, port, startup=False):
    connection = begin(port, '/bench/health', server if startup else None)
    try:
        response = connection.getresponse()
        body = response.read(4097)
        check(response.status == 200 and response.isclosed() and len(body) <= 4096, 'Bad health response')
        data = json.loads(body)
        validate(data, 'elide')
        return data
    finally:
        connection.close()


def pending(connection):
    check(connection.sock is not None and not select.select([connection.sock], [], [], 0)[0],
          'A responded or closed before B completed')


def finish(connection):
    try:
        response = connection.getresponse()
        body = response.read(4097)
        check(response.isclosed() and len(body) <= 4096, 'Invalid payload length')
        return {'status': response.status, 'generation': response.getheader('X-Bench-Generation'),
                'count': response.getheader('X-Bench-Worker-Count'), 'body_sha256': sha(body)}
    finally:
        connection.close()


def check_response(row, release, phase, generation, count, loaded=False):
    check(same(row, {'status': 200, 'generation': generation, 'count': str(count),
                  'body_sha256': sha(expected(release, phase, loaded))}), f'{release}/{phase} mismatch')


def replace_link(current, target):
    temp = current.with_name('next')
    temp.symlink_to(target, target_is_directory=True)
    temp.replace(current)
    check(current.is_symlink() and current.resolve(strict=True) == target, 'Release symlink mismatch')
    return target.name


def drain(server, release, pid, state):
    # Signal the Swoole master only after the tested HTTP request has returned.
    # The pinned Artisan stop command otherwise kills workers directly.
    ids = read(state)
    master, manager = ids['masterProcessId'], ids['managerProcessId']
    members = (master, manager, pid)
    check(server.poll() is None and len({server.pid, *members}) == 4
          and all(type(p) is int and p > 1 and os.getsid(p) == server.pid for p in members),
          'Unexpected process ownership')
    os.kill(master, signal.SIGTERM)
    code = server.wait(timeout=15)
    check(code == 0, 'Octane did not exit cleanly')
    with socket.socket() as probe:
        probe.settimeout(2)
        check(probe.connect_ex(('127.0.0.1', PORT[release])) == errno.ECONNREFUSED, 'Listener survived drain')
    # Include the task worker, whose PID is absent from the Octane state file.
    for path in Path('/proc').iterdir():
        if path.name.isdecimal():
            try:
                check(os.getsid(int(path.name)) != server.pid, 'Process survived drain')
            except ProcessLookupError:
                pass
    return {'exit': code, 'listener_closed': True, 'worker_gone': True}


def exercise(work):
    check(work == Path('/work') and Path('/.dockerenv').exists(), 'Run in the isolated test image only')
    results = work / 'results'
    releases = source_identity(work)
    current, ready, resume = [GATE / name for name in ('current', 'ready', 'resume')]
    check(not any(os.path.lexists(path) for path in (current, ready, resume)), 'Stale test state')
    entries = []

    def emit(step, data):
        entry = {'step': step, 'data': data}
        with (results / 'events.jsonl').open('a') as stream:
            print(json.dumps(entry), file=stream)
        entries.append(entry)
        print(step, flush=True)
        return data

    def start(release):
        emit('current-' + release, replace_link(current, work / 'apps' / release))
        port = PORT[release]
        with (results / (release + '.log')).open('xb') as log:
            server = subprocess.Popen(['sh', '/scripts/switch/start.sh', str(port)],
                                      stdout=log, stderr=subprocess.STDOUT, start_new_session=True)
        health = emit('start-' + release, healthy(server, port, startup=True))
        pid = health['pid']
        check(health['workload_sha256'] == releases[release]['.elide/source/app/Workload.php'], 'Unexpected workload')
        first = emit('warm-' + release, finish(begin(port, '/bench/switch/warm')))
        generation = first['generation']
        check(re.fullmatch(rf'{pid}-[0-9a-f]{{12}}', generation), 'Worker generation')
        check_response(first, release, 'warm', generation, 1)
        return server, pid, generation

    def stop(server, release, pid):
        state = work / 'apps' / release / 'storage/logs/octane-server-state.json'
        emit('drain-' + release, drain(server, release, pid, state))

    # A failed run exits its disposable container. No state is rescued or retried.
    a, old_pid, old = start('A')
    held = begin(PORT['A'], '/bench/switch/hold')
    try:
        deadline = time.monotonic() + 5
        while not ready.is_file() or ready.read_text() == '':
            pending(held)
            check(time.monotonic() < deadline, 'A did not reach the cold gate')
            time.sleep(0.02)
        check(ready.read_text() == old, 'Unexpected ready marker')
        pending(held)
        emit('held-A', old)
        b, new_pid, new = start('B')
        check(new_pid != old_pid, 'Expected an independent worker')
        cold = emit('cold-B', finish(begin(PORT['B'], '/bench/switch/read')))
        check_response(cold, 'B', 'read', new, 2)
        pending(held)
        check(a.poll() is None and b.poll() is None, 'Worker exit during overlap')
        signal_file = GATE / 'resume.tmp'
        signal_file.write_text(old)
        signal_file.replace(resume)
        emit('resume-A', old)
        check_response(emit('cold-A', finish(held)), 'A', 'hold', old, 2)
    finally:
        held.close()
    stop(a, 'A', old_pid)
    again = emit('warm-read-B', finish(begin(PORT['B'], '/bench/switch/read')))
    check_response(again, 'B', 'read', new, 3, True)
    emit('stable-B', healthy(b, PORT['B']))
    stop(b, 'B', new_pid)
    check(current.resolve(strict=True) == work / 'apps/B', 'B is no longer current')
    subprocess.run([sys.executable, '-B', '/scripts/switch/prepare.py', 'check',
                    (results / 'commit').read_text().strip()], check=True, cwd=work)
    summary = replay(entries, releases)
    with (results / 'summary.json').open('x') as stream:
        json.dump(summary, stream, indent=2)
        stream.write('\n')


if __name__ == '__main__':
    mode, directory = sys.argv[1:]
    root = Path(directory).resolve()
    if mode == 'exercise':
        exercise(root)
    elif mode == 'verify':
        rows = [json.loads(line) for line in (root / 'results/events.jsonl').read_text().splitlines()]
        result = replay(rows, source_identity(root))
        check(same(result, read(root / 'results/summary.json')), 'Summary mismatch')
        print(json.dumps(result))
    else:
        raise ValueError('Expected exercise or verify')
