"""Verify the registered helper and compiled literal on independent Octane workers."""

import http.client
import json
from pathlib import Path
import re
import subprocess
import sys
import time

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
from lifecycle import ARMS, check, digest, read, write
from run_arm import PORT

PHASES = ('before', 'invalid', 'after') * 3
CONTROLLER = 'app/BridgeController.php'
HELPERS = {
    'rawdog': ('rawdog/src/functions.php', '94e84e9fd12239c96e6ac63539f7f096aaf733253097cdcdcac42c90aeae89aa'),
    'elide': ('elide/src/Runtime/rawdog.php', '08b9d948210d863bf9adf0a245efa6e6c594ea2decfc1f5e7cf228dca96de24d'),
}
EXTENSIONS = {'openswoole': '26.11.1', 'swoole': '6.3.1'}


def check_overlay(source):
    calls = [
        r"new \Illuminate\Database\Query\Expression('1 AS literal_value')",
        r"\Rawdog\rawdog($value)",
        r"\Rawdog\rawdog(value: '4 AS named_value')",
        r"$callback = \Rawdog\rawdog(...);",
        r"$callback('5 AS callable_value')",
        r"\Rawdog\rawdog('? AS rejected', [1])",
    ]
    check(all(source.count(call) == 1 for call in calls)
          and source.count(r'new \Illuminate\Database\Query\Expression(') == 1
          and source.count(r'\Rawdog\rawdog(') == 4, 'Unexpected literal lowering or helper fallback')


def expected(phase):
    if phase == 'invalid':
        return {'exception': 'InvalidArgumentException',
                'message': 'rawdog() does not accept bindings; use a query builder binding method.'}
    return {'row': {'literal_value': 1, 'dynamic_value': 2 if phase == 'before' else 3,
                    'named_value': 4, 'callable_value': 5}}


def verify_rows(rows, arm, extension, controller_sha, workload_sha):
    check(len(rows) == len(PHASES), 'Missing or extra responses')
    generation = rows[0]['generation']
    health = rows[0]['body']['health']
    pid = health['pid']
    size = health['jit_buffer_size']
    check(type(pid) is int and pid > 0 and re.fullmatch(rf'{pid}-[0-9a-f]{{12}}', generation), 'Bad generation')
    check(type(size) is int and 63 * 1024**2 <= size <= 64 * 1024**2, 'Bad JIT buffer')
    native = arm == 'rawdog'
    runtime = {
        'php': '8.5.13', extension: EXTENSIONS[extension], 'octane': 'v2.27.0',
        'rawdog_installed': native, 'rawdog_function': True, 'elide_installed': not native,
        'app_class': r'Illuminate\Foundation\Application' if native else r'Elide\Generated\Application',
        'pid': pid, 'opcache': True, 'jit': True, 'jit_kind': 5, 'jit_buffer_size': size,
        'raw_compiled': not native, 'workload_sha256': workload_sha, 'rawdog_calls': 3 if native else 0,
    }
    helper, helper_sha = HELPERS[arm]
    for number, (phase, row) in enumerate(zip(PHASES, rows), 1):
        wanted = {
            'status': 422 if phase == 'invalid' else 200, 'generation': generation, 'count': str(number),
            'body': {
                'phase': phase, 'health': runtime, 'controller': ('' if native else '.elide/source/') + CONTROLLER,
                'controller_sha256': controller_sha, 'helper': helper, 'helper_sha256': helper_sha,
                **expected(phase),
            },
        }
        check(json.dumps(row, sort_keys=True) == json.dumps(wanted, sort_keys=True),
              f'{arm} #{number} {phase} status, body or ownership mismatch')
    return generation


def fetch(server, number, phase):
    client = http.client.HTTPConnection('127.0.0.1', PORT, timeout=5)
    deadline = time.monotonic() + 20
    try:
        while True:
            check(server.poll() is None, 'Octane exited early')
            try:
                client.connect()
                break
            except ConnectionRefusedError:
                if number != 1 or time.monotonic() >= deadline:
                    raise
                time.sleep(0.1)
        client.request('GET', '/bench/bridge/' + phase, headers={'Accept': 'application/json', 'Connection': 'close'})
        response = client.getresponse()
        body = response.read(4097)
        check(response.isclosed() and len(body) <= 4096, 'Oversized or incomplete response')
        return {'status': response.status, 'generation': response.getheader('X-Bench-Generation'),
                'count': response.getheader('X-Bench-Worker-Count'), 'body': json.loads(body)}
    finally:
        client.close()


def worker(work, arm):
    app = work / 'apps' / arm
    results = work / 'results' / arm
    results.mkdir()
    check((app / CONTROLLER).read_bytes() == (HERE / 'BridgeController.php').read_bytes(), 'Source mismatch')
    if arm == 'elide':
        check(read(app / 'composer.json')['autoload']['files'] == ['bootstrap/rawdog.php']
              and (app / 'bootstrap/rawdog.php').read_bytes() == (HERE / 'rawdog.php').read_bytes(),
              'Missing application registration')
        manifest = read(app / '.elide/manifest.json')['artifacts']
        files = {}
        for name in (CONTROLLER, 'app/Workload.php'):
            path = 'source/' + name
            source = (app / '.elide' / path).read_bytes()
            check(digest(source) == manifest[path], 'Generated file differs from manifest')
            files[name] = digest(source)
            if name == CONTROLLER:
                (results / 'compiled.php').write_bytes(source)
                check_overlay(source.decode())
        write(results / 'compiled.json', files)
    server = subprocess.Popen(['sh', '/opt/octane/start.sh', arm, str(PORT)])
    try:
        for number, phase in enumerate(PHASES, 1):
            write(results / f'{number:02}.json', fetch(server, number, phase))
    finally:
        if server.poll() is None:
            server.terminate()
            try:
                server.wait(timeout=20)
            except subprocess.TimeoutExpired:
                server.kill()
                server.wait()
                raise


def replay(work, extension):
    results = work / 'results'
    parity = read(work / 'dependency-parity.json')
    commit = (results / 'commit').read_text().strip()
    check(re.fullmatch('[0-9a-f]{40}', commit) and parity['candidate_commit'] == commit
          and parity['status'] == 'EXACT-SHARED-DEPENDENCY-PARITY'
          and parity['archive_sha256'] == (results / 'archive.sha256').read_text().split()[0], 'Candidate mismatch')
    sources = read(work / 'apps/source-manifest.json')
    check(sources['rawdog']['bootstrap/app.php'] == sources['elide']['bootstrap/app.php']
          and sources['elide']['bootstrap/rawdog.php'] == digest((HERE / 'rawdog.php').read_bytes())
          and 'bootstrap/rawdog.php' not in sources['rawdog'], 'Bootstrap mismatch')
    compiled = read(results / 'elide/compiled.json')
    source = (results / 'elide/compiled.php').read_bytes()
    check_overlay(source.decode())
    check(digest(source) == compiled[CONTROLLER], 'Unexpected generated controller')
    generations = {}
    for arm in ARMS:
        check(parity['locks'][arm] == digest((work / 'apps' / arm / 'composer.lock').read_bytes()),
              'Dependency lock mismatch')
        for path in (HERE / 'BridgeController.php', HERE.parent / 'fixture/Workload.php'):
            check(sources[arm]['app/' + path.name] == digest(path.read_bytes()), 'Controller source mismatch')
        files = sources[arm] if arm == 'rawdog' else compiled
        paths = sorted((results / arm).glob('[0-9]*.json'))
        check([p.name for p in paths] == [f'{i:02}.json' for i in range(1, len(PHASES) + 1)], 'Response inventory')
        generations[arm] = verify_rows([read(path) for path in paths], arm, extension,
                                       files[CONTROLLER], files['app/Workload.php'])
    check(len(set(generations.values())) == len(ARMS), 'Reused worker')
    return {'extension': extension, 'commit': commit, 'workers': generations, 'responses': len(PHASES) * len(ARMS),
            'handled_errors': PHASES.count('invalid') * len(ARMS)}


if __name__ == '__main__':
    command, directory, target = sys.argv[1:]
    root = Path(directory).resolve()
    if command == 'worker' and target in ARMS:
        worker(root, target)
    elif command == 'verify' and target in EXTENSIONS:
        print(json.dumps(replay(root, target), indent=2))
    else:
        raise ValueError('Expected worker ROOT ARM or verify ROOT EXTENSION')
