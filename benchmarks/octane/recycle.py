"""Unmeasured Octane worker replacement using the existing lifecycle fixture."""

import os
from pathlib import Path
import re
import subprocess
import sys
import time

import lifecycle as lc
from lifecycle import check, read, write
from run_arm import PORT, healthcheck, validate
from switch_worker import PORT as DRAIN_PORTS, drain, same

PHASES = ('clean', 'swap', 'fail', 'recover') * 5
# Octane counts the initial health request. The fixture counter skips it.
STARTS = (1, 8, 16)
LIMIT = 8
SETTINGS = {'worker_num': 1, 'task_worker_num': 1, 'max_request': LIMIT,
            'task_max_request': LIMIT, 'enable_coroutine': False}


def validate_process(process):
    check(set(process) == {'artisan', 'master', 'manager', 'settings'}, 'Process fields')
    ids = [process[key] for key in ('artisan', 'master', 'manager')]
    check(all(type(pid) is int and pid > 1 for pid in ids) and len(set(ids)) == 3, 'Process identity')
    check(same(process['settings'], SETTINGS), 'Unexpected server settings')
    return ids


def server_snapshot(server, state):
    # Never copy the raw Octane state file. It contains a per-launch secret.
    record = read(state)
    config = record['state']
    options = config['defaultServerOptions']
    check(same(config['octaneConfig']['swoole'], {'clear_opcache': False}), 'Unexpected Swoole overrides')
    settings = {}
    for key, value in SETTINGS.items():
        actual = options[key]
        # CLI arguments may remain decimal strings in the Artisan state file.
        if type(value) is int and actual == str(value):
            actual = value
        settings[key] = actual
    process = {'artisan': server.pid, 'master': record['masterProcessId'],
               'manager': record['managerProcessId'], 'settings': settings}
    ids = validate_process(process)
    check(server.poll() is None and all(os.getsid(p) == server.pid for p in ids), 'Octane session changed')
    return process


def check_response(row, arm, number, phase, generations, pids, process):
    generation = row['generation']
    match = re.fullmatch(r'([1-9][0-9]*)-[0-9a-f]{12}', generation or '')
    check(match, 'Invalid generation')
    pid = int(match[1])
    if number in STARTS:
        check(pid > 1 and pid not in pids and pid not in validate_process(process),
              'Expected a new HTTP worker')
        pids.append(pid)
        generations.append(generation)
    local_count = number - STARTS[len(generations) - 1] + 1
    expected = {
        'status': 409 if phase == 'fail' else 200, 'generation': generations[-1],
        'count': str(local_count), 'location': 'source' if arm == 'rawdog' else 'overlay',
        'body_sha256': lc.digest(lc.expected(number, phase)),
    }
    check(same(expected, row), f'{arm} #{number} {phase} mismatch')
    return pid


def wait_retired(server, pid):
    deadline = time.monotonic() + 15
    while Path(f'/proc/{pid}').exists():
        check(server.poll() is None and time.monotonic() < deadline, 'Worker did not retire automatically')
        time.sleep(0.02)


def arm_run(work, arm):
    check(work == Path('/work') and Path('/.dockerenv').exists(), 'Isolated test image only')
    check(PORT == DRAIN_PORTS['A'], 'Unexpected drain port')
    lc.inputs(work)
    root = work / 'apps' / arm
    folder = work / 'results' / arm
    sources = read(work / 'apps/source-manifest.json')[arm]
    for name in ['app/Lifecycle.php', 'app/Workload.php', 'app/HealthController.php',
                 'app/Models.php', 'bootstrap/app.php']:
        check(sources[name] == lc.digest((root / name).read_bytes()), 'Unexpected fixture input')
    if arm == 'elide':
        write(work / 'results/compiled.json', lc.compiled_sources(root / '.elide'))
    state = root / 'storage/logs/octane-server-state.json'
    server = subprocess.Popen([
        'php', 'artisan', 'octane:swoole', '--host=127.0.0.1', f'--port={PORT}',
        '--workers=1', '--task-workers=1', f'--max-requests={LIMIT}', '--no-interaction',
    ], cwd=root, env=dict(os.environ, BENCH_ARM=arm, APP_ENV='production', APP_DEBUG='false'),
        start_new_session=True)
    # The worker is never signalled between requests. Failure exits its disposable container.
    probe(server, state, arm, folder)


def probe(server, state, arm, folder):
    health = healthcheck(server, arm, folder / 'health.json', startup=True)
    process = server_snapshot(server, state)
    write(folder / 'process.json', process)
    generations, pids = [], []
    for number, phase in enumerate(PHASES, 1):
        row = lc.fetch(PORT, number, phase)
        snapshot = server_snapshot(server, state)
        write(folder / f'{number:02}.json', {'response': row, 'process': snapshot})
        check(same(snapshot, process), 'Server changed during automatic replacement')
        pid = check_response(row, arm, number, phase, generations, pids, process)
        check(health['pid'] == pids[0], 'Unexpected initial worker')
        if number in STARTS:
            check(os.getsid(pid) == server.pid, 'Wrong HTTP worker session')
        if number + 1 in STARTS:
            wait_retired(server, pid)
            write(folder / f'retired-{number}.json', {'pid': pid, 'process': server_snapshot(server, state)})
    after = healthcheck(server, arm, folder / 'after.json')
    check(same(after, dict(health, pid=pids[-1])), 'Unexpected final worker')
    check(same(server_snapshot(server, state), process), 'Final server changed')
    write(folder / 'drain.json', drain(server, 'A', pids[-1], state))


def replay(results):
    check({p.name for p in results.iterdir() if p.is_dir()} == set(lc.ARMS), 'Unexpected arms')
    workloads, used = {}, set()
    for arm in lc.ARMS:
        folder = results / arm
        check((folder / 'exit').read_text() == '0', 'Worker run failed')
        expected = {'health.json', 'after.json', 'process.json', 'drain.json',
                    'retired-7.json', 'retired-15.json'} | {f'{i:02}.json' for i in range(1, len(PHASES) + 1)}
        check({p.name for p in folder.glob('*.json')} == expected, 'Incorrect observation inventory')
        before, after = read(folder / 'health.json'), read(folder / 'after.json')
        validate(before, arm)
        validate(after, arm)
        process = read(folder / 'process.json')
        validate_process(process)
        generations, pids = [], []
        for number, phase in enumerate(PHASES, 1):
            data = read(folder / f'{number:02}.json')
            check(set(data) == {'response', 'process'} and same(data['process'], process), 'Server changed')
            pid = check_response(data['response'], arm, number, phase, generations, pids, process)
            if number + 1 in STARTS:
                check(same(read(folder / f'retired-{number}.json'), {'pid': pid, 'process': process}),
                      'Mismatched retirement')
        check(len(generations) == 3 and not used.intersection(generations), 'Reused generation')
        used.update(generations)
        check(before['pid'] == pids[0] and same(after, dict(before, pid=pids[-1])), 'Health mismatch')
        check(same(read(folder / 'drain.json'), {'exit': 0, 'listener_closed': True, 'worker_gone': True}),
              'Incomplete final shutdown')
        workloads[arm] = before['workload_sha256']
    check(workloads['rawdog'] == lc.digest((lc.HERE / 'fixture/Workload.php').read_bytes())
          and workloads['elide'] != workloads['rawdog'], 'Incorrect workload identity')
    summary = {'extension': os.environ['OCTANE_EXTENSION'], 'workloads': workloads,
               'generations': len(used), 'automatic_replacements': len(used) - len(lc.ARMS),
               'responses': len(PHASES) * len(lc.ARMS), 'handled_errors': PHASES.count('fail') * len(lc.ARMS)}
    lc.check_compiled(summary, read(results / 'compiled.json'))
    return summary


def run(work):
    image = lc.inputs(work)
    results = work / 'results'
    databases = [work / 'apps' / arm / 'database/fixture.sqlite' for arm in lc.ARMS]
    checksum = lc.digest(databases[0].read_bytes())
    check(lc.digest(databases[1].read_bytes()) == checksum, 'Different fixture databases')
    (results / 'database.sha256').write_text(checksum + '\n')
    for arm in lc.ARMS:
        folder = results / arm
        folder.mkdir()
        storage = work / 'apps' / arm / 'storage'
        command = [
            'docker', 'run', '--rm', '--network=none', '--read-only', '--tmpfs', '/tmp:rw,nosuid,nodev',
            '-v', f'{work}:/work:ro', '-v', f'{results}:/work/results',
            '-v', f'{storage}:/work/apps/{arm}/storage', '-v', f'{lc.HERE}:/scripts:ro',
            image, 'python3', '-B', '/scripts/recycle.py', arm, '/work',
        ]
        with (folder / 'server.log').open('xb') as stream:
            status = subprocess.run(command, stdout=stream, stderr=subprocess.STDOUT)
        (folder / 'exit').write_text(str(status.returncode))
    lc.write(results / 'summary.json', replay(results))


if __name__ == '__main__':
    mode, path = sys.argv[1:]
    root = Path(path).resolve()
    if mode in lc.ARMS:
        arm_run(root, mode)
    elif mode == 'run':
        run(root)
    elif mode == 'verify':
        lc.inputs(root)
        summary = replay(root / 'results')
        check(same(summary, read(root / 'results/summary.json')), 'Summary mismatch')
        print(summary)
    else:
        raise ValueError('Expected run or verify')
