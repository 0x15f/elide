"""Check worker isolation and recovery under Octane. No performance measurements."""

import argparse
import hashlib
import http.client
import json
import os
from pathlib import Path
import re
import subprocess

from run_arm import PORT, healthcheck, validate

HERE = Path(__file__).resolve().parent
PHASES = ('clean', 'swap', 'fail', 'recover') * 3
ARMS = ('rawdog', 'elide')
ORDER = ('rawdog', 'elide', 'elide', 'rawdog')


def check(condition, label):
    if not condition:
        raise ValueError(label)


def digest(data):
    return hashlib.sha256(data).hexdigest()


def write(path, data):
    with path.open('x') as stream:
        json.dump(data, stream, indent=2)
        stream.write('\n')


def expected(number, phase):
    rid = f'q{number:04d}'
    changed = phase in ('swap', 'fail')
    original = 'original:' + rid
    body = {
        'request': rid, 'phase': phase, 'scope': rid, 'same_scope': True,
        'graph': 21, 'before': original,
        'after': 'swapped:' + rid if changed else original,
        'service': 'bound:' + rid if changed else original,
        'events': ['before:' + rid, 'resolving:bound:' + rid, 'after:bound:' + rid] if changed else [],
        'handled': phase == 'fail',
    }
    return json.dumps(body, separators=(',', ':')).encode()


def fetch(port, number, phase):
    client = http.client.HTTPConnection('127.0.0.1', port, timeout=5)
    try:
        client.request('GET', '/bench/lifecycle/' + phase, headers={
            'Accept': 'application/json', 'X-Bench-Request': f'q{number:04d}', 'Connection': 'close',
        })
        response = client.getresponse()
        body = response.read(4097)
        check(response.isclosed() and len(body) <= 4096, 'Oversized or incomplete lifecycle response')
        return {
            'status': response.status,
            'generation': response.getheader('X-Bench-Generation'),
            'count': response.getheader('X-Bench-Worker-Count'),
            'location': response.getheader('X-Bench-Lifecycle'),
            'body_sha256': digest(body),
        }
    finally:
        client.close()


def check_row(row, arm, generation, number, phase):
    wanted = {
        'status': 409 if phase == 'fail' else 200,
        'generation': generation, 'count': str(number),
        'location': 'source' if arm == 'rawdog' else 'overlay',
        'body_sha256': digest(expected(number, phase)),
    }
    check(row == wanted and type(row['status']) is int, f'{arm} #{number} {phase} mismatch')


def probe(arm, directory, pid, port=PORT):
    generation = None
    for number, phase in enumerate(PHASES, 1):
        row = fetch(port, number, phase)
        write(directory / f'{number:02}.json', row)
        if generation is None:
            generation = row['generation']
            check(re.fullmatch(rf'{pid}-[0-9a-f]{{12}}', generation or ''), 'Invalid worker generation')
        check_row(row, arm, generation, number, phase)


def worker(arm, directory):
    server = subprocess.Popen(['sh', '/opt/octane/start.sh', arm, str(PORT)])
    try:
        before = healthcheck(server, arm, directory / 'health.json', startup=True)
        probe(arm, directory, before['pid'])
        after = healthcheck(server, arm, directory / 'after.json')
        check(before == after, 'Health changed during probe')
    finally:
        if server.poll() is None:
            server.terminate()
            try:
                server.wait(timeout=20)
            except subprocess.TimeoutExpired:
                server.kill()
                server.wait()
                raise


def read(path):
    return json.loads(path.read_bytes())


def replay(results):
    generations = set()
    workloads = {}
    expected_dirs = {f'{index}-{arm}' for index, arm in enumerate(ORDER)}
    check({d.name for d in results.iterdir() if d.is_dir()} == expected_dirs, 'Worker inventory')
    for index, arm in enumerate(ORDER):
        folder = results / f'{index}-{arm}'
        check((folder / 'exit').read_text() == '0', 'Worker process failed')
        before, after = read(folder / 'health.json'), read(folder / 'after.json')
        validate(before, arm)
        validate(after, arm)
        check(before == after, 'Health changed during probe')
        check(workloads.setdefault(arm, before['workload_sha256']) == before['workload_sha256'],
              'Source changed across launches')
        check({p.name for p in folder.glob('*.json')} ==
              {'health.json', 'after.json'} | {f'{n:02}.json' for n in range(1, len(PHASES) + 1)},
              'Unexpected or missing responses')
        generation = None
        for number, phase in enumerate(PHASES, 1):
            row = read(folder / f'{number:02}.json')
            if generation is None:
                generation = row['generation']
                check(re.fullmatch(rf"{before['pid']}-[0-9a-f]{{12}}", generation or ''), 'Invalid worker generation')
                check(generation not in generations, 'Worker generation reused across launches')
                generations.add(generation)
            check_row(row, arm, generation, number, phase)
    check(workloads['rawdog'] == digest((HERE / 'fixture/Workload.php').read_bytes())
          and workloads['elide'] != workloads['rawdog'], 'Expected original and transformed workloads')
    return {'extension': os.environ['OCTANE_EXTENSION'], 'workers': len(generations),
            'responses': len(ORDER) * len(PHASES), 'handled_errors': len(ORDER) * PHASES.count('fail'),
            'workloads': workloads}


def inputs(work):
    results = work / 'results'
    commit = (results / 'commit').read_text().strip()
    image = (results / 'image').read_text().strip()
    check(re.fullmatch(r'[0-9a-f]{40}', commit) and re.fullmatch(r'sha256:[0-9a-f]{64}', image),
          'Missing image or commit')
    parity = read(work / 'dependency-parity.json')
    check(parity['status'] == 'EXACT-SHARED-DEPENDENCY-PARITY' and parity['candidate_commit'] == commit,
          'Unexpected package or commit')
    check((results / 'archive.sha256').read_text().strip() == parity['archive_sha256'] + '  elide-candidate.zip',
          'Unexpected candidate archive')
    sources = read(work / 'apps/source-manifest.json')
    for arm in ARMS:
        check(parity['locks'][arm] == digest((work / 'apps' / arm / 'composer.lock').read_bytes()),
              'Installed package lock changed')
        for name in ('Lifecycle.php', 'Workload.php', 'HealthController.php', 'Models.php'):
            check(sources[arm]['app/' + name] == digest((HERE / 'fixture' / name).read_bytes()),
                  'Unexpected fixture source')
    check(sources['rawdog']['bootstrap/app.php'] == sources['elide']['bootstrap/app.php'],
          'Different bootstrap across arms')
    return image


def compiled_sources(directory):
    artifacts = read(directory / 'manifest.json')['artifacts']
    result = {}
    for name in ('Workload.php', 'Lifecycle.php'):
        relative = 'source/app/' + name
        result[name] = digest((directory / relative).read_bytes())
        check(result[name] == artifacts[relative], 'Compiled source differs from manifest')
    return result


def check_compiled(summary, hashes):
    check(set(hashes) == {'Workload.php', 'Lifecycle.php'} and
          all(re.fullmatch('[0-9a-f]{64}', value) for value in hashes.values()), 'Invalid artifact hashes')
    check(summary['workloads']['elide'] == hashes['Workload.php'], 'Unexpected candidate workload')


def run(work):
    image = inputs(work)
    results = work / 'results'
    sources = read(work / 'apps/source-manifest.json')
    for arm in ARMS:
        for name in ('app/Lifecycle.php', 'app/Workload.php', 'app/Models.php',
                     'app/HealthController.php', 'bootstrap/app.php'):
            check(digest((work / 'apps' / arm / name).read_bytes()) == sources[arm][name],
                  'Prepared application source changed')
    dbs = [work / 'apps' / arm / 'database/fixture.sqlite' for arm in ARMS]
    checksum = digest(dbs[0].read_bytes())
    (results / 'database.sha256').write_text(checksum + '\n')
    for index, arm in enumerate(ORDER):
        check(all(digest(db.read_bytes()) == checksum for db in dbs), 'Database changed')
        folder = results / f'{index}-{arm}'
        folder.mkdir()
        command = [
            'docker', 'run', '--rm', '--network=none',
            '-v', f'{work}:/work', '-v', f'{HERE}:/scripts:ro', image,
            'python3', '-B', '/scripts/lifecycle.py', 'worker', f'/work/results/{folder.name}', '--arm', arm,
        ]
        with (folder / 'server.log').open('xb') as log:
            status = subprocess.run(command, stdout=log, stderr=subprocess.STDOUT)
        (folder / 'exit').write_text(str(status.returncode))
        status.check_returncode()
    check(all(digest(db.read_bytes()) == checksum for db in dbs), 'Database changed')
    summary = replay(results)
    # The private build directory belongs to the setup container. Check the
    # original files with its image and expose only the two verified hashes.
    hashes = json.loads(subprocess.check_output([
        'docker', 'run', '--rm', '--network=none', '--read-only',
        '-v', f'{work}:/work:ro', '-v', f'{HERE}:/scripts:ro', image,
        'python3', '-B', '/scripts/lifecycle.py', 'manifest', '/work/apps/elide/.elide',
    ]))
    check_compiled(summary, hashes)
    write(results / 'compiled.json', hashes)
    write(results / 'summary.json', summary)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('mode', choices=['run', 'verify', 'worker', 'manifest'])
    parser.add_argument('directory', type=Path)
    parser.add_argument('--arm', choices=ARMS)
    args = parser.parse_args()
    directory = args.directory.resolve()
    if args.mode == 'manifest':
        print(json.dumps(compiled_sources(directory)))
    elif args.mode == 'worker':
        if not args.arm:
            parser.error('--arm required for worker')
        worker(args.arm, directory)
    elif args.mode == 'run':
        run(directory)
    else:
        inputs(directory)
        result = replay(directory / 'results')
        check_compiled(result, read(directory / 'results/compiled.json'))
        check(result == read(directory / 'results/summary.json'), 'Incorrect summary')
        print(json.dumps(result, indent=2))
