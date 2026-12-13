"""Single-release Octane reload under an active, explicitly gated HTTP request."""

import json
import os
from pathlib import Path
import re
import subprocess
import sys
import time

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
from lifecycle import ARMS, check, check_row, digest, fetch, inputs, read, write
from recycle import LIMIT, server_snapshot, validate_process, wait_retired
from reload.prepare import RELEASE, additions
from run_arm import PORT, healthcheck, validate
from switch_worker import GATE, PORT as PORTS, begin, drain, finish, pending, same

PHASES = ('swap', 'fail', 'recover')
FILES = ('Workload.php', 'Lifecycle.php', 'SwitchController.php', 'LateMarker.php')
STEPS = ('started', 'before', 'held', 'reload-returned', 'resume', 'completed', 'retired',
         'replacement', 'after', 'stable', 'drained')


def verify_sources(work):
    image = inputs(work)
    for arm, files in read(work / 'apps/source-manifest.json').items():
        for path, source in additions().items():
            check(files[path] == digest(source.encode()), f'Unexpected fixture source {arm}/{path}')
    return image


def installed(work, arm):
    root = work / 'apps' / arm
    sources = read(work / 'apps/source-manifest.json')[arm]
    for path in ('bootstrap/app.php', 'config/release.php', 'app/HealthController.php',
                 *('app/' + name for name in FILES)):
        check(sources[path] == digest((root / path).read_bytes()), f'Unexpected installed {path}')
    manifest = root / '.elide/manifest.json'
    files = {path: digest((root / path).read_bytes()) for path in ('bootstrap/cache/config.php', 'composer.lock')}
    if arm == 'elide':
        data = read(manifest)
        check(data['format'] == 94, 'Expected format 94')
        files['manifest'] = digest(manifest.read_bytes())
        for name in FILES:
            path = 'source/app/' + name
            files[name] = digest((root / '.elide' / path).read_bytes())
            check(files[name] == data['artifacts'][path], 'Source differs from production artifact')
    else:
        check(not manifest.exists(), 'Unexpected baseline overlay')
        files.update({name: sources['app/' + name] for name in FILES})
    return files


def switch_digest(arm, read_late):
    overlay = arm == 'elide'
    body = {'root': arm, 'config': RELEASE, 'controller': RELEASE, 'overlay': overlay, 'cold_before': False,
            'late': RELEASE if read_late else None, 'late_overlay': overlay if read_late else None}
    return digest(json.dumps(body, separators=(',', ':')).encode())


def generation(rows, arm, pid):
    check(len(rows) == 4, 'Missing lifecycle or warm response')
    owner = rows[0]['generation']
    check(re.fullmatch(rf'{pid}-[0-9a-f]{{12}}', owner or ''), 'Wrong worker generation')
    for index, phase in enumerate(PHASES, 1):
        check_row(rows[index - 1], arm, owner, index, phase)
    check(same(rows[-1], {'status': 200, 'generation': owner, 'count': '4',
                          'body_sha256': switch_digest(arm, False)}), 'Expected cold marker before read')
    return owner


def late(response, arm, owner):
    check(same(response, {'status': 200, 'generation': owner, 'count': '5',
                          'body_sha256': switch_digest(arm, True)}), 'Wrong late source or worker')


def verify_arm(rows, arm, sources, lock):
    check([r['step'] for r in rows] == list(STEPS), 'Incomplete or reordered reload')
    events = {r['step']: r['data'] for r in rows}
    start = events['started']
    server, first, files = start['server'], start['health'], start['files']
    server_pids = validate_process(server)
    validate(first, arm)
    names = {'bootstrap/cache/config.php', 'composer.lock', *FILES}
    if arm == 'rawdog':
        check(all(files[name] == sources['app/' + name] for name in FILES), 'Baseline source changed')
    else:
        names.add('manifest')
        check(files['Workload.php'] != sources['app/Workload.php'], 'Expected compiled workload')
    check(set(files) == names and all(re.fullmatch('[0-9a-f]{64}', v) for v in files.values())
          and files['composer.lock'] == lock and files['Workload.php'] == first['workload_sha256'],
          'Unexpected file identity')
    old = generation(events['before'], arm, first['pid'])
    check(events['held'] == events['resume'] == old, 'Barrier owner mismatch')
    check(same(events['reload-returned'], {'exit': 0, 'pending': old, 'server': server}),
          'Reload command did not finish while the original request was held')
    late(events['completed'], arm, old)
    check(same(events['retired'], {'pid': first['pid'], 'server': server}), 'Old worker did not retire')
    second = events['replacement']
    validate(second, arm)
    check(same(second, dict(first, pid=second['pid'])) and second['pid'] != first['pid']
          and all(h['pid'] > 1 and h['pid'] not in server_pids for h in (first, second)),
          'Expected a new HTTP worker on the same deployment')
    new = generation(events['after'][:-1], arm, second['pid'])
    late(events['after'][-1], arm, new)
    check(same(events['stable'], dict(start, health=second)), 'Changed server or release after reload')
    check(same(events['drained'], {'exit': 0, 'listener_closed': True, 'worker_gone': True}),
          'Incomplete server shutdown')
    return old, new


def replay(work):
    verify_sources(work)
    sources = read(work / 'apps/source-manifest.json')
    locks = read(work / 'dependency-parity.json')['locks']
    generations = set()
    for arm in ARMS:
        folder = work / 'results' / arm
        check((folder / 'exit').read_text() == '0', 'Failed worker exercise')
        rows = [json.loads(line) for line in (folder / 'events.jsonl').read_text().splitlines()]
        generations.update(verify_arm(rows, arm, sources[arm], locks[arm]))
    check(len(generations) == 4, 'Reused worker generation')
    return {'extension': os.environ['OCTANE_EXTENSION'], 'format': 94, 'generations': len(generations),
            'reloads': 2, 'health_checks': 6, 'application_responses': 20, 'handled_errors': 4}


def worker(work, arm):
    check(work == Path('/work') and Path('/.dockerenv').exists() and PORT == PORTS['A'],
          'Only the isolated test image is supported')
    verify_sources(work)
    root = work / 'apps' / arm
    state = root / 'storage/logs/octane-server-state.json'
    folder = work / 'results' / arm
    ready, resume = GATE / 'ready', GATE / 'resume'
    check(not any(os.path.lexists(p) for p in (ready, resume, state)), 'Stale signal or server state')
    # The first worker handles six requests including health. The second handles seven.
    check(LIMIT > 7, 'Automatic retirement would invalidate this test')
    env = dict(os.environ, BENCH_ARM=arm, APP_ENV='production', APP_DEBUG='false')
    server = subprocess.Popen(['php', 'artisan', 'octane:swoole', '--host=127.0.0.1', f'--port={PORT}',
                               '--workers=1', '--task-workers=1', f'--max-requests={LIMIT}', '--no-interaction'],
                              cwd=root, env=env, start_new_session=True)

    def emit(step, data):
        with (folder / 'events.jsonl').open('a') as log:
            print(json.dumps({'step': step, 'data': data}), file=log)

    def fresh(pid):
        check(os.getsid(pid) == server.pid, 'Unexpected worker session')
        rows = [fetch(PORT, n, phase) for n, phase in enumerate(PHASES, 1)]
        rows.append(finish(begin(PORT, '/bench/switch/warm')))
        return rows, generation(rows, arm, pid)

    first = healthcheck(server, arm, GATE / 'first.json', startup=True)
    process = server_snapshot(server, state)
    emit('started', {'server': process, 'health': first, 'files': installed(work, arm)})
    rows, old = fresh(first['pid'])
    emit('before', rows)
    held = begin(PORT, '/bench/switch/hold')
    try:
        deadline = time.monotonic() + 10
        while not ready.exists():
            pending(held)
            check(time.monotonic() < deadline, 'Controller never reached the barrier')
            time.sleep(0.02)
        check(ready.read_text() == old, 'Unexpected barrier owner')
        pending(held)
        emit('held', old)
        check(same(server_snapshot(server, state), process), 'Changed process before reload')
        result = subprocess.run(['php', 'artisan', 'octane:reload', '--server=swoole', '--no-interaction'],
                                cwd=root, env=env, timeout=10, capture_output=True, check=True)
        check(b'Reloading workers' in result.stdout, 'Unexpected Artisan output')
        pending(held)
        check(os.getsid(first['pid']) == server.pid, 'Original worker already exited')
        emit('reload-returned', {'exit': result.returncode, 'pending': old, 'server': server_snapshot(server, state)})
        temp = GATE / 'resume.pending'
        temp.write_text(old)
        temp.replace(resume)
        emit('resume', old)
        completed = finish(held)
        emit('completed', completed)
        late(completed, arm, old)
    finally:
        held.close()
    wait_retired(server, first['pid'])
    emit('retired', {'pid': first['pid'], 'server': server_snapshot(server, state)})
    second = healthcheck(server, arm, GATE / 'second.json')
    emit('replacement', second)
    rows, new = fresh(second['pid'])
    rows.append(finish(begin(PORT, '/bench/switch/read')))
    emit('after', rows)
    late(rows[-1], arm, new)
    stable = healthcheck(server, arm, GATE / 'stable.json')
    emit('stable', {'server': server_snapshot(server, state), 'health': stable, 'files': installed(work, arm)})
    emit('drained', drain(server, 'A', second['pid'], state))


if __name__ == '__main__':
    command, directory = sys.argv[1:]
    work = Path(directory).resolve(strict=True)
    if command in ARMS:
        worker(work, command)
    elif command in ('summarize', 'verify'):
        summary = replay(work)
        print(summary)
        path = work / 'results/summary.json'
        if command == 'verify':
            check(same(summary, read(path)), 'Unexpected summary')
        else:
            write(path, summary)
    else:
        raise ValueError('Use rawdog, elide, summarize or verify')
