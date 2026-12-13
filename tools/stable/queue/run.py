"""Run a database queue producer and an actual bounded queue:work daemon per arm."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile

HERE = Path(__file__).resolve().parent


def check(condition, message):
    if not condition:
        raise ValueError(message)


def digest(file):
    return hashlib.sha256(file.read_bytes()).hexdigest()


def snapshot(app):
    return {p.relative_to(app).as_posix(): digest(p)
            for name in ('app', '.elide') for p in sorted((app / name).rglob('*')) if p.is_file()}


def expected():
    trace = []
    for sequence, (label, attempt) in enumerate((
        ('poison', 1), ('recover', 1), ('bound', 1), ('poison', 2), ('recover', 2),
    ), 1):
        def record(name):
            trace.append([name, label, attempt, sequence])

        record('JobProcessing')
        if label == 'bound':
            trace.append(['bound', sequence, True, True])
        else:
            trace.append(['handle', label, attempt, sequence, True, True, True])
        failed = label == 'poison' or (label == 'recover' and attempt == 1)
        if failed:
            if attempt == 2:
                trace.append(['failure-hook', label, 'controlled-poison'])
                record('JobFailed')
            record('JobExceptionOccurred')
            if attempt == 1:
                record('JobReleasedAfterException')
        else:
            record('JobProcessed')
        trace.append(['JobAttempted', label, attempt, sequence, not failed])
    trace.append(['stop', 0, 'empty', 5])
    return trace


def run_arm(arm, loader, work):
    app = work / arm
    for folder in ('app', 'bootstrap/cache', 'storage/logs'):
        (app / folder).mkdir(parents=True)
    (app / 'composer.json').write_text('{"name":"fixture/async-worker","autoload":{"psr-4":{"StableQueue\\\\":"app/"}}}')
    (app / 'app/Fixture.php').write_bytes((HERE / 'Fixture.php').read_bytes())
    (app / 'queue.sqlite').touch()
    env = {name: os.environ[name] for name in ('PATH', 'SYSTEMROOT', 'LANG') if name in os.environ}
    env.update(HOME=str(app), APP_ENV='production', APP_DEBUG='false', APP_KEY='q' * 32,
               DB_CONNECTION='sqlite', DB_DATABASE=str(app / 'queue.sqlite'), CACHE_STORE='array',
               LOG_CHANNEL='single', SESSION_DRIVER='array', QUEUE_CONNECTION='database')

    def php(stage):
        proc = subprocess.run(['php', str(HERE / 'probe.php'), str(loader), arm, stage],
                              cwd=app, env=env, timeout=60, capture_output=True, text=True)
        check(proc.returncode == 0 and not proc.stderr and proc.stdout.startswith('{'),
              f'{arm} {stage} failed: {proc.stderr[:600]} {proc.stdout[:600]}')
        return json.loads(proc.stdout)

    compiler = php('compile') if arm == 'production' else None
    original = snapshot(app)
    producer = php('enqueue')
    check(producer['queued'] == 3, 'Producer count differs')
    worker = php('drain')
    check(snapshot(app) == original, 'Source or artifact changed during execution')
    return {'compiler': compiler, 'files': original, 'producer': producer, 'worker': worker}


def protocol():
    return {name: digest(HERE / name) for name in ['run.py', 'probe.php', 'Fixture.php']}


def verify(report):
    check(set(report) == {'status', 'schema', 'kind', 'arms', 'protocol'}
          and report['status'] == 'pass' and type(report['schema']) is int and report['schema'] == 1
          and report['kind'] == 'sqlite-queue-worker' and report['protocol'] == protocol(), 'Invalid queue report')
    arms = report['arms']
    check(set(arms) == {'native', 'production'}
          and all(set(arm) == {'compiler', 'files', 'producer', 'worker'} for arm in arms.values()),
          'Unexpected arm fields')
    native, production = arms['native'], arms['production']
    for arm in [native, production]:
        data = arm['producer']
        check(set(data) == {'laravel', 'php', 'queued'} and data['queued'] == 3 and type(data['queued']) is int
              and all(re.fullmatch(r'[0-9]+[.][0-9]+[.][0-9]+[-+.a-zA-Z0-9]*', data[k]) for k in ('php', 'laravel')),
              'Invalid producer evidence')
    check(native['producer'] == production['producer'], 'Producer parity failed')
    check(native['files'] == {'app/Fixture.php': digest(HERE / 'Fixture.php')}
          and production['files']['app/Fixture.php'] == native['files']['app/Fixture.php'],
          'Unexpected input or generated files in native arm')
    check(native['compiler'] is None and set(production['compiler']) == {'format', 'methods'}
          and type(production['compiler']['format']) is int and production['compiler']['format'] > 0
          and production['compiler']['methods'] ==
          [r'StableQueue\Work::handle', r'StableQueue\BoundWork::handle'], 'Missing compiled method')
    files = {
        '.elide-build', '.gitignore', 'Application.php', 'BuildsServices.php', 'BusPlans.php', 'CallsServices.php',
        'Container.php', 'EloquentDispatch.php', 'FacadePlans.php', 'Facades.php', 'MacroDispatch.php', 'autoload.php',
        'framework/BusDispatcher.php', 'framework/Container.php', 'framework/Dispatcher.php', 'framework/Facade.php',
        'manifest.json', 'source/app/Fixture.php',
    }
    check(set(production['files']) == {'.elide/' + name for name in files} | {'app/Fixture.php'}
          and all(re.fullmatch('[a-f0-9]{64}', value) for value in production['files'].values()),
          'Unexpected production inventory')
    for arm, caller in [('native', 'BoundMethod.php'), ('production', 'CallsServices.php')]:
        worker = arms[arm]['worker']
        target = dict(caller=caller, handle_calls=4, trace=expected(), remaining=0, failed='poison')
        check(json.dumps(worker, sort_keys=True) == json.dumps(target, sort_keys=True),
              f'{arm} worker lifecycle differs: {worker}')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('app_root', type=Path)
    parser.add_argument('output_dir', type=Path)
    args = parser.parse_args()
    loader = (args.app_root / 'vendor/autoload.php').resolve(strict=True)
    output = args.output_dir.resolve()
    output.mkdir(parents=True, mode=0o700, exist_ok=False)
    with tempfile.TemporaryDirectory(prefix='elide-async-') as tmp:
        arms = {arm: run_arm(arm, loader, Path(tmp)) for arm in ('native', 'production')}
    report = {'status': 'pass', 'schema': 1, 'kind': 'sqlite-queue-worker', 'arms': arms,
              'protocol': protocol()}
    verify(report)
    (output / 'summary.json').write_text(json.dumps(report, indent=2) + '\n')
    print('PASS SQLite queue worker parity')


if __name__ == '__main__':
    main()
