"""Compare native and generated SQLite transaction behavior in a disposable installed consumer."""
import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess

HERE = Path(__file__).resolve().parent
SOURCE = 'app/ElideTransactions/Fixture.php'
OVERLAY = '.elide-transactions/'
PHP = ['php', '-d', 'opcache.enable_cli=1', '-d', 'opcache.file_update_protection=0',
       '-d', 'opcache.jit=tracing', '-d', 'opcache.jit_buffer_size=64M']


def require(condition, message):
    if not condition:
        raise ValueError(message)


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def oracle(version):
    require(version in ('12.77.0', '13.46.0'), 'Unreviewed Laravel transaction semantics')
    trace, rows = [], []

    def pending(label, level=1):
        for name in ('listener', 'immediate-job', 'pending'):
            trace.append([name, label, level, True, False])

    def committed(label):
        rows.append(label)
        for name in ('after-commit', 'deferred-listener', 'queued-listener', 'deferred-event', 'deferred-job'):
            trace.append([name, label, 0, True, True])

    def rollback(label, level=0):
        trace.append(['after-rollback', label, level, False, False])

    pending('commit')
    committed('commit')
    pending('rollback')
    rollback('rollback')
    for case in ('discard-inner', 'discard-outer', 'keep-both'):
        parent, child = case + '-parent', case + '-child'
        pending(parent)
        pending(child, 2)
        if case == 'discard-inner':
            rollback(child, 1)
        trace.append(['savepoint-closed', child, 1, case != 'discard-inner', False])
        if case == 'discard-outer':
            # Laravel 13 rolls back the callback of the already-released savepoint too.
            if version == '13.46.0':
                rollback(child)
            rollback(parent)
        else:
            if case == 'keep-both':
                committed(child)
            committed(parent)
    pending('exception')
    rollback('exception')
    trace.append(['caught', 'exception', 0, False, False])
    pending('recovery')
    committed('recovery')
    return {'trace': trace, 'writer': sorted(rows), 'observer': sorted(rows)}


def owners(mode):
    package = 'vendor/laravel/framework/src/Illuminate/'
    if mode == 'production':
        return {
            r'Elide\Generated\Application': OVERLAY + 'Application.php',
            r'Illuminate\Events\Dispatcher': OVERLAY + 'framework/Dispatcher.php',
            r'Illuminate\Bus\Dispatcher': OVERLAY + 'framework/BusDispatcher.php',
            r'App\ElideTransactions\Work': OVERLAY + 'source/' + SOURCE,
        }
    return {
        r'Illuminate\Foundation\Application': package + 'Foundation/Application.php',
        r'Illuminate\Events\Dispatcher': package + 'Events/Dispatcher.php',
        r'Illuminate\Bus\Dispatcher': package + 'Bus/Dispatcher.php',
        r'App\ElideTransactions\Work': SOURCE,
    }


def verify(report):
    preparation = report['preparation']
    arms = report['arms']
    require(set(arms) == {'native', 'production'}, 'Expected native and production arms')
    for mode, arm in arms.items():
        require(arm['mode'] == mode and arm['jit'] is True, 'Unexpected arm or JIT')
        require(arm['object_event_guard'] is (True if mode == 'production' else None),
                'Unexpected object event guard state')
        require({key: entry['file'] for key, entry in arm['owners'].items()} == owners(mode),
                'Unexpected loaded source')
        for entry in arm['owners'].values():
            if mode == 'production':
                require(preparation['artifacts'][entry['file'][len(OVERLAY):]] == entry['sha256'],
                        'Loaded source differs from production manifest')
            elif entry['file'] == SOURCE:
                require(entry['sha256'] == report['fixture_sha256'], 'Native fixture differs')
        require(json.dumps(arm['behavior'], sort_keys=True) == json.dumps(oracle(arm['laravel']), sort_keys=True),
                'Unexpected transaction trace or durable rows in ' + mode)
    for key in ('php', 'laravel', 'sqlite', 'behavior'):
        require(arms['native'][key] == arms['production'][key], 'Runtime or behavior differs: ' + key)


def run(root, output):
    require(root.is_dir() and (root / 'vendor/0x15f/elide/composer.json').is_file(),
            'Use a disposable installed Laravel consumer')
    require(not (root / OVERLAY).exists(), 'Use a clean consumer')
    output.mkdir(mode=0o700, parents=True, exist_ok=False)
    source = root / SOURCE
    source.parent.mkdir(exist_ok=False)
    shutil.copyfile(HERE / 'Fixture.php.stub', source)
    report = {'schema': 1, 'fixture_sha256': digest(source), 'arms': {}}

    def invoke(name, script, *parameters):
        path = output / (name + '.json')
        with path.open('xb') as stdout, (output / (name + '.stderr')).open('xb') as stderr:
            subprocess.run([*PHP, HERE / script, *parameters], cwd=root, check=True, timeout=60,
                           stdout=stdout, stderr=stderr)
        require(not (output / (name + '.stderr')).stat().st_size, 'PHP diagnostics in ' + name)
        return json.loads(path.read_bytes())

    for mode in ('native', 'production'):
        if mode == 'production':
            report['preparation'] = invoke('prepare', 'prepare.php')
        database = output / (mode + '.sqlite')
        database.touch(mode=0o600, exist_ok=False)
        arm = invoke(mode, 'probe.php', mode, database)
        require({k: v['file'] for k, v in arm['owners'].items()} == owners(mode), 'Owner paths differ')
        for entry in arm['owners'].values():
            require(digest(root / entry['file']) == entry['sha256'], 'Owner hash differs')
        report['arms'][mode] = arm

    prepared = report['preparation']
    expected = {**prepared['artifacts'], 'manifest.json': prepared['manifest_sha256'],
                '.elide-build': prepared['build_sha256']}
    artifact = root / OVERLAY
    require({str(p.relative_to(artifact)): digest(p) for p in artifact.rglob('*') if p.is_file()} == expected,
            'Production artifact changed')
    require(digest(source) == report['fixture_sha256'], 'Original fixture changed')
    verify(report)
    report['status'] = 'pass'
    (output / 'summary.json').write_text(json.dumps(report, indent=2) + '\n')
    print('PASS: SQLite transaction traces and committed rows agree in both arms')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('app', type=Path)
    parser.add_argument('output', type=Path)
    args = parser.parse_args()
    run(args.app.resolve(strict=True), args.output.resolve())
