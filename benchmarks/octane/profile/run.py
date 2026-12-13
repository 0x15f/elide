"""Profile both Octane arms in fresh offline containers. No throughput estimates."""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess

from prepare import COMMIT, HERE, digest
from replay import SERVER, replay


def wrap_server(source):
    if hashlib.sha256(source).hexdigest() != SERVER:
        raise ValueError('Unrecognized Octane server')
    start = b"$server->on('request', function ($request, $response) use ($server, $workerState, $serverState) {"
    end = b'    $workerState->worker->operationReleased();\n});'
    if source.count(start) != 1 or source.count(end) != 1:
        raise ValueError('Incompatible request adapter')
    return source.replace(start, b"""require_once '/observer/Observer.php';
$originalRequest = function ($request, $response) use ($server, $workerState, $serverState) {""").replace(
        end, b"""    $workerState->worker->operationReleased();
};
$observer = new OctaneDiagnostic\\Observer($originalRequest, $workerState);
$server->on('request', function ($request, $response) use ($observer) {
    try {
        $observer($request, $response);
    } catch (Throwable $e) {
        $error = fopen('/work/results/'.getenv('BENCH_ARM').'/observer-error.txt', 'x');
        if ($error) {
            fwrite($error, get_class($e).' in '.basename($e->getFile()).' line '.$e->getLine());
            fclose($error);
            error_log($e->getMessage());
        }
        throw $e;
    }
});""")


def run(work):
    results = work / 'results'
    image = (results / 'image').read_text().strip()
    inputs = json.loads((results / 'inputs.json').read_text())
    if inputs['commit'] != COMMIT or any(digest(work / 'context' / name) != expected
                                        for name, expected in inputs['files'].items()):
        raise ValueError('Prepared fixture changed')
    server = work / 'profile-server'
    server_path = 'vendor/laravel/octane/bin/swoole-server'
    raw = (work / 'apps/rawdog' / server_path).read_bytes()
    patched = wrap_server(raw)
    with server.open('xb') as stream:
        stream.write(patched)
    server.chmod(0o755)
    database = digest(work / 'apps/rawdog/database/fixture.sqlite')
    proof = {
        'server': SERVER, 'wrapped': digest(server), 'database': database,
        'scripts': {name: digest(HERE / name) for name in
                    ('prepare.py', 'run.py', 'Observer.php', 'observer.ini', 'replay.py')},
    }
    (results / 'probe.json').write_text(json.dumps(proof, indent=2) + '\n')
    for arm in ('rawdog', 'elide'):
        app = work / 'apps' / arm
        out = results / arm
        out.mkdir()
        if (app / server_path).read_bytes() != raw or digest(app / 'database/fixture.sqlite') != database:
            raise ValueError('Server or database differs')
        # Install only in these two isolated workers. The application files and original checkout stay read-only.
        command = [
            'docker', 'run', '--rm', '--network=none', '--read-only', '--tmpfs', '/tmp:rw,nosuid,nodev',
            '-v', f'{work}:/work:ro', '-v', f'{out}:/work/results/{arm}',
            '-v', f'{app}/storage:/work/apps/{arm}/storage',
            '-v', f'{server}:/work/apps/{arm}/{server_path}:ro',
            '-v', f'{work}/context:/scripts:ro', '-v', f'{HERE}:/observer:ro',
            '-v', f'{HERE}/observer.ini:/usr/local/etc/php/conf.d/zz-observer.ini:ro',
            image, 'python3', '-B', '/scripts/run_arm.py', arm, f'/work/results/{arm}',
        ]
        with (work / (arm + '.log')).open('xb') as log:
            status = subprocess.run(command, stdout=log, stderr=subprocess.STDOUT)
        (out / 'exit').write_text(str(status.returncode))
        status.check_returncode()
        if digest(app / 'database/fixture.sqlite') != database or (app / server_path).read_bytes() != raw:
            raise ValueError('Read-only fixture changed')
    # Stage marker is emitted only after the two full client checks and both CPU profiles validate.
    summary = replay(results)
    (results / 'summary.json').write_text(json.dumps(summary, indent=2) + '\n')
    print('Completed two diagnostic workers')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    run(parser.parse_args().work.resolve(strict=True))
